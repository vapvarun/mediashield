<?php
/**
 * Self-hosted upload driver.
 *
 * Uploads videos to wp-content/uploads/mediashield/. An .htaccess deny rule is
 * written there, but it is Apache-only and nginx ignores it - treat it as
 * best-effort, not protection. Admin\HealthCheck reports the truth per host.
 * Creates a mediashield_video CPT post on successful upload.
 *
 * @package MediaShield\Upload\Drivers
 */

namespace MediaShield\Upload\Drivers;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class SelfHosted
 *
 * Self-hosted upload driver for local video storage.
 *
 * @since 1.0.0
 */
class SelfHosted implements DriverInterface {

	/**
	 * Absolute path to the upload directory.
	 *
	 * @var string
	 */
	private string $upload_dir;

	/**
	 * URL to the upload directory.
	 *
	 * @var string
	 */
	private string $upload_url;

	/**
	 * Allowed MIME types.
	 *
	 * @var array
	 */
	private const ALLOWED_MIMES = array(
		'mp4'  => 'video/mp4',
		'webm' => 'video/webm',
		'mov'  => 'video/quicktime',
		'm4v'  => 'video/x-m4v',
	);

	/**
	 * Constructor — sets up upload directory paths.
	 */
	public function __construct() {
		$wp_upload        = wp_upload_dir();
		$this->upload_dir = trailingslashit( $wp_upload['basedir'] ) . 'mediashield/';
		$this->upload_url = trailingslashit( $wp_upload['baseurl'] ) . 'mediashield/';

		$this->ensure_directory();
	}

