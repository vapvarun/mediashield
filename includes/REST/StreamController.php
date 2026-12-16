<?php
/**
 * REST API controller for streaming self-hosted video files.
 *
 * Serves protected video files through a permissioned REST endpoint
 * instead of direct file access. Note the .htaccess deny rule in that
 * directory is Apache-only - nginx ignores it, so direct access may well be
 * possible on the host. See Admin\HealthCheck, which tests it rather than
 * assuming. This endpoint is the only path that actually enforces access.
 *
 * Route:
 *   GET /mediashield/v1/stream/{video_id} — Stream a self-hosted video
 *
 * @package MediaShield\REST
 */

namespace MediaShield\REST;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use MediaShield\Access\AccessControl;
use MediaShield\Access\SessionManager;
use MediaShield\Embed\EmbedLink;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_Error;

/**
 * Class StreamController
 *
 * REST API controller for streaming self-hosted video files.
 *
 * @since 1.0.0
 */
class StreamController extends WP_REST_Controller {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'mediashield/v1';

	/**
	 * MIME types for supported video formats.
	 *
	 * @var array<string, string>
	 */
	private const MIME_TYPES = array(
		'mp4'  => 'video/mp4',
		'webm' => 'video/webm',
		'mov'  => 'video/quicktime',
		'm4v'  => 'video/x-m4v',
	);

	/**
	 * Register routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/stream/(?P<video_id>\d+)',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'stream_video' ),
				'permission_callback' => array( $this, 'stream_permissions_check' ),
				'args'                => array(
					'video_id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
					'ms_token' => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
						'description'       => 'Signed viewer token, for media elements that cannot send an auth header.',
					),
				),
			)
		);

		// A fresh stream URL for a player whose printed one went stale: the
		// page HTML outlived the signed token (page cache, long-open tab,
		// rotated salts). Unlike the stream itself this is called by script,
		// so the REST nonce authenticates the viewer and can_watch() decides.
		register_rest_route(
			$this->namespace,
			'/stream/(?P<video_id>\d+)/url',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'stream_url' ),
				'permission_callback' => array( $this, 'stream_url_permissions_check' ),
				'args'                => array(
					'video_id' => array(
						'type'              => 'integer',
						'required'          => true,
						'sanitize_callback' => 'absint',
					),
				),
			)
		);
	}

	/**
	 * The gated stream URL for a viewer, carrying a signed identity token.
	 *
	 * The one place that mints it, for the URL printed into the page and the
	 * one handed out again when that copy expires.
	 *
	 * @param int $video_id Video post ID.
	 * @param int $user_id  Viewer the token names (0 for a guest).
	 * @return string Absolute URL.
	 */
	public static function signed_url( int $video_id, int $user_id ): string {
		// Where it is shown travels with it, for a grant scoped to one page
		// (AccessControl::context()); a refresh keeps it (player-wrapper.js).
		$context = AccessControl::context_string();
		return add_query_arg(
			array_filter(
				array(
					'ms_token'   => EmbedLink::token( $video_id, $user_id, EmbedLink::STREAM_TTL ),
					'ms_context' => rawurlencode( $context ),
				)
			),
			rest_url( 'mediashield/v1/stream/' . $video_id )
		);
	}

	/**
	 * Permission check for the URL refresh: the viewer must be allowed to watch.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return bool|WP_Error
	 */
	public function stream_url_permissions_check( WP_REST_Request $request ): bool|WP_Error {
		// The same gates as the page render, in the same order: a real,
		// published video first, then the viewer's access.
		// An unpublished video answers exactly like an unknown id, so nobody can
		// probe which ids are drafts (BC#10499264493).
		$video = get_post( (int) $request->get_param( 'video_id' ) );
		if ( ! self::viewable( $video, get_current_user_id() ) ) {
			return new WP_Error( 'mediashield_not_found', __( 'Video not found.', 'mediashield' ), array( 'status' => 404 ) );
		}

		$access = AccessControl::can_watch( (int) $video->ID, get_current_user_id() );
		if ( ! $access['allowed'] ) {
			return new WP_Error( 'mediashield_access_denied', $access['reason'], array( 'status' => 403 ) );
		}
		return true;
	}

