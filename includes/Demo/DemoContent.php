<?php
/**
 * Demo content: is it here, add it, remove it.
 *
 * @package MediaShield\Demo
 */

namespace MediaShield\Demo;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use MediaShield\CPT\Thumbnail;
use MediaShield\DB\DemoRows;
use MediaShield\Upload\UploadManager;
use WP_Error;

/**
 * For the demo abilities and wp mediashield demo. The content itself is in
 * content.php. Each video and playlist it makes carries the MARKER meta, and
 * only those are removed.
 *
 * @since 1.4.7
 */
final class DemoContent {

	/** Meta key on each demo video and playlist; the value is the build ID. */
	public const MARKER = '_ms_demo_build';

	/** What can be asked for: kind => array( default, minimum, maximum ). */
	public const KINDS = array(
		'videos'    => array( 4, 1, 4 ),
		'playlists' => array( 1, 0, 1 ),
		'views'     => array( 160, 0, 300 ),
	);

	/** How far the views get, in percent, in turn: some leave early, most finish. */
	private const WATCHED = array( 100, 47, 62, 100, 34, 88, 100, 12, 76, 100, 91 );

	private const DEVICES = array( array( 'desktop', 'Chrome' ), array( 'mobile', 'Safari' ), array( 'desktop', 'Safari' ), array( 'mobile', 'Chrome' ), array( 'tablet', 'Safari' ), array( 'desktop', 'Firefox' ) );

	/**
	 * What demo content is on the site.
	 *
	 * @return array{present: bool, build_id: string|null, counts: array<string, int>, next_step: null, notes: string[]}
	 */
	public static function state(): array {
		$videos    = self::ids( 'mediashield_video' );
		$playlists = self::ids( 'mediashield_playlist' );
		$first     = $videos[0] ?? $playlists[0] ?? 0;
		return array(
			'present'   => $first > 0,
			'build_id'  => $first ? (string) get_post_meta( $first, self::MARKER, true ) : null,
			'counts'    => array(
				'videos'    => count( $videos ),
				'playlists' => count( $playlists ),
				'views'     => DemoRows::views( $videos ),
			),
			'next_step' => null,
			'notes'     => array(),
		);
	}

	/**
	 * Add the demo content. It is small enough for one step.
	 *
	 * @param array $input   kinds, profile, people, start_date. All optional.
	 * @param bool  $dry_run Only check the input.
	 * @return array|WP_Error created, counts, next_step, notes.
	 */
	public static function seed( array $input = array(), bool $dry_run = false ) {
		$people = array_values( array_unique( array_map( 'intval', (array) ( $input['people'] ?? array() ) ) ) );
		$start  = isset( $input['start_date'] ) ? (int) strtotime( $input['start_date'] . ' UTC' ) : time() - 90 * DAY_IN_SECONDS;
		if ( $start <= 0 || $start > time() - DAY_IN_SECONDS ) {
			return new WP_Error( 'mediashield_demo_date', __( 'start_date must be a day in the past, as YYYY-MM-DD.', 'mediashield' ), array( 'status' => 400 ) );
		}
		cache_users( $people );
		foreach ( $people as $user_id ) {
			if ( ! get_userdata( $user_id ) || ! is_user_member_of_blog( $user_id ) ) {
				/* translators: %d: user ID */
				return new WP_Error( 'mediashield_demo_people', sprintf( __( 'There is no user with ID %d.', 'mediashield' ), $user_id ), array( 'status' => 400 ) );
			}
		}

		$many = array();
		foreach ( self::KINDS as $kind => list( $default, $min, $max ) ) {
			$many[ $kind ] = min( $max, max( $min, (int) ( $input['kinds'][ $kind ] ?? $default ) ) );
		}
		$content = require __DIR__ . '/content.php';
		foreach ( $content as $kind => $rows ) {
			$content[ $kind ] = array_slice( $rows, 0, $many[ $kind ] );
		}

		$answer = static fn( string $note, array $created = array() ): array => array(
			'created'   => $created + array(
				'videos'    => array(),
				'playlists' => array(),
			),
			'counts'    => self::state()['counts'],
			'next_step' => null,
			'notes'     => array( $note ),
		);
		$seeded = __( 'Already seeded: demo content is on this site. Nothing was added.', 'mediashield' );
		if ( self::state()['present'] ) {
			return $answer( $seeded );
		}
		if ( $dry_run ) {
			/* translators: 1: number of videos, 2: number of playlists, 3: number of views */
			return $answer( sprintf( __( 'Would add %1$d videos, %2$d playlists and %3$d views.', 'mediashield' ), $many['videos'], $many['playlists'], $many['views'] ) );
		}

		// Two requests at once: the second waits, then finds the demo in place.
		$lock = UploadManager::scoped_lock_name( 'ms_demo' );
		if ( ! UploadManager::acquire_lock( $lock, 15 ) ) {
			return new WP_Error( 'mediashield_demo_busy', __( 'The demo is being added right now. Try again in a moment.', 'mediashield' ), array( 'status' => 409 ) );
		}
		try {
			if ( self::ids( 'mediashield_video' ) ) {
				return $answer( $seeded );
			}
			$created = self::create( self::reword( $content, (array) ( $input['profile'] ?? array() ) ), $start, $people );
			self::add_views( $created['videos'], $content['videos'], $many['views'], $start, $people );
		} finally {
			UploadManager::release_lock( $lock );
		}
		return $answer( __( 'The films play from YouTube.', 'mediashield' ), $created );
	}