	/**
	 * Upload a video file to the local uploads directory.
	 *
	 * @param string $file_path Absolute path to the file.
	 * @param array  $options   Driver-specific options.
	 * @return array Upload result.
	 */
	public function upload( string $file_path, array $options = array() ): array {
		if ( ! file_exists( $file_path ) ) {
			return self::error( __( 'File not found.', 'mediashield' ) );
		}

		// Validate against the name the browser sent, not the path on disk.
		// PHP moves an upload to a temp file with no extension, so typing it
		// from $file_path asks WordPress to identify "/tmp/phpAbC123" - which it
		// cannot, so every real multipart upload was rejected as an invalid file
		// type no matter what it actually was. It is why /upload/init had no
		// admin caller worth adding: the route did not work from a browser.
		$original_name = isset( $options['original_name'] ) && '' !== $options['original_name']
			? (string) $options['original_name']
			: basename( $file_path );

		$validation = $this->validate_file( $file_path, $original_name );
		if ( ! $validation['valid'] ) {
			return self::error( $validation['error'] );
		}

		// No size check here. By the time a file reaches this driver it is already
		// on disk: PHP enforced upload_max_filesize/post_max_size before any of our
		// code ran, and UploadController reports that rejection. A second limit of
		// our own could only ever be lower than the server's, so it would restrict
		// the owner without protecting anything.

		// Name the stored file after what was uploaded, for the same reason:
		// basename() of the temp path yields "phpAbC123" with no extension, so
		// stored files lost their type and the streaming endpoint could not work
		// out a MIME type to serve them with.
		//
		// A random token is folded into the stem because the directory's
		// .htaccess is NOT enforced on nginx, which serves a large share of
		// WordPress hosting - the "Require all denied" rule is an Apache
		// directive that nginx never reads. Measured on nginx 1.26: a file in
		// this directory returns HTTP 200 to an anonymous request while the
		// gated /stream/ endpoint correctly returns 403 (BC#10231033764).
		//
		// This is defence in depth, NOT access control. It makes a path
		// impractical to guess; it does nothing about a path already known or
		// leaked.
		//
		// And it is as far as the plugin can go on its own. Files stay inside
		// wp-content/uploads because that is the only location a distributed
		// plugin can rely on: it is the one directory guaranteed writable, the
		// one backup and migration tools carry, and the one multisite maps per
		// site. Writing outside it is a bespoke-hosting move, not something a
		// plugin shipped to unknown installs can do. Closing this properly
		// therefore needs either server configuration the owner applies, or
		// encryption at rest so a downloaded file is not playable - both
		// tracked on the card.
		//
		// The readable stem is kept so an operator can still recognise files on
		// disk.
		$filename = $this->stored_name( $original_name );
		$dest     = $this->upload_dir . $filename;

		// Move file.
		if ( ! copy( $file_path, $dest ) ) {
			return self::error( __( 'Failed to move uploaded file.', 'mediashield' ) );
		}

		// Use the REST streaming endpoint rather than a direct file URL. That
		// endpoint is what enforces access; the .htaccess deny rule is Apache-only.
		// Build the post ID first via a placeholder is not possible, so derive the
		// stream URL after insert; but pass the platform meta via `meta_input` so
		// it is present BEFORE `save_post` fires (Thumbnail::maybe_fetch_thumbnail()
		// runs at save_post priority 20 and reads `_ms_platform`). For self-hosted
		// the thumbnail fetcher early-returns on the 'self' platform, so this is
		// belt-and-suspenders here — but it keeps every driver's insert shape
		// identical and future-proof. See Basecamp card 9915014554.
		$title = $options['title'] ?? pathinfo( $filename, PATHINFO_FILENAME );

		// `attach_to` names an EXISTING video to fill in, rather than creating a
		// new one. The admin uploader needs this: "Add New Video" is already
		// editing a post, so a driver that always inserts would leave the owner
		// with two records per upload - the one they were editing and the one
		// the upload made - and no indication which the shortcode should use.
		//
		// The caller has already confirmed the target exists, is the right post
		// type, and that this user may edit it; this only writes.
		$attach_to = isset( $options['attach_to'] ) ? (int) $options['attach_to'] : 0;

		if ( $attach_to > 0 ) {
			$post_id = $attach_to;

			// A Media Library file this video was playing goes back to the
			// Media Library first, so the new upload never takes its place on
			// a later restore and the old file is not stranded in our folder.
			\MediaShield\Upload\LibraryFiles::restore( $post_id );

			// The upload this one replaces; nothing could reach it any more.
			$this->delete_owned( $post_id );

			update_post_meta( $post_id, '_ms_platform', 'self' );
			update_post_meta( $post_id, '_ms_platform_video_id', $filename );
			update_post_meta( $post_id, '_ms_owned_file', $filename );

			// No protection level is stamped here on purpose. Writing one makes
			// it a per-video override, and an override wins over the owner's
			// Settings > Default Protection Level forever - so a site set to
			// Strict quietly got Standard on every video it uploaded, and
			// changing the default later moved none of them. Leaving the meta
			// empty means the video follows the default, and keeps following it
			// when the default changes. An operator who wants something else
			// for this one video sets it on the video, which is what an
			// override is for.
			//
			// Protection\Protection::resolve_level() supplies the effective
			// value everywhere it is needed, so nothing downstream requires
			// this row to exist.
		} else {
			$post_id = wp_insert_post(
				array(
					'post_type'   => 'mediashield_video',
					'post_title'  => sanitize_text_field( $title ),
					'post_status' => 'publish',
					'meta_input'  => array(
						'_ms_platform'          => 'self',
						'_ms_platform_video_id' => $filename,
						'_ms_owned_file'        => $filename,
					),
				)
			);

			if ( is_wp_error( $post_id ) ) {
				wp_delete_file( $dest );
				return self::error( $post_id->get_error_message() );
			}
		}

		// The name the owner uploaded, shown instead of the stored name with
		// its random token (display_name()).
		update_post_meta( (int) $post_id, self::ORIGINAL_NAME, sanitize_file_name( $original_name ) );

		// The file's own length, so the Videos list and the edit screen show
		// it and the watch rule has a duration (Basecamp 10545260613). A new
		// file replaces the old file's length.
		self::record_length( (int) $post_id, $dest );

		// The streaming URL depends on the new post ID, so it must be set after
		// insert. It is not consumed by the thumbnail fetcher, so the timing is fine.
		$stream_url = rest_url( "mediashield/v1/stream/{$post_id}" );
		update_post_meta( $post_id, '_ms_source_url', $stream_url );

		return array(
			'success'           => true,
			'video_id'          => $post_id,
			'platform_video_id' => $filename,
			'embed_url'         => $stream_url,
			'error'             => '',
		);
	}