	/**
	 * Hand out a freshly signed stream URL.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function stream_url( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$video_id = (int) $request->get_param( 'video_id' );

		// Exactly the page render's two steps (Renderer::addresses() then
		// protect_addresses()), so a refresh can never hand out an address
		// the page would withhold: our signed /stream URL for a self-hosted
		// file, a freshly signed provider URL (Pro's Bunny HLS) otherwise.
		$addresses = \MediaShield\Player\Renderer::addresses( $video_id );
		if ( get_option( 'ms_enabled', true ) ) {
			$addresses = \MediaShield\Player\Renderer::protect_addresses( $video_id, $addresses );
			if ( $addresses['access_denied'] ) {
				return new WP_Error( 'mediashield_access_denied', __( 'You do not have access to this video.', 'mediashield' ), array( 'status' => 403 ) );
			}
		}

		// A self-hosted video added as a file link has no signed stream: the
		// page plays its (protected) link, so Preview gets that same link.
		$url = $addresses['stream_url'];
		if ( '' === $url && 'self' === $addresses['platform'] ) {
			$url = $addresses['source_url'];
		}
		if ( '' === $url ) {
			return new WP_Error( 'mediashield_no_stream', __( 'This video has no stream address to refresh.', 'mediashield' ), array( 'status' => 404 ) );
		}

		return rest_ensure_response( array( 'url' => $url ) );
	}


	/**
	 * Can this viewer reach this video's stream at all, before access rules?
	 * A published video, or any video the viewer can edit (the Videos screen's
	 * Preview of a draft, Basecamp 10585699331). Anything else answers like an
	 * unknown id, so a draft id cannot be probed (BC#10499264493). Whether the
	 * viewer may watch is AccessControl::can_watch(), not this.
	 *
	 * @param \WP_Post|null $video   Post.
	 * @param int           $user_id Viewer.
	 * @return bool
	 */
	private static function viewable( $video, int $user_id ): bool {
		return $video instanceof \WP_Post
			&& 'mediashield_video' === $video->post_type
			&& ( 'publish' === $video->post_status || ( $user_id > 0 && user_can( $user_id, 'edit_post', $video->ID ) ) );
	}

	/**
	 * Permission check — uses the same mediashield_can_watch filter as SessionController.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return bool|WP_Error
	 */
	public function stream_permissions_check( WP_REST_Request $request ): bool|WP_Error {
		$video_id = (int) $request->get_param( 'video_id' );
		$user_id  = get_current_user_id();

		// A <video src> cannot send an X-WP-Nonce header, so WordPress ignores
		// the session cookie on this request and every viewer arrives as user 0
		// - a logged-in member would be told to log in. That is why the player
		// attaches a signed token instead: it names the viewer the URL was
		// minted for, exactly as embed links do for native apps.
		//
		// The token is identity, not authorisation. can_watch() still runs
		// below for the named viewer on every range request, so access revoked
		// mid-playback is refused on the next one and the token cannot outlive
		// the permission it was issued under.
		$token = (string) $request->get_param( 'ms_token' );
		if ( '' !== $token ) {
			$claim = EmbedLink::verify( $token );

			// A token that does not verify, or names a different video, is
			// treated as absent rather than as a denial: the caller may still
			// be a properly authenticated request that also carried junk.
			if ( null !== $claim && $claim['video_id'] === $video_id ) {
				$user_id = $claim['user_id'];
				// A link minted before Viewers > Stop playback serves no more ranges (Basecamp 10572492013).
				if ( SessionManager::playback_stopped_since( $user_id, $claim['expires'] - EmbedLink::STREAM_TTL ) ) {
					return new WP_Error( 'mediashield_session_ended', __( 'This video was stopped by the site.', 'mediashield' ), array( 'status' => 403 ) );
				}
			}
		}

		// Checked here, where the token has named the viewer: stream_video() runs as user 0.
		if ( ! self::viewable( get_post( $video_id ), $user_id ) ) {
			return new WP_Error( 'not_found', __( 'Video not found.', 'mediashield' ), array( 'status' => 404 ) );
		}

		$access = AccessControl::can_watch( $video_id, $user_id );
		if ( ! $access['allowed'] ) {
			return new WP_Error(
				'mediashield_access_denied',
				$access['reason'],
				array( 'status' => 403 )
			);
		}

		return true;
	}