	/**
	 * Remove the demo videos and playlist; the views of a video go with it (Cron\Cleanup).
	 *
	 * @param bool $dry_run Only count.
	 * @return array{removed: array<string, int>, notes: string[]}
	 */
	public static function remove( bool $dry_run = false ): array {
		$before = self::state();
		if ( ! $dry_run ) {
			foreach ( array( 'mediashield_playlist', 'mediashield_video' ) as $type ) {
				array_map( static fn( $id ) => wp_delete_post( $id, true ), self::ids( $type ) );
			}
		}
		$after = self::state()['counts'];
		$out   = array();
		foreach ( $before['counts'] as $kind => $count ) {
			$out[ $kind ] = $dry_run ? $count : $count - $after[ $kind ];
		}
		$note = $before['present'] ? ( $dry_run ? __( 'Would be removed.', 'mediashield' ) : __( 'Removed.', 'mediashield' ) ) : __( 'There is no demo content.', 'mediashield' );
		return array(
			'removed' => $out,
			'notes'   => array( $note ),
		);
	}

	/**
	 * The demo posts of one type, whatever their status (one in the trash is still demo content).
	 *
	 * @param string $type Post type.
	 * @return int[]
	 */
	private static function ids( string $type ): array {
		return get_posts(
			array(
				'post_type'    => $type,
				'post_status'  => array_keys( get_post_stati() ),
				'meta_key'     => self::MARKER, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- At most four posts, for an administrator.
			'fields'           => 'ids',
			'orderby'          => 'ID',
			'order'            => 'ASC',
			'numberposts'      => -1,
			'suppress_filters' => true,
			)
		);
	}