	/**
	 * The unique, obscured name a file is stored under in the protected folder.
	 *
	 * Shared by uploads and by Media Library files the plugin takes into its
	 * care, so both get the same random token and the same filter.
	 *
	 * @since 1.4.2
	 *
	 * @param string $original_name Name the file arrived with.
	 * @return string Filename, unique within the folder.
	 */
	private function stored_name( string $original_name ): string {
		$stem      = pathinfo( sanitize_file_name( $original_name ), PATHINFO_FILENAME );
		$extension = pathinfo( sanitize_file_name( $original_name ), PATHINFO_EXTENSION );
		$token     = wp_generate_password( 20, false, false );

		$obscured = $stem . '-' . $token . ( '' !== $extension ? '.' . $extension : '' );

		/**
		 * Filter the stored filename for a self-hosted upload.
		 *
		 * Return the plain sanitised name to opt out of the random token - for
		 * instance on an Apache host where the directory deny rule does apply
		 * and predictable names are wanted for operational reasons.
		 *
		 * @since 1.3.0
		 *
		 * @param string $obscured      Filename with the random token.
		 * @param string $original_name Name as supplied by the client.
		 */
		$obscured = (string) apply_filters( 'mediashield_stored_filename', $obscured, $original_name );

		return wp_unique_filename( $this->upload_dir, $obscured );
	}

	/**
	 * Move a file that already sits in uploads into the protected folder.
	 *
	 * Used for a video whose source is a Media Library file: the bytes move,
	 * nothing is copied or deleted, so the file can be moved back
	 * (Upload\LibraryFiles::restore()). rename() falls back to copy-and-unlink
	 * across filesystems, and the original is only gone once the copy landed.
	 *
	 * @since 1.4.2
	 *
	 * @param string $path Absolute path of the file to move.
	 * @return string Stored filename, or '' when it could not be moved.
	 */
	public function adopt( string $path ): string {
		if ( ! is_file( $path ) || ! is_dir( $this->upload_dir ) ) {
			return '';
		}
		$filename = $this->stored_name( wp_basename( $path ) );
		// Moving a file inside uploads; WP_Filesystem::move() needs credentials on some hosts. Failure is reported by the empty return.
		return @rename( $path, $this->upload_dir . $filename ) ? $filename : ''; // phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged
	}

	/**
	 * Get the status of an upload.
	 *
	 * @param string $upload_id Upload identifier.
	 * @return array Upload status.
	 */
	public function get_status( string $upload_id ): array {
		// Self-hosted uploads are synchronous — always complete or failed.
		$file = $this->upload_dir . $upload_id;

		if ( file_exists( $file ) ) {
			return array(
				'status'   => 'complete',
				'progress' => 100,
				'error'    => '',
			);
		}

		return array(
			'status'   => 'not_found',
			'progress' => 0,
			'error'    => __( 'File not found.', 'mediashield' ),
		);
	}

	/**
	 * Delete a video file.
	 *
	 * @param string $platform_video_id Platform-specific video identifier.
	 * @return bool Success.
	 */
	public function delete( string $platform_video_id ): bool {
		$file = $this->upload_dir . sanitize_file_name( $platform_video_id );

		if ( file_exists( $file ) ) {
			return wp_delete_file( $file ) !== false;
		}

		return false;
	}