	/**
	 * Stream the video file with proper headers and range support.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error|void Returns error on failure, streams and exits on success.
	 */
	public function stream_video( WP_REST_Request $request ) {
		$video_id = (int) $request->get_param( 'video_id' );

		// Published-or-editor is decided in stream_permissions_check() (viewable()).
		$video = get_post( $video_id );
		if ( ! $video || 'mediashield_video' !== $video->post_type ) {
			return new WP_Error( 'not_found', __( 'Video not found.', 'mediashield' ), array( 'status' => 404 ) );
		}

		// Only self-hosted videos are served through this endpoint.
		$platform = get_post_meta( $video_id, '_ms_platform', true );
		if ( 'self' !== $platform ) {
			return new WP_Error( 'not_self_hosted', __( 'This endpoint only serves self-hosted videos.', 'mediashield' ), array( 'status' => 400 ) );
		}

		$file_path = self::resolve_file( $video_id );
		if ( '' === $file_path ) {
			return new WP_Error( 'file_not_found', __( 'Video file not found on disk.', 'mediashield' ), array( 'status' => 404 ) );
		}

		$this->serve_file( $file_path );
	}

	/**
	 * The local file a self-hosted video plays from, or '' when it has none.
	 *
	 * An uploaded video names its file in `_ms_platform_video_id`. A video made
	 * by pasting a URL has only `_ms_source_url`, and this used to 404 on it as
	 * soon as Hide Source routed playback here (BC#10258678064). That URL is
	 * served from disk when it points into this site's uploads directory. An
	 * external URL has no local file and returns '' - Protection then leaves it
	 * unrouted, because we cannot gate a file we do not host.
	 *
	 * @param int $video_id Video post ID.
	 * @return string Absolute readable path, or ''.
	 */
	public static function resolve_file( int $video_id ): string {
		$uploads  = wp_upload_dir();
		$filename = (string) get_post_meta( $video_id, '_ms_platform_video_id', true );

		if ( '' !== $filename ) {
			$path = trailingslashit( $uploads['basedir'] ) . 'mediashield/' . sanitize_file_name( $filename );
		} else {
			// Compare without the scheme: a URL pasted as http on an https site
			// is still the same file.
			$source = preg_replace( '#^https?:#i', '', (string) get_post_meta( $video_id, '_ms_source_url', true ) );
			$base   = trailingslashit( preg_replace( '#^https?:#i', '', $uploads['baseurl'] ) );
			if ( '' === $source || 0 !== strpos( $source, $base ) ) {
				return '';
			}
			$path = $uploads['basedir'] . '/' . rawurldecode( (string) wp_parse_url( substr( $source, strlen( $base ) ), PHP_URL_PATH ) );

			// Video types only: a pasted URL must not turn this into a reader
			// for whatever else lives in uploads (exports, backups).
			if ( ! isset( self::MIME_TYPES[ strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) ] ) ) {
				return '';
			}
		}

		// realpath() inside the uploads root, so a "../" in a pasted URL cannot
		// reach wp-config.php or anything else outside it.
		$real = realpath( $path );
		$root = realpath( $uploads['basedir'] );
		if ( ! $real || ! $root || 0 !== strpos( $real, trailingslashit( $root ) ) || ! is_readable( $real ) ) {
			return '';
		}

		// Files in our protected folder play only for the video that uploaded
		// them. Otherwise anyone who may edit one video could name another
		// video's file in their own and stream it past that video's rules.
		// stripos, not strpos: on a case-insensitive disk the folder can be
		// spelled another way, and over-matching only ever asks for a claim.
		//
		// While the upgrade backfill runs, a video that existed at the update
		// and has no claim row yet keeps playing so an update never breaks a
		// lesson. Later videos get no such grace.
		$private = realpath( trailingslashit( $uploads['basedir'] ) . 'mediashield' );
		if ( $private && 0 === stripos( $real, trailingslashit( $private ) ) ) {
			$owned   = get_post_meta( $video_id, '_ms_owned_file', true );
			$grace   = (int) get_option( 'ms_file_claims_pending', 0 );
			$legacy  = $grace > 0 && $video_id <= $grace && ! metadata_exists( 'post', $video_id, '_ms_owned_file' );
			if ( basename( $real ) !== $owned && ! $legacy ) {
				return '';
			}
		}