	/**
	 * Let an installer or the site rewrite the demo's words for one business.
	 *
	 * @param array                 $content Kind => rows.
	 * @param array<string, string> $profile business, audience, tone, language.
	 */
	private static function reword( array $content, array $profile ): array {
		$text = array();
		foreach ( $content as $kind => $rows ) {
			$text[ $kind ]            = array_column( $rows, 'title' );
			$text[ $kind . '_texts' ] = array_column( $rows, 'text' );
		}

		/**
		 * Filter the demo's words. Shared by every Wbcom product; the second argument says whose they are.
		 *
		 * @since 1.4.7
		 *
		 * @param array  $text    videos, videos_texts, playlists, playlists_texts => lists in the same order.
		 * @param string $product 'mediashield'.
		 * @param array  $profile business, audience, tone and language, as given.
		 */
		$new = (array) apply_filters( 'wbcom_demo_content', $text, 'mediashield', $profile ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- One hook for every Wbcom product.

		foreach ( $content as $kind => $rows ) {
			foreach ( array_keys( $rows ) as $i ) {
				foreach ( array(
					'title' => $kind,
					'text'  => $kind . '_texts',
				) as $field => $list ) {
					if ( is_string( $new[ $list ][ $i ] ?? null ) && '' !== trim( $new[ $list ][ $i ] ) ) {
						$content[ $kind ][ $i ][ $field ] = $new[ $list ][ $i ];
					}
				}
			}
		}
		return $content;
	}

	/**
	 * Write the videos and the playlist that holds them.
	 *
	 * @param array $content Kind => rows.
	 * @param int   $start   Timestamp of the first day.
	 * @param int[] $people  Members who own the videos in turn.
	 * @return array{videos: int[], playlists: int[]} Post IDs.
	 */
	private static function create( array $content, int $start, array $people ): array {
		$build = strtolower( wp_generate_password( 8, false ) );
		$gmt   = gmdate( 'Y-m-d H:i:s', $start );
		// WP-CLI runs as nobody: the first administrator owns the demo then.
		$people = $people ?: array(
			get_current_user_id() ?: (int) ( get_users(
				array(
					'role'   => 'administrator',
					'number' => 1,
					'fields' => 'ID',
				)
			)[0] ?? 0 ),
		);
		$insert = static fn( string $type, array $row, array $meta, int $turn = 0 ): int => (int) wp_insert_post(
			wp_slash(
				array(
					'post_type'     => $type,
					'post_status'   => 'publish',
					'post_title'    => $row['title'],
					'post_content'  => $row['text'],
					'post_author'   => $people[ $turn % count( $people ) ],
					'post_date'     => get_date_from_gmt( $gmt ),
					'post_date_gmt' => $gmt,
					'meta_input'    => $meta + array( self::MARKER => $build ),
				)
			)
		);

		$videos = array();
		foreach ( $content['videos'] as $turn => $row ) {
			$video    = $insert(
				'mediashield_video',
				$row,
				array(
					'_ms_platform'          => 'youtube',
					'_ms_platform_video_id' => $row['youtube'],
					'_ms_source_url'        => 'https://www.youtube.com/watch?v=' . $row['youtube'],
					'_ms_duration'          => $row['duration'],
				),
				$turn
			);
			$videos[] = $video;
			self::attach_still( $video, $row );
		}
		$playlists = array();
		foreach ( $content['playlists'] as $row ) {
			$playlist    = $insert( 'mediashield_playlist', $row, array() );
			$playlists[] = $playlist;
			foreach ( array_filter( $videos ) as $order => $video ) {
				DemoRows::add_playlist_item( $playlist, $video, $order, $gmt );
			}
		}
		return array(
			'videos'    => $videos,
			'playlists' => $playlists,
		);
	}

	/**
	 * Give a demo video its picture. It is marked as MediaShield's own poster, so it goes when the video goes.
	 *
	 * @param int   $video Video ID.
	 * @param array $row   Row of content.php.
	 */
	private static function attach_still( int $video, array $row ): void {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- A file of this plugin.
		$file = wp_upload_bits( $row['still'] . '.webp', null, (string) file_get_contents( MEDIASHIELD_PATH . 'assets/demo/' . $row['still'] . '.webp' ) );
		if ( ! empty( $file['error'] ) ) {
			return; // An uploads folder that cannot be written: the video works without a picture.
		}
		require_once ABSPATH . 'wp-admin/includes/image.php';
		$still = wp_insert_attachment(
			wp_slash(
				array(
					'post_mime_type' => 'image/webp',
					'post_title'     => $row['title'],
					'post_status'    => 'inherit',
					'post_author'    => (int) get_post_field( 'post_author', $video ),
				)
			),
			$file['file'],
			$video
		);
		wp_update_attachment_metadata( $still, wp_generate_attachment_metadata( $still, $file['file'] ) );
		update_post_meta( $still, '_wp_attachment_image_alt', $row['title'] );
		update_post_meta( $still, Thumbnail::PLATFORM_POSTER, 1 );
		set_post_thumbnail( $video, $still );
	}

	/**
	 * Finished views from the first day until now, with the milestones
	 * members reached.
	 *
	 * @param int[] $ids    Video IDs, in the order of $videos.
	 * @param array $videos Rows of content.php.
	 * @param int   $views  How many.
	 * @param int   $start  Timestamp of the first day.
	 * @param int[] $people Members who watch in turn; visitors when empty.
	 */
	private static function add_views( array $ids, array $videos, int $views, int $start, array $people ): void {
		// Each video as often as its share: 0 0 0 0 1 1 1 2 2 3.
		$turns = array();
		foreach ( $videos as $i => $row ) {
			array_push( $turns, ...array_fill( 0, $row['share'], $i ) );
		}
		$span    = time() - 2 * HOUR_IN_SECONDS - $start;
		$reached = array();
		for ( $n = 0; $n < $views; $n++ ) {
			// 13 has no factor in common with 4, 7, 9 or 10 turns, so every turn is used and neighbours in time differ.
			$i        = $turns[ ( $n * 13 ) % count( $turns ) ];
			$user     = $people ? $people[ $n % count( $people ) ] : 0;
			$percent  = self::WATCHED[ $n % count( self::WATCHED ) ];
			$duration = $videos[ $i ]['duration'];
			$watched  = (int) round( $duration * $percent / 100 );
			// More views every week, and some days busier than others.
			$began  = (int) min( $start + $span, max( $start, $start + $span * sqrt( ( $n + 1 ) / $views ) + ( ( $n * $n * 7 ) % 11 - 5 ) * 9 * HOUR_IN_SECONDS ) );
			$ended  = gmdate( 'Y-m-d H:i:s', $began + $watched );
			$device = self::DEVICES[ $n % count( self::DEVICES ) ];

			$marks = array();
			foreach ( $user ? array( 25, 50, 75, 100 ) : array() as $mark ) {
				if ( $percent >= $mark && ! isset( $reached[ "$i $user $mark" ] ) ) {
					$reached[ "$i $user $mark" ] = true;
					$marks[]                     = $mark;
				}
			}
			DemoRows::add_view(
				array(
					'video_id'       => $ids[ $i ],
					'user_id'        => $user,
					'device_type'    => $device[0],
					'browser'        => $device[1],
					'started_at'     => gmdate( 'Y-m-d H:i:s', $began ),
					'last_heartbeat' => $ended,
					'total_seconds'  => $watched,
					'max_position'   => $watched,
					'completion_pct' => $percent,
				),
				$marks
			);
		}
	}

	/**
	 * Show, add or remove the demo content.
	 *
	 * ## OPTIONS
	 *
	 * [<action>]
	 * : state, seed or remove.
	 * ---
	 * default: state
	 * options:
	 *   - state
	 *   - seed
	 *   - remove
	 * ---
	 *
	 * @param string[] $args Command arguments.
	 */
	public static function cli( array $args ): void {
		$result = match ( $args[0] ?? 'state' ) {
			'seed'   => self::seed(),
			'remove' => self::remove(),
			default  => self::state(),
		};
		is_wp_error( $result ) ? \WP_CLI::error( $result ) : \WP_CLI::line( (string) wp_json_encode( $result, JSON_PRETTY_PRINT ) );
	}
}