	/**
	 * Delete the file a video uploaded, unless another video, a trashed one
	 * too, owns the same file. A video that only names a file never deletes it.
	 *
	 * @since 1.4.7
	 *
	 * @param int $post_id Video post ID.
	 */
	public function delete_owned( int $post_id ): void {
		$file = (string) get_post_meta( $post_id, '_ms_owned_file', true );
		if ( '' === $file ) {
			return;
		}

		$sharing = get_posts(
			array(
				'post_type'     => 'mediashield_video',
				'post_status'   => array_keys( get_post_stati() ), // 'any' leaves out the Trash.
				'fields'        => 'ids',
				'numberposts'   => 1,
				'post__not_in'  => array( $post_id ),
				'no_found_rows' => true,
				'meta_key'      => '_ms_owned_file', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'    => $file, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);

		if ( ! $sharing ) {
			$this->delete( $file );
		}
	}

	/**
	 * Get the embed URL for a video.
	 *
	 * Looks up the video CPT post by filename to build the REST streaming URL.
	 * Falls back to direct URL if no post is found (should not happen in practice).
	 *
	 * @param string $platform_video_id Platform-specific video identifier (filename).
	 * @return string Embed URL.
	 */
	public function get_embed_url( string $platform_video_id ): string {
		// Find the video post by platform_video_id meta to build the streaming URL.
		$posts = get_posts(
			array(
				'post_type'   => 'mediashield_video',
				'meta_key'    => '_ms_platform_video_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'  => sanitize_file_name( $platform_video_id ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
				'fields'      => 'ids',
				'numberposts' => 1,
			)
		);

		if ( ! empty( $posts ) ) {
			return rest_url( "mediashield/v1/stream/{$posts[0]}" );
		}

		// Fallback to direct URL (file is .htaccess-protected, but this is a safety net).
		return $this->upload_url . sanitize_file_name( $platform_video_id );
	}

	/**
	 * Get the driver identifier.
	 *
	 * @return string Driver name.
	 */
	public function get_name(): string {
		return 'self_hosted';
	}

	/**
	 * Validate a file's MIME type using wp_check_filetype_and_ext.
	 *
	 * @param string $file_path Path to file.
	 * @return array{valid: bool, error: string}
	 */
	private function validate_file( string $file_path, string $original_name = '' ): array {
		// The name is what carries the extension; the path is a temp file. Both
		// are passed so WordPress can cross-check the claimed extension against
		// the real content and reject a .mp4 that is not one.
		$name  = '' !== $original_name ? $original_name : basename( $file_path );
		$check = wp_check_filetype_and_ext( $file_path, $name, self::ALLOWED_MIMES );

		if ( empty( $check['type'] ) || ! in_array( $check['type'], self::ALLOWED_MIMES, true ) ) {
			return array(
				'valid' => false,
				'error' => sprintf(
					/* translators: %s: allowed formats */
					__( 'Invalid file type. Allowed formats: %s.', 'mediashield' ),
					implode( ', ', array_keys( self::ALLOWED_MIMES ) )
				),
			);
		}

		return array(
			'valid' => true,
			'error' => '',
		);
	}

	/**
	 * Ensure the upload directory exists, with an .htaccess deny rule.
	 *
	 * The rule only takes effect on Apache. nginx ignores .htaccess entirely, so
	 * this is written on a best-effort basis and must not be relied on as access
	 * control - Admin\HealthCheck tests what the server actually does.
	 */
	private function ensure_directory(): void {
		if ( ! file_exists( $this->upload_dir ) ) {
			wp_mkdir_p( $this->upload_dir );
		}

		$htaccess = $this->upload_dir . '.htaccess';
		if ( ! file_exists( $htaccess ) ) {
			// Deny all direct access — files served via PHP only.
			$rules = "<FilesMatch \".*\">\n  Require all denied\n</FilesMatch>\n";
			file_put_contents( $htaccess, $rules ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}

		// Also add index.php for directory listing prevention.
		$index = $this->upload_dir . 'index.php';
		if ( ! file_exists( $index ) ) {
			file_put_contents( $index, '<?php // Silence is golden.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		}
	}

	/**
	 * Build an error result.
	 *
	 * @param string $message Error message.
	 * @return array Error result array.
	 */
	private static function error( string $message ): array {
		return array(
			'success'           => false,
			'video_id'          => 0,
			'platform_video_id' => '',
			'embed_url'         => '',
			'error'             => $message,
		);
	}

	/**
	 * Store an uploaded file's length in `_ms_duration`, read from the file.
	 *
	 * WordPress's own reader (wp_read_video_metadata(), getID3) parses the
	 * file's headers only. Nothing is written when the length cannot be read.
	 *
	 * @since 1.4.4
	 *
	 * @param int    $video_id Video ID.
	 * @param string $path     File on disk.
	 * @return int Seconds stored, 0 when unknown.
	 */
	public static function record_length( int $video_id, string $path ): int {
		if ( $video_id <= 0 || '' === $path || ! is_readable( $path ) ) {
			return 0;
		}
		if ( ! function_exists( 'wp_read_video_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
		}
		// The exact length, from the getID3 data WordPress passes to its own
		// filter: the 'length' it returns is rounded (17.808 s became 18),
		// which made the playlist say 0:18 where the player says 0:17 and kept
		// a finished upload short of 100% (UX test MSUX-02, MSUX-25). Whole
		// seconds down, as every player's clock shows it.
		$exact = null;
		$catch = static function ( $metadata, $file, $format, $data ) use ( &$exact ) {
			$exact = isset( $data['playtime_seconds'] ) ? (float) $data['playtime_seconds'] : null;
			return $metadata;
		};
		add_filter( 'wp_read_video_metadata', $catch, 1, 4 );
		try {
			$meta = wp_read_video_metadata( $path );
		} finally {
			remove_filter( 'wp_read_video_metadata', $catch, 1 );
		}
		$length = (int) floor( null !== $exact ? $exact : (float) ( is_array( $meta ) ? ( $meta['length'] ?? 0 ) : 0 ) );
		if ( $length > 0 ) {
			update_post_meta( $video_id, '_ms_duration', $length );
		}
		return $length;
	}

	/**
	 * Option: the length backfill is pending; its value is the last video ID
	 * done (Migrator v15 adds it at '0', the job deletes it when finished).
	 */
	const LENGTHS_PENDING = 'ms_lengths_pending';

	/**
	 * Files read per backfill run.
	 */
	const LENGTHS_BATCH = 50;

	/**
	 * Queue the next backfill run while one is pending (init).
	 *
	 * @since 1.4.4
	 */
	public static function ensure_lengths_job(): void {
		if ( false !== get_option( self::LENGTHS_PENDING ) ) {
			\MediaShield\Cron\Cleanup::schedule_single( 'ms_backfill_lengths', time() + MINUTE_IN_SECONDS );
		}
	}

	/**
	 * Fill the length of uploaded files that have none, 50 a run, in a
	 * background job (Migrator v15 queues it; `ms_backfill_lengths`).
	 *
	 * Walks video IDs above the stored cursor, so each file is read once. The
	 * cursor is saved before each file is read: a file that stops PHP
	 * (memory, time) is skipped by the next run instead of stopping the job.
	 * A length the owner typed is kept. Reschedules itself until none are
	 * left, then deletes the pending option.
	 *
	 * @since 1.4.4
	 */
	public static function backfill_lengths(): void {
		$cursor = get_option( self::LENGTHS_PENDING );
		if ( false === $cursor ) {
			return;
		}

		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off upgrade walk on the primary key, one batch.
		$ids = (array) $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				 INNER JOIN {$wpdb->postmeta} f ON f.post_id = p.ID AND f.meta_key = '_ms_owned_file' AND f.meta_value <> ''
				 LEFT JOIN {$wpdb->postmeta} d ON d.post_id = p.ID AND d.meta_key = '_ms_duration'
				 WHERE p.post_type = 'mediashield_video' AND p.post_status <> 'trash' AND p.ID > %d
				 AND ( d.meta_value IS NULL OR d.meta_value = '' OR d.meta_value = '0' )
				 ORDER BY p.ID ASC LIMIT %d",
				(int) $cursor,
				self::LENGTHS_BATCH
			)
		);

		if ( empty( $ids ) ) {
			delete_option( self::LENGTHS_PENDING );
			return;
		}

		foreach ( $ids as $id ) {
			update_option( self::LENGTHS_PENDING, (string) (int) $id, false );
			self::record_length( (int) $id, \MediaShield\REST\StreamController::resolve_file( (int) $id ) );
		}

		\MediaShield\Cron\Cleanup::schedule_single( 'ms_backfill_lengths', time() + MINUTE_IN_SECONDS );
	}

	/**
	 * Video meta: the file name as uploaded, before the random token was added.
	 */
	const ORIGINAL_NAME = '_ms_original_file_name';

	/**
	 * The name to show for an uploaded file: as the owner uploaded it.
	 *
	 * The stored name carries a random 20-character token (stored_name()),
	 * which means nothing to an owner and made one unbroken 50-character word
	 * in the Videos list. Uploads from 1.4.4 keep the original name in
	 * ORIGINAL_NAME; for an older upload the token is taken off the stored
	 * name here, the one place that knows its shape.
	 *
	 * @since 1.4.4
	 *
	 * @param int    $video_id Video ID.
	 * @param string $stored   Stored file name or path.
	 * @return string
	 */
	public static function display_name( int $video_id, string $stored ): string {
		$original = $video_id > 0 ? (string) get_post_meta( $video_id, self::ORIGINAL_NAME, true ) : '';
		if ( '' !== $original ) {
			return $original;
		}
		$name = wp_basename( $stored );
		return (string) preg_replace( '/-[A-Za-z0-9]{20}(?:-\d+)?(\.[A-Za-z0-9]+)?$/', '$1', $name );
	}
}