		return $real;
	}

	/**
	 * Which bytes does a "Range: bytes=..." header ask for?
	 *
	 * RFC 9110 14.1.1: "bytes=-N" is the last N bytes, and an end past the
	 * file means "to the end". Unsatisfiable only when the start is past the
	 * file (the caller answers 416).
	 *
	 * @param string $header    Range header value.
	 * @param int    $file_size File size in bytes.
	 * @return array{0:int,1:int}|null First and last byte, or null when unsatisfiable.
	 */
	public static function byte_range( string $header, int $file_size ): ?array {
		$start = 0;
		$end   = $file_size - 1;
		if ( ! preg_match( '/bytes=(\d*)-(\d*)/', $header, $matches ) ) {
			return array( $start, $end );
		}

		if ( '' === $matches[1] && '' !== $matches[2] ) {
			$start = max( 0, $file_size - (int) $matches[2] );
		} else {
			if ( '' !== $matches[1] ) {
				$start = (int) $matches[1];
			}
			if ( '' !== $matches[2] ) {
				$end = min( (int) $matches[2], $file_size - 1 );
			}
		}

		return ( $start > $end || $start >= $file_size ) ? null : array( $start, $end );
	}

	/**
	 * Serve a video file with HTTP range support for seeking.
	 *
	 * @param string $file_path Absolute path to the video file.
	 */
	private function serve_file( string $file_path ): void {
		$file_size = filesize( $file_path );
		$ext       = strtolower( pathinfo( $file_path, PATHINFO_EXTENSION ) );
		$mime      = self::MIME_TYPES[ $ext ] ?? 'application/octet-stream';

		// Determine byte range.
		$start = 0;
		$end   = $file_size - 1;

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- HTTP_RANGE is a standard header parsed below.
		$range_header = isset( $_SERVER['HTTP_RANGE'] ) ? wp_unslash( $_SERVER['HTTP_RANGE'] ) : '';

		if ( ! empty( $range_header ) ) {
			// Parse Range: bytes=start-end.
			if ( preg_match( '/bytes=(\d*)-(\d*)/', $range_header ) ) {
				$range = self::byte_range( $range_header, (int) $file_size );
				if ( null === $range ) {
					status_header( 416 );
					header( "Content-Range: bytes */{$file_size}" );
					exit;
				}
				list( $start, $end ) = $range;

				status_header( 206 );
				header( "Content-Range: bytes {$start}-{$end}/{$file_size}" );
			}
		} else {
			status_header( 200 );
		}

		$length = $end - $start + 1;

		// Send headers.
		header( "Content-Type: {$mime}" );
		header( "Content-Length: {$length}" );
		header( 'Accept-Ranges: bytes' );
		header( 'Cache-Control: no-store, no-cache, must-revalidate' );
		header( 'Pragma: no-cache' );

		// Prevent output buffering from interfering.
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- ob_end_clean may fail if no buffer active.
		while ( ob_get_level() ) {
			@ob_end_clean();
		}

		// Open and serve the requested range.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Streaming binary video file.
		$fp = fopen( $file_path, 'rb' );
		if ( ! $fp ) {
			status_header( 500 );
			exit;
		}

		if ( $start > 0 ) {
			fseek( $fp, $start );
		}

		// Read in 8KB chunks to avoid memory issues with large files.
		$chunk_size = 8 * KB_IN_BYTES;
		$remaining  = $length;

		while ( $remaining > 0 && ! feof( $fp ) && connection_status() === CONNECTION_NORMAL ) {
			$read_size = min( $chunk_size, $remaining );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Streaming binary video data.
			$data = fread( $fp, $read_size );
			if ( false === $data ) {
				break;
			}
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Binary video data.
			echo $data;
			flush();
			$remaining -= strlen( $data );
		}

		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closing file handle opened above.
		fclose( $fp );
		exit;
	}
}
