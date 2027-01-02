<?php
/**
 * Auto-fetch video thumbnails from platform APIs.
 *
 * @package MediaShield\CPT
 */

namespace MediaShield\CPT;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Thumbnail
 *
 * Auto-fetches video thumbnails from platform APIs on save.
 *
 * @since 1.0.0
 */
class Thumbnail {

	/**
	 * Option: set while the 1.4.2 poster rename still has videos to check.
	 * Holds the last video ID checked, so a pass resumes after it.
	 */
	public const RENAME_PENDING = 'ms_poster_names_pending';

	/**
	 * Background job hook for the poster rename.
	 */
	private const RENAME_JOB = 'ms_rename_id_posters';

	/**
	 * Attachment meta: 1 on a poster MediaShield sideloaded (or renamed).
	 * Only a poster with this mark may be replaced or deleted; any other
	 * featured image is the owner's.
	 */
	public const PLATFORM_POSTER = '_ms_platform_poster';

	/**
	 * Posters about to be replaced in this request, by video ID.
	 *
	 * @var array<int,int>
	 */
	private static array $replaced = array();

	/**
	 * Register hooks.
	 */
	public static function register(): void {
		add_action( 'update_post_meta', array( __CLASS__, 'note_replaced_poster' ), 10, 4 );
		add_action( 'updated_post_meta', array( __CLASS__, 'drop_replaced_poster' ), 10, 3 );
		add_action( self::RENAME_JOB, array( __CLASS__, 'rename_batch' ) );
		add_action( 'init', array( __CLASS__, 'ensure_rename_job' ), 20 );
		// Classic editor / programmatic save: meta is written by save_meta_box at
		// priority 10, so reading platform meta at priority 20 sees the freshly
		// written values.
		add_action( 'save_post_mediashield_video', array( __CLASS__, 'maybe_fetch_thumbnail' ), 20, 2 );
		add_action( self::FETCH_JOB, array( __CLASS__, 'fetch_poster' ) );
		// REST create path (card #9924901405): WP_REST_Posts_Controller calls
		// wp_insert_post() WITHOUT the meta_input arg, so save_post fires while
		// _ms_platform / _ms_platform_video_id are still empty and the thumbnail
		// fetch above no-ops. The REST controller then writes meta and fires
		// rest_after_insert_{$post_type}, at which point we can safely re-run the
		// thumbnail logic (idempotent — guarded by has_post_thumbnail).
		add_action( 'rest_after_insert_mediashield_video', array( __CLASS__, 'maybe_fetch_thumbnail_rest' ), 10, 1 );
		// Runs first, so the thumbnail's attachment gets the real title too.
		add_action( 'rest_after_insert_mediashield_video', array( __CLASS__, 'maybe_use_platform_title' ), 5, 3 );
		// The classic Add New screen too: after the meta box (10) and normalize_platform (20)
		// stored the link, so a pasted link never lands as "(no title)" (Basecamp 10572394728).
		add_action( 'save_post_mediashield_video', array( __CLASS__, 'maybe_title_classic_save' ), 26, 2 );
	}

	/**
	 * Give a video created through REST with no real title (empty, or the old
	 * "youtube - VIDEO_ID" placeholder) the platform's own title, or a
	 * neutral "Video 123", and a slug made from it.
	 *
	 * A title the owner typed is never overwritten. The placeholder and its
	 * slug would show the platform ID to guests in /wp/v2/mediashield-videos
	 * and the playlist (Basecamp 10499285942).
	 *
	 * At most one oEmbed request, on REST create only (bulk and import paths
	 * use wp_insert_post and never get here). Discovery is off, so a URL with
	 * no known provider sends nothing; the request uses the WordPress HTTP
	 * timeout. A failed fetch gives the neutral title.
	 *
	 * @param \WP_Post         $post     Post inserted or updated through REST.
	 * @param \WP_REST_Request $request  Request (unused).
	 * @param bool             $creating True on create, false on update.
	 */
	public static function maybe_use_platform_title( \WP_Post $post, $request = null, $creating = true ): void {
		if ( ! $creating ) {
			return;
		}

		$platform = (string) get_post_meta( $post->ID, '_ms_platform', true );
		$video_id = (string) get_post_meta( $post->ID, '_ms_platform_video_id', true );
		$source   = (string) get_post_meta( $post->ID, '_ms_source_url', true );

		// An uploaded file with no title is named after its file ("my-lesson.mp4" -> "my lesson").
		if ( 'self' === $platform && '' !== $source && '' === trim( $post->post_title ) ) {
			$name = trim( str_replace( array( '-', '_' ), ' ', (string) pathinfo( (string) wp_parse_url( $source, PHP_URL_PATH ), PATHINFO_FILENAME ) ) );
			$name = '' !== $name ? sanitize_text_field( $name ) : self::neutral_title( $post->ID );
			self::retitle_video( $post->ID, $name );
			$post->post_title = $name;
			return;
		}

		if ( '' === $video_id || '' === $source || 'self' === $platform ) {
			return;
		}
		if ( '' !== trim( $post->post_title ) && ! self::is_placeholder_title( $post->post_title, $video_id ) ) {
			return;
		}

		$data  = _wp_oembed_get_object()->get_data( $source, array( 'discover' => false ) );
		$title = ( $data && ! empty( $data->title ) ) ? sanitize_text_field( (string) $data->title ) : '';
		if ( '' === $title || self::carries_id( $title, $video_id ) ) {
			$title = self::neutral_title( $post->ID );
		}

		self::retitle_video( $post->ID, $title );
		// The thumbnail handler (priority 10) and the REST response read the same object.
		$post->post_title = $title;
		$post->post_name  = (string) get_post_field( 'post_name', $post->ID );
		$post->guid       = (string) get_post_field( 'guid', $post->ID );
	}

	/**
	 * The classic Add New / Edit screen's save gives an untitled video the same title
	 * a REST create would: the platform's own title, the file name, or "Video 123".
	 *
	 * Only the classic form (its meta box nonce); bulk and import paths keep their own.
	 *
	 * @param int      $post_id Video post ID.
	 * @param \WP_Post $post    Post being saved.
	 */
	public static function maybe_title_classic_save( int $post_id, \WP_Post $post ): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified just below.
		$nonce = isset( $_POST['_ms_meta_nonce'] ) ? sanitize_text_field( wp_unslash( $_POST['_ms_meta_nonce'] ) ) : '';
		if ( '' === $nonce || ! wp_verify_nonce( $nonce, 'mediashield_video_meta' )
			|| ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) || wp_is_post_revision( $post_id ) || 'auto-draft' === $post->post_status ) {
			return;
		}
		self::maybe_use_platform_title( $post, null, true );
	}

	/**
	 * Is this a title MediaShield wrote, rather than one the owner typed?
	 *
	 * The setup wizard, the Video block and imports used "<platform> - <id>"
	 * (shown as an en dash) or the bare ID / Bunny GUID when there was no title.
	 *
	 * @param string $title    Post title.
	 * @param string $video_id Platform video ID.
	 * @return bool
	 */
	public static function is_placeholder_title( string $title, string $video_id ): bool {
		$title = trim( html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ) );
		if ( '' === $video_id || '' === $title ) {
			return false;
		}
		return 0 === strcasecmp( $title, $video_id )
			|| (bool) preg_match( '/^[a-z]+\s*[-\x{2013}\x{2014}]\s*' . preg_quote( $video_id, '/' ) . '$/iu', $title );
	}

	/**
	 * The neutral title a video gets in place of a placeholder: "Video 123".
	 *
	 * @param int $video_id Video post ID.
	 * @return string
	 */
	public static function neutral_title( int $video_id ): string {
		/* translators: %d: the video's ID */
		return sprintf( __( 'Video %d', 'mediashield' ), $video_id );
	}

	/**
	 * The video title a viewer may be shown: a placeholder becomes the neutral title.
	 *
	 * @param int    $video_id Video post ID.
	 * @param string $title    Stored title.
	 * @return string
	 */
	public static function display_title( int $video_id, string $title ): string {
		return self::is_placeholder_title( $title, (string) get_post_meta( $video_id, '_ms_platform_video_id', true ) ) ? self::neutral_title( $video_id ) : $title;
	}

	/**
	 * Set a video's title, a unique slug made from it, and the GUID that follows.
	 *
	 * Written directly, not through wp_update_post(), so the upgrade job does
	 * not re-run every save_post handler (thumbnail fetch, file checks) per video.
	 *
	 * @param int    $video_id Video post ID.
	 * @param string $title    New title.
	 * @param string $slug_from Text the slug is made from; defaults to the title.
	 */
	private static function retitle_video( int $video_id, string $title, string $slug_from = '' ): void {
		global $wpdb;
		$post = get_post( $video_id );
		if ( ! $post ) {
			return;
		}
		$slug = wp_unique_post_slug( sanitize_title( '' !== $slug_from ? $slug_from : $title, (string) $video_id ), $video_id, $post->post_status, $post->post_type, (int) $post->post_parent );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- See the docblock; the cache is cleared below.
		$wpdb->update(
			$wpdb->posts,
			array(
				'post_title' => $title,
				'post_name'  => $slug,
			),
			array( 'ID' => $video_id )
		);
		clean_post_cache( $video_id );
		self::set_guid( $video_id, (string) get_permalink( $video_id ) );
	}

	/**
	 * Write a post's GUID. No core API rewrites one; core sets it this way on insert.
	 *
	 * @param int    $id   Post ID.
	 * @param string $guid New GUID.
	 */
	private static function set_guid( int $id, string $guid ): void {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- No core API updates a GUID; the cache is cleared below.
		$wpdb->update( $wpdb->posts, array( 'guid' => $guid ), array( 'ID' => $id ) );
		clean_post_cache( $id );
	}

	/**
	 * Clean a video post that still carries its platform ID (1.4.2 upgrade).
	 *
	 * A placeholder title becomes "Video 123"; a slug or GUID with the ID is
	 * rebuilt from the title. A title the owner typed is kept, even if it
	 * contains the ID.
	 *
	 * @param int $video_id Video post ID.
	 * @return bool True when anything changed.
	 */
	public static function clean_video_post( int $video_id ): bool {
		$post        = get_post( $video_id );
		$platform_id = (string) get_post_meta( $video_id, '_ms_platform_video_id', true );
		if ( ! $post || '' === $platform_id ) {
			return false;
		}

		if ( self::is_placeholder_title( $post->post_title, $platform_id ) ) {
			self::retitle_video( $video_id, self::neutral_title( $video_id ) );
			return true;
		}
		if ( self::carries_id( $post->post_name, $platform_id ) && ! self::carries_id( $post->post_title, $platform_id ) ) {
			self::retitle_video( $video_id, $post->post_title );
			return true;
		}
		if ( self::carries_id( $post->guid, $platform_id ) && ! self::carries_id( (string) get_permalink( $video_id ), $platform_id ) ) {
			self::set_guid( $video_id, (string) get_permalink( $video_id ) );
			return true;
		}
		return false;
	}

	/**
	 * Is this the exact file name an older MediaShield sideload gave a poster?
	 *
	 * Free: mediashield-<platform>-<id>.ext; Pro imports: <id>-thumbnail.ext;
	 * each with WordPress's -1/-2 and -scaled suffixes. Lets the rename find
	 * old posters without touching an owner image that merely contains the ID.
	 *
	 * @param string $name        File base name.
	 * @param string $platform_id Platform video ID.
	 * @return bool
	 */
	private static function is_old_poster_name( string $name, string $platform_id ): bool {
		$id = preg_quote( sanitize_file_name( $platform_id ), '/' );
		return (bool) preg_match( '/^(?:mediashield-[a-z]+-' . $id . '|' . $id . '-thumbnail)(?:-\d+)?(?:-scaled)?\.(?:jpe?g|png|gif|webp)$/i', $name );
	}

	/**
	 * REST-side bridge into maybe_fetch_thumbnail().
	 *
	 * The rest_after_insert_* action passes the WP_Post directly (no separate
	 * $post_id arg), so we wrap the signature here rather than overloading the
	 * save_post handler.
	 *
	 * @param \WP_Post $post Post object inserted/updated via REST.
	 */
	public static function maybe_fetch_thumbnail_rest( \WP_Post $post ): void {
		self::maybe_fetch_thumbnail( (int) $post->ID, $post );
	}

	/**
	 * Background job that fetches a platform video's poster (one video each).
	 */
	const FETCH_JOB = 'ms_fetch_poster';

	/**
	 * On video save, queue the platform poster if none is set.
	 *
	 * The fetch itself (the platform's oEmbed, then the image) runs in the
	 * FETCH_JOB background job, never inside the save request: a slow or
	 * down platform must not hold up the owner's save or another plugin
	 * creating a video (gate P9).
	 *
	 * @param int      $post_id Post ID.
	 * @param \WP_Post $post    Post object.
	 */
	public static function maybe_fetch_thumbnail( int $post_id, \WP_Post $post ): void {
		if ( defined( 'DOING_AUTOSAVE' ) && DOING_AUTOSAVE ) {
			return;
		}

		if ( wp_is_post_revision( $post_id ) ) {
			return;
		}

		$platform = get_post_meta( $post_id, '_ms_platform', true );
		$video_id = get_post_meta( $post_id, '_ms_platform_video_id', true );

		if ( empty( $video_id ) || 'self' === $platform ) {
			return;
		}
		// The job also asks YouTube and Vimeo whether the video still plays
		// (MSUX-10), so a video with a poster is queued too.
		if ( has_post_thumbnail( $post_id ) && ! in_array( $platform, array( 'youtube', 'vimeo' ), true ) ) {
			return;
		}

		$args = array( $post_id );
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			if ( ! as_has_scheduled_action( self::FETCH_JOB, $args, 'mediashield' ) ) {
				as_enqueue_async_action( self::FETCH_JOB, $args, 'mediashield' );
			}
		} elseif ( ! wp_next_scheduled( self::FETCH_JOB, $args ) ) {
			wp_schedule_single_event( time(), self::FETCH_JOB, $args );
		}
	}

	/**
	 * The background job: fetch the platform poster and make it the video's
	 * featured image, unless one was set meanwhile.
	 *
	 * @since 1.4.4
	 *
	 * @param int $post_id Video ID.
	 */
	public static function fetch_poster( $post_id ): void {
		$post_id = (int) $post_id;
		$post    = get_post( $post_id );
		if ( ! $post || 'mediashield_video' !== $post->post_type ) {
			return;
		}

		$platform = (string) get_post_meta( $post_id, '_ms_platform', true );
		$video_id = (string) get_post_meta( $post_id, '_ms_platform_video_id', true );
		if ( '' === $video_id || 'self' === $platform ) {
			return;
		}

		// Does the platform still play it? A removed or private YouTube or
		// Vimeo video is recorded now, after the save, not when a member
		// first fails to play it (MSUX-10). null: the platform cannot say.
		$plays = SourceStatus::check( $post_id );
		if ( false === $plays ) {
			SourceStatus::mark_unavailable( $post_id, 'removed' );
			return;
		}
		if ( true === $plays ) {
			SourceStatus::clear( $post_id );
		}

		if ( has_post_thumbnail( $post_id ) ) {
			return;
		}

		$thumbnail_url = self::get_thumbnail_url( $platform, $video_id );
		if ( '' === $thumbnail_url ) {
			return;
		}

		$result = self::sideload_poster( $thumbnail_url, $post_id, $platform, $video_id, $post->post_title );
		// YouTube has no maxresdefault image for older or low-resolution
		// videos; hqdefault exists for every video (MSUX-11).
		if ( is_wp_error( $result ) && 'youtube' === $platform ) {
			self::sideload_poster( "https://img.youtube.com/vi/{$video_id}/hqdefault.jpg", $post_id, $platform, $video_id, $post->post_title );
		}
	}

	/**
	 * Download a remote image and make it the video's poster (featured image).
	 *
	 * The one sideload for every platform poster, Free and Pro: the file is
	 * named by poster_filename() and the title never carries the platform ID.
	 *
	 * Wraps download_url() + wp_handle_sideload() instead of
	 * media_sideload_image() because the WP core helper infers the filename
	 * from the URL via a regex that requires `.jpg`/`.png`/etc. BEFORE any
	 * query string. Vimeo and Wistia serve thumbnails from CDN URLs that have
	 * no extension at all (e.g. `i.vimeocdn.com/video/…_d_640?region=us`), so
	 * media_sideload_image() rejects them with "Invalid image URL.". We build
	 * an explicit filename from the platform + video ID + content-type-derived
	 * extension instead, so every supported platform's thumbnail can be
	 * sideloaded regardless of URL shape.
	 *
	 * @param string $url       Remote image URL.
	 * @param int    $post_id   Parent post.
	 * @param string $platform  Platform slug (youtube/vimeo/wistia/bunny).
	 * @param string $video_id  Platform video ID, hashed into the file name.
	 * @param string $title     Post title, used for the attachment title.
	 * @return int|\WP_Error    Attachment ID on success, WP_Error on failure.
	 */
	public static function sideload_poster( string $url, int $post_id, string $platform, string $video_id, string $title ) {
		// Never over an image the owner chose: that is their asset, not ours.
		$current = (int) get_post_thumbnail_id( $post_id );
		if ( $current > 0 && ! self::is_platform_poster( $current ) ) {
			return new \WP_Error( 'mediashield_owner_poster', 'The video has a featured image the owner set; it is kept.' );
		}

		// Require the sideload helpers (these aren't loaded on frontend / REST).
		if ( ! function_exists( 'download_url' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}
		if ( ! function_exists( 'wp_handle_sideload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
		}
		if ( ! function_exists( 'wp_read_image_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$tmp = download_url( $url, 30 );
		if ( is_wp_error( $tmp ) ) {
			return $tmp;
		}

		// Read the downloaded file's MIME via WP's image checker; this also
		// confirms the payload is a real image, not (say) an HTML error page.
		$probe = wp_check_filetype_and_ext( $tmp, basename( $tmp ) );
		$mime  = (string) $probe['type']; // False when the temporary name has no image ending (older WordPress, or no Content-Type).
		if ( '' === $mime ) {
			// Fall back to finfo for URLs that don't pass WP's name-based hints.
			if ( function_exists( 'mime_content_type' ) ) {
				$mime = (string) @mime_content_type( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			}
		}
		if ( '' === $mime || 0 !== strpos( $mime, 'image/' ) ) {
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			return new \WP_Error( 'mediashield_thumbnail_not_image', sprintf( 'Downloaded payload is not an image (mime=%s).', $mime ) );
		}

		$ext_map = array(
			'image/jpeg' => 'jpg',
			'image/jpg'  => 'jpg',
			'image/png'  => 'png',
			'image/gif'  => 'gif',
			'image/webp' => 'webp',
		);
		$ext     = $ext_map[ $mime ] ?? 'jpg';

		$filename = self::poster_filename( $platform, $video_id, $post_id, $ext );

		$file_array = array(
			'name'     => $filename,
			'tmp_name' => $tmp,
		);

		// wp_handle_sideload moves the file into uploads/ and returns its
		// final URL + path; test_form=false skips the form-data check that
		// would otherwise reject a programmatic upload.
		$sideloaded = wp_handle_sideload(
			$file_array,
			array(
				'test_form' => false,
				'mimes'     => array(
					'jpg|jpeg' => 'image/jpeg',
					'png'      => 'image/png',
					'gif'      => 'image/gif',
					'webp'     => 'image/webp',
				),
			)
		);

		if ( isset( $sideloaded['error'] ) ) {
			@unlink( $tmp ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.unlink_unlink
			return new \WP_Error( 'mediashield_thumbnail_sideload_failed', (string) $sideloaded['error'] );
		}

		$attachment    = array(
			'post_mime_type' => $sideloaded['type'],
			'post_title'     => self::poster_title( $title, $video_id ),
			'post_content'   => '',
			'post_status'    => 'inherit',
		);
		$attachment_id = wp_insert_attachment( $attachment, $sideloaded['file'], $post_id, true );
		if ( is_wp_error( $attachment_id ) ) {
			return $attachment_id;
		}

		// Generate metadata + intermediate sizes so the thumbnail renders at
		// the size the theme requests (e.g. post grids ask for medium).
		$metadata = wp_generate_attachment_metadata( $attachment_id, $sideloaded['file'] );
		wp_update_attachment_metadata( $attachment_id, $metadata );
		update_post_meta( $attachment_id, self::PLATFORM_POSTER, 1 );
		set_post_thumbnail( $post_id, $attachment_id );

		return (int) $attachment_id;
	}

	/**
	 * The file name of a platform poster: never the platform video ID.
	 *
	 * The poster is shown to viewers who may not watch and listed by
	 * /wp/v2/media, and the ID of an unlisted video gets past Require login
	 * (Basecamp 10499285942). A keyed hash stays stable per video without
	 * revealing it. Used by sideload_poster() and the 1.4.2 rename.
	 *
	 * @param string $platform Platform slug.
	 * @param string $video_id Platform video ID.
	 * @param int    $post_id  Video post ID.
	 * @param string $ext      File extension, without the dot.
	 * @return string File name, e.g. mediashield-poster-1a2b3c4d5e6f.jpg.
	 */
	public static function poster_filename( string $platform, string $video_id, int $post_id, string $ext = 'jpg' ): string {
		return sprintf( 'mediashield-poster-%s.%s', substr( wp_hash( $platform . '|' . $video_id . '|' . $post_id ), 0, 12 ), $ext );
	}

	/**
	 * Is this attachment a poster MediaShield sideloaded, so it may be replaced or deleted?
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return bool False for anything the owner uploaded or picked.
	 */
	public static function is_platform_poster( int $attachment_id ): bool {
		return $attachment_id > 0 && '1' === (string) get_post_meta( $attachment_id, self::PLATFORM_POSTER, true );
	}

	/**
	 * Delete a poster MediaShield made, unless another post shows it.
	 *
	 * @param int $poster   Attachment ID.
	 * @param int $video_id The video it was made for.
	 */
	public static function delete_unused_poster( int $poster, int $video_id ): void {
		if ( ! self::is_platform_poster( $poster ) ) {
			return;
		}
		$shown_elsewhere = get_posts(
			array(
				// 'any' leaves out videos (hidden from search) and posts in the Trash.
				'post_type'     => get_post_types(),
				'post_status'   => get_post_stati(),
				'fields'        => 'ids',
				'numberposts'   => 1,
				'post__not_in'  => array( $video_id ),
				'no_found_rows' => true,
				'meta_key'      => '_thumbnail_id', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'    => (string) $poster, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);
		if ( ! $shown_elsewhere ) {
			wp_delete_attachment( $poster, true );
		}
	}

	/**
	 * Remember a video's poster before a newer one MediaShield made takes its place.
	 *
	 * @param int    $meta_id  Meta row (unused).
	 * @param int    $post_id  Post ID.
	 * @param string $meta_key Meta key.
	 * @param mixed  $value    New value.
	 */
	public static function note_replaced_poster( $meta_id, $post_id, $meta_key, $value ): void {
		if ( '_thumbnail_id' !== $meta_key || 'mediashield_video' !== get_post_type( $post_id ) || ! self::is_platform_poster( (int) $value ) ) {
			return;
		}
		$old = (int) get_post_thumbnail_id( $post_id );
		// Made for this video: one borrowed from another video belongs there.
		if ( $old !== (int) $value && (int) wp_get_post_parent_id( $old ) === (int) $post_id ) {
			self::$replaced[ (int) $post_id ] = $old;
		}
	}

	/**
	 * The new poster is saved: the old one MediaShield made goes.
	 *
	 * @param int    $meta_id  Meta row (unused).
	 * @param int    $post_id  Post ID.
	 * @param string $meta_key Meta key.
	 */
	public static function drop_replaced_poster( $meta_id, $post_id, $meta_key ): void {
		if ( '_thumbnail_id' !== $meta_key || empty( self::$replaced[ (int) $post_id ] ) ) {
			return;
		}
		$old = self::$replaced[ (int) $post_id ];
		unset( self::$replaced[ (int) $post_id ] );
		self::delete_unused_poster( $old, (int) $post_id );
	}

	/**
	 * Does this text reveal the platform video ID, in any form WordPress stores it?
	 *
	 * Matches the raw ID, its file-name form and its slug form (lower case),
	 * case-insensitively.
	 *
	 * @param string $text     File name, title, slug, URL or caption.
	 * @param string $video_id Platform video ID.
	 * @return bool
	 */
	public static function carries_id( string $text, string $video_id ): bool {
		if ( '' === $text || '' === $video_id ) {
			return false;
		}
		foreach ( array_unique( array( $video_id, sanitize_file_name( $video_id ), sanitize_title( $video_id ) ) ) as $form ) {
			if ( '' !== $form && false !== stripos( $text, $form ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The poster URL a viewer may be shown. Read every poster through this.
	 *
	 * A poster whose file name still carries the platform ID (saved before
	 * 1.4.2 and not renamed yet) is left out for a viewer who may not watch.
	 * A YouTube video with no poster yet (the background job has not run)
	 * shows YouTube's own image to a viewer who may watch, with no request
	 * from this site (MSUX-11); it names the video ID, so never to others.
	 *
	 * @param int       $video_id  Video post ID.
	 * @param string    $size      Image size.
	 * @param bool|null $may_watch The render's own access decision; null asks AccessControl.
	 * @return string URL, or '' when there is none to show.
	 */
	public static function poster_url( int $video_id, string $size = 'large', ?bool $may_watch = null ): string {
		$url = (string) get_the_post_thumbnail_url( $video_id, $size );
		if ( '' === $url ) {
			$platform_id = (string) get_post_meta( $video_id, '_ms_platform_video_id', true );
			// Not for a video YouTube no longer plays: its image is gone too.
			if ( 'youtube' !== get_post_meta( $video_id, '_ms_platform', true ) || ! preg_match( '/^[A-Za-z0-9_-]{11}$/', $platform_id ) || null !== SourceStatus::get( $video_id ) ) {
				return '';
			}
			if ( null === $may_watch ) {
				$may_watch = \MediaShield\Access\AccessControl::can_watch( $video_id, get_current_user_id() )['allowed'];
			}
			return $may_watch ? 'https://i.ytimg.com/vi/' . $platform_id . '/hqdefault.jpg' : '';
		}
		if ( ! self::carries_id( wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ), (string) get_post_meta( $video_id, '_ms_platform_video_id', true ) ) ) {
			return $url;
		}
		if ( null === $may_watch ) {
			$may_watch = \MediaShield\Access\AccessControl::can_watch( $video_id, get_current_user_id() )['allowed'];
		}
		return $may_watch ? $url : '';
	}

	/**
	 * An attachment title that never carries the platform ID.
	 *
	 * The placeholder title "youtube - <id>" (and Bunny's, which keeps it)
	 * would put the ID in the title and slug.
	 *
	 * @param string $title    Proposed title.
	 * @param string $video_id Platform video ID.
	 * @return string
	 */
	private static function poster_title( string $title, string $video_id ): string {
		return ( '' === $title || self::carries_id( $title, $video_id ) ) ? __( 'Video poster', 'mediashield' ) : $title;
	}

	/**
	 * Queue the 1.4.2 poster rename while it is pending. Repairs itself if the action is lost.
	 */
	public static function ensure_rename_job(): void {
		if ( false !== get_option( self::RENAME_PENDING, false ) ) {
			\MediaShield\Cron\Cleanup::schedule_single( self::RENAME_JOB, time() + MINUTE_IN_SECONDS );
		}
	}

	/**
	 * One pass of the 1.4.2 upgrade: clean the next videos' titles and slugs, and rename their posters.
	 *
	 * Walks platform videos in ID order after the stored cursor, so a pass
	 * interrupted half way resumes where it stopped, and a 2000-video site is
	 * done in small background pages. The option is removed when none are left.
	 */
	public static function rename_batch(): void {
		global $wpdb;

		$batch  = max( 10, min( 200, (int) apply_filters( 'mediashield_poster_rename_batch_size', 50 ) ) );
		$cursor = (int) get_option( self::RENAME_PENDING, 0 );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off background walk; ID > cursor paging is not expressible in WP_Query.
		$ids = $wpdb->get_col(
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->posts} p
				 INNER JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_ms_platform_video_id' AND m.meta_value <> ''
				 WHERE p.post_type = 'mediashield_video' AND p.ID > %d
				 ORDER BY p.ID ASC LIMIT %d",
				$cursor,
				$batch
			)
		);

		if ( empty( $ids ) ) {
			delete_option( self::RENAME_PENDING );
			return;
		}

		foreach ( $ids as $id ) {
			self::clean_video_post( (int) $id );
			self::rename_posters( (int) $id );
		}

		update_option( self::RENAME_PENDING, (int) end( $ids ), false );
		\MediaShield\Cron\Cleanup::schedule_single( self::RENAME_JOB, time() + MINUTE_IN_SECONDS );
	}

	/**
	 * Rename every image of this video whose name, title or text carries its platform ID.
	 *
	 * Covers the featured image and any image attached to the video (an older
	 * poster replaced by a newer one is still listed by /wp/v2/media). Posters
	 * with no ID in them, such as one the owner uploaded, are left alone.
	 *
	 * @param int $video_id Video post ID.
	 * @return int How many attachments changed.
	 */
	public static function rename_posters( int $video_id ): int {
		$platform_id = (string) get_post_meta( $video_id, '_ms_platform_video_id', true );
		if ( '' === $platform_id ) {
			return 0;
		}

		$children = get_children(
			array(
				'post_parent'    => $video_id,
				'post_type'      => 'attachment',
				'post_mime_type' => 'image',
				'fields'         => 'ids',
			)
		);
		$ids      = array_unique( array_filter( array_map( 'intval', array_merge( array( (int) get_post_thumbnail_id( $video_id ) ), $children ) ) ) );

		$changed = 0;
		foreach ( $ids as $id ) {
			if ( self::rename_attachment( $id, $video_id, $platform_id ) ) {
				++$changed;
			}
		}
		return $changed;
	}

	/**
	 * Rename one poster: its file and every size, title, slug, GUID, caption and alt text.
	 *
	 * @param int    $id          Attachment ID.
	 * @param int    $video_id    Video post ID.
	 * @param string $platform_id Platform video ID.
	 * @return bool True when anything changed.
	 */
	private static function rename_attachment( int $id, int $video_id, string $platform_id ): bool {
		$post = get_post( $id );
		if ( ! $post || 'attachment' !== $post->post_type ) {
			return false;
		}

		$file = (string) get_attached_file( $id, true );
		// Only posters MediaShield made: marked, or still under the exact old
		// sideload name. An owner image that merely contains the ID is theirs.
		if ( ! self::is_platform_poster( $id ) && ! self::is_old_poster_name( wp_basename( $file ), $platform_id ) ) {
			return false;
		}
		$meta = wp_get_attachment_metadata( $id, true );
		$meta = is_array( $meta ) ? $meta : array();
		$alt  = (string) get_post_meta( $id, '_wp_attachment_image_alt', true );

		$file_leaks = '' !== $file && self::carries_id( wp_basename( $file ) . ' ' . ( $meta['original_image'] ?? '' ), $platform_id );
		$text_leaks = self::carries_id( implode( ' ', array( $post->post_title, $post->post_name, $post->post_excerpt, $post->post_content, $alt ) ), $platform_id );
		if ( ! $file_leaks && ! $text_leaks && ! self::carries_id( $post->guid, $platform_id ) ) {
			return false;
		}

		if ( $file_leaks && file_exists( $file ) ) {
			$dir      = dirname( $file );
			$old_stem = pathinfo( (string) ( $meta['original_image'] ?? $file ), PATHINFO_FILENAME );
			$new_stem = pathinfo( wp_unique_filename( $dir, self::poster_filename( (string) get_post_meta( $video_id, '_ms_platform', true ), $platform_id, $video_id, strtolower( pathinfo( $file, PATHINFO_EXTENSION ) ) ) ), PATHINFO_FILENAME );

			// Sizes, the main file and the pre-scaling original all start with
			// the same stem; each moves to the same name under the new stem.
			$move = static function ( string $name ) use ( $dir, $old_stem, $new_stem ): string {
				if ( 0 !== strpos( $name, $old_stem ) ) {
					return $name;
				}
				$to = $new_stem . substr( $name, strlen( $old_stem ) );
				if ( file_exists( $dir . '/' . $name ) && ! file_exists( $dir . '/' . $to ) ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename, WordPress.PHP.NoSilencedErrors.Discouraged -- Renaming inside uploads; a failure keeps the old name.
					if ( ! @rename( $dir . '/' . $name, $dir . '/' . $to ) ) {
						return $name;
					}
				}
				return $to;
			};

			foreach ( $meta['sizes'] ?? array() as $size => $data ) {
				if ( ! empty( $data['file'] ) ) {
					$meta['sizes'][ $size ]['file'] = $move( (string) $data['file'] );
				}
			}
			$original = (string) ( $meta['original_image'] ?? '' );
			if ( '' !== $original ) {
				$meta['original_image'] = $move( $original );
			}
			$new_file = $dir . '/' . $move( wp_basename( $file ) );
			if ( $new_file !== $file ) {
				update_attached_file( $id, $new_file );
				$meta['file'] = _wp_relative_upload_path( $new_file );
			}
			wp_update_attachment_metadata( $id, $meta );
		}

		$title = self::carries_id( $post->post_title, $platform_id ) ? self::poster_title( (string) get_post_field( 'post_title', $video_id ), $platform_id ) : $post->post_title;
		wp_update_post(
			array(
				'ID'           => $id,
				'post_title'   => $title,
				'post_name'    => self::carries_id( $post->post_name, $platform_id ) ? sanitize_title( $title ) : $post->post_name,
				'post_excerpt' => self::carries_id( $post->post_excerpt, $platform_id ) ? '' : $post->post_excerpt,
				'post_content' => self::carries_id( $post->post_content, $platform_id ) ? '' : $post->post_content,
			)
		);
		self::set_guid( $id, (string) wp_get_attachment_url( $id ) );
		if ( self::carries_id( $alt, $platform_id ) ) {
			update_post_meta( $id, '_wp_attachment_image_alt', $title );
		}
		// Named after the platform ID, so MediaShield made it.
		update_post_meta( $id, self::PLATFORM_POSTER, 1 );

		return true;
	}

	/**
	 * Get thumbnail URL for a platform video.
	 *
	 * @param string $platform Platform identifier.
	 * @param string $video_id Platform video ID.
	 * @return string Thumbnail URL or empty string.
	 */
	private static function get_thumbnail_url( string $platform, string $video_id ): string {
		switch ( $platform ) {
			case 'youtube':
				return "https://img.youtube.com/vi/{$video_id}/maxresdefault.jpg";

			case 'vimeo':
				$response = wp_remote_get(
					"https://vimeo.com/api/oembed.json?url=https://vimeo.com/{$video_id}",
					array( 'timeout' => 15 )
				);
				if ( ! is_wp_error( $response ) ) {
					$data = json_decode( wp_remote_retrieve_body( $response ), true );
					return $data['thumbnail_url'] ?? '';
				}
				return '';

			case 'bunny':
				// Delegate to pro BunnyStream driver if available.
				if ( class_exists( '\MediaShieldPro\Upload\Drivers\BunnyStream' ) ) {
					$driver = new \MediaShieldPro\Upload\Drivers\BunnyStream();
					return $driver->get_thumbnail_url( $video_id );
				}
				return '';

			case 'wistia':
				$response = wp_remote_get(
					"https://fast.wistia.com/oembed?url=https://home.wistia.com/medias/{$video_id}",
					array( 'timeout' => 15 )
				);
				if ( ! is_wp_error( $response ) ) {
					$data = json_decode( wp_remote_retrieve_body( $response ), true );
					return $data['thumbnail_url'] ?? '';
				}
				return '';

			default:
				return '';
		}
	}
}
