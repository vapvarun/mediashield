<?php
/**
 * Detect and wrap video embeds with MediaShield protection.
 *
 * Hooks into template_redirect to buffer output. Replaces detected iframes
 * with .ms-player-target divs for JS adapter initialization — no more raw
 * iframes. Extracts platform video IDs from embed URLs.
 *
 * @package MediaShield\Player
 */

namespace MediaShield\Player;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use MediaShield\Core\Assets;
use MediaShield\Support\Platforms;

/**
 * Class PlayerWrapper
 *
 * Detects and wraps video embeds with MediaShield protection.
 *
 * @since 1.0.0
 */
class PlayerWrapper {

	/**
	 * The embeds the wrapper recognises, platform => pattern. Iframe patterns
	 * capture the src in group 1. One list for the page buffer and for content
	 * rendered elsewhere (withhold_in_content()), so the two never disagree.
	 */
	private const EMBED_PATTERNS = array(
		'youtube' => '/<iframe[^>]*\ssrc=["\']([^"\']*(?:youtube\.com\/embed|youtube-nocookie\.com\/embed)[^"\']*)["\'][^>]*><\/iframe>/i',
		'vimeo'   => '/<iframe[^>]*\ssrc=["\']([^"\']*player\.vimeo\.com\/video[^"\']*)["\'][^>]*><\/iframe>/i',
		'bunny'   => '/<iframe[^>]*\ssrc=["\']([^"\']*(?:iframe|player)\.mediadelivery\.net[^"\']*)["\'][^>]*><\/iframe>/i',
		'wistia'  => '/<div[^>]*class=["\'][^"\']*wistia_embed\s+wistia_async_([a-z0-9]+)[^"\']*["\'][^>]*>.*?<\/div>/is',
		'self'    => '/<video[^>]*>.*?<\/video>/is',
	);

	/**
	 * Register the output buffer hook.
	 */
	public static function register(): void {
		add_action( 'template_redirect', array( __CLASS__, 'start_buffer' ) );
		// Post content leaves the single page too: archives, search, feeds, the
		// REST API's content.rendered, excerpts. Withhold a gated video there
		// as well (Basecamp 10571128793). Late, after oEmbed and blocks render.
		add_filter( 'the_content', array( __CLASS__, 'withhold_in_content' ), 99 );
		add_filter( 'the_excerpt', array( __CLASS__, 'withhold_in_content' ), 99 );
	}

	/**
	 * Start output buffering on frontend pages.
	 */
	public static function start_buffer(): void {
		/**
		 * Filter whether MediaShield output buffering is enabled.
		 *
		 * Return false to disable automatic video detection via output buffering.
		 * Useful when using only shortcodes/blocks, or when OB conflicts with
		 * caching plugins.
		 *
		 * @since 1.1.0
		 *
		 * @param bool $enable Whether to enable output buffering. Default true.
		 */
		if ( ! apply_filters( 'mediashield_enable_output_buffer', true ) ) {
			return;
		}

		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() ) {
			return;
		}

		if ( ! get_option( 'ms_enabled', true ) ) {
			return;
		}

		// ONLY WRAP WHAT WE CAN ALSO PLAY.
		//
		// process_buffer() runs inside an output-buffer callback, which fires at
		// shutdown - after wp_head() and wp_footer() have printed. Its
		// Assets::enqueue() call therefore did nothing: it marked handles for
		// output that had already happened. So the auto-wrap replaced every
		// embed it recognised with a player container and loaded none of the
		// JavaScript that turns a container into a player, leaving a blank box
		// where the video used to be - on every platform. (It went unseen for
		// Bunny only because a separate defect stopped Bunny embeds matching at
		// all, so they were left alone and played unprotected.)
		//
		// Printing the assets from inside the callback is not available either:
		// PHP refuses ob_start() in an output-buffering display handler, and
		// hand-writing script tags would drop dependency order and the
		// wp_localize_script payload the player reads its config from.
		//
		// So the decision moves to here, at template_redirect, which still runs
		// before wp_head(). If this page's content has something worth wrapping,
		// enqueue properly and buffer. If not, do not buffer at all - a theme
		// that injects an embed we never see keeps its own markup and plays
		// unprotected, which is what it did before and is far better than a
		// container with no player behind it.
		$found = self::content_embed_kinds();

		if ( empty( $found ) ) {
			return;
		}

		// Flag adaptive platforms BEFORE enqueueing, not during the buffer.
		// Assets listens for this and pulls in the streaming library; firing it
		// from process_buffer() - as the wrapping code does - lands after
		// wp_footer() has printed, so the library never loaded on this path and
		// a direct-play Bunny stream only ever played in Safari.
		foreach ( $found as $platform ) {
			if ( Platforms::needs_adaptive_player( $platform ) ) {
				do_action( 'mediashield_needs_shaka' );
				break;
			}
		}

		Assets::enqueue();

		ob_start( array( __CLASS__, 'process_buffer' ) );
	}

	/**
	 * Cheap look at this page's own content for something the wrapper handles.
	 *
	 * Deliberately a substring test on the queried post's content rather than
	 * the full set of wrapping regexes: this runs on every front-end request, it
	 * only decides whether buffering is worth starting, and process_buffer()
	 * does the precise matching afterwards. A false positive costs one buffered
	 * page; running six regexes on every request to avoid that would cost more.
	 *
	 * Content is the only thing inspected, so an embed printed by the theme
	 * rather than stored in the post is not detected. That is the documented
	 * limit of the auto-wrap, and the `mediashield_force_output_buffer` filter
	 * exists for sites that need it anyway.
	 *
	 * @return string[] Platform slugs whose signature appears in the content.
	 */
	private static function content_embed_kinds(): array {
		/**
		 * Force output buffering on regardless of what this page's content holds.
		 *
		 * For themes and page builders that print video embeds without storing
		 * them in post content, where the auto-wrap would otherwise never see
		 * them.
		 *
		 * @since 1.3.0
		 *
		 * @param bool $force Whether to buffer unconditionally. Default false.
		 */
		$signatures = array(
			'youtube.com/embed'          => 'youtube',
			'youtube-nocookie.com/embed' => 'youtube',
			// The plain links an embed block or a bare URL line store: the
			// iframe only appears at render time through oEmbed, so its own
			// signature is never in the saved content. 'vimeo.com/' also
			// covers player.vimeo.com/video.
			'youtube.com/watch'          => 'youtube',
			'youtu.be/'                  => 'youtube',
			'vimeo.com/'                 => 'vimeo',
			'iframe.mediadelivery.net'   => 'bunny',
			'player.mediadelivery.net'   => 'bunny',
			'wistia_async_'              => 'wistia',
			'<video'                     => Platforms::SELF_HOSTED,
			// Core's [video] shortcode stores no tag: its <video> is
			// printed at render time, so without this a post holding
			// only the shortcode was never buffered and a guest got the
			// file's address and a download link.
			'[video'                     => Platforms::SELF_HOSTED,
		);

		if ( (bool) apply_filters( 'mediashield_force_output_buffer', false ) ) {
			// Nothing was sniffed, so assume the page may hold anything - which
			// includes the adaptive platforms.
			return array_values( array_unique( $signatures ) );
		}

		$queried = get_queried_object();

		if ( ! $queried instanceof \WP_Post ) {
			return array();
		}

		$content = (string) $queried->post_content;

		if ( '' === $content ) {
			return array();
		}

		$found = array();

		foreach ( $signatures as $needle => $platform ) {
			if ( false !== stripos( $content, $needle ) ) {
				$found[ $platform ] = true;
			}
		}

		return array_keys( $found );
	}

	/**
	 * Process the output buffer — find and wrap video embeds.
	 *
	 * @param string $html Full page HTML.
	 * @return string Processed HTML.
	 */
	public static function process_buffer( string $html ): string {
		if ( empty( $html ) ) {
			return $html;
		}

		if ( ! preg_match( '/<(iframe|video|div[^>]*wistia)/i', $html ) ) {
			return $html;
		}

		// Video content detected in output buffer — enqueue assets.
		Assets::enqueue();

		// YouTube (incl. nocookie), Vimeo, Bunny Stream, Wistia, self-hosted <video>.
		foreach ( self::EMBED_PATTERNS as $platform => $pattern ) {
			$html = self::wrap_platform( $html, $pattern, $platform );
		}

		return $html;
	}


	/**
	 * Find matches, extract platform video ID, and replace with player target div.
	 *
	 * @param string $html     HTML content.
	 * @param string $pattern  Regex pattern (must capture src URL in group 1 for iframes).
	 * @param string $platform Platform identifier.
	 * @return string Processed HTML.
	 */
	private static function wrap_platform( string $html, string $pattern, string $platform ): string {
		return preg_replace_callback(
			$pattern,
			function ( $matches ) use ( $platform, $html ) {
				$embed = $matches[0];

				// Double-wrap prevention.
				if ( str_contains( $embed, 'ms-protected-player' ) || str_contains( $embed, 'ms-player-target' ) ) {
					return $embed;
				}

				// Explicit opt-out: an embed carrying `data-ms-skip` (or the
				// `ms-skip` class) is left untouched. Lets other contexts render
				// a native <video>/<iframe> — e.g. an ad-creative preview in an
				// advertiser dashboard — without MediaShield protection wrapping.
				if ( preg_match( '/\bdata-ms-skip\b/i', $embed ) || preg_match( '/class=["\'][^"\']*\bms-skip\b/i', $embed ) ) {
					return $embed;
				}

				// Check surrounding context for existing wrapper.
				$pos = strpos( $html, $embed );
				if ( false !== $pos ) {
					$before = substr( $html, max( 0, $pos - 200 ), min( 200, $pos ) );
					if ( str_contains( $before, 'ms-protected-player' ) && ! str_contains( $before, '</div>' ) ) {
						return $embed;
					}
				}

				list( $video_post_id, $src_url, $platform_video_id ) = self::resolve_embed( $matches, $platform );

				// Not a MediaShield-managed video. Leave the markup exactly as the
				// theme or another plugin emitted it: wrapping a video we do not own
				// would burn a viewer watermark onto someone else's embed, and for a
				// self-hosted tag it would swap the element for a container whose
				// source URL we never captured — destroying playback outright.
				if ( 0 === $video_post_id ) {
					return $embed;
				}

				// Resolved only now that the video is known to be ours, and via the
				// same helper Renderer uses. This used to read the global default
				// directly and never consult the per-video override, so a video set
				// to Strict was silently served at the site default whenever the
				// auto-wrap was the path that found it.
				$protection = Protection::resolve_level( $video_post_id );

				$player_type = apply_filters( 'mediashield_player_type', 'standard', $video_post_id );

				// Same helper Renderer uses, so the auto-wrap path and the
				// shortcode path cannot disagree about this.
				if ( Platforms::needs_adaptive_player( (string) $platform ) ) {
					do_action( 'mediashield_needs_shaka' );
				}

				// Enforce "Hide Video Source URL" server-side here too. This is
				// the auto-wrap path for embeds already in post content, and it
				// printed the same raw URL into data-source-url that the
				// shortcode path did (BC#10143668134). One helper, so the two
				// render paths cannot drift apart on what they expose.
				$safe_urls  = Protection::filter_player_urls( $video_post_id, (string) $platform, (string) $src_url, '' );
				$src_url    = $safe_urls['source_url'];
				$stream_url = $safe_urls['stream_url'];

				$fullscreen_label = esc_attr__( 'Fullscreen', 'mediashield' );

				// Per-video player feature overrides (same logic as Renderer.php).
				$video_overrides = array();
				$overrides_attr  = '';
				if ( $video_post_id > 0 ) {
					// One map, shared with Renderer and the edit screen.
					$video_overrides = FeatureOverrides::for_video( (int) $video_post_id );

					$es_text = get_post_meta( $video_post_id, '_ms_player_endscreen_text', true );
					$es_url  = get_post_meta( $video_post_id, '_ms_player_endscreen_url', true );
					if ( ! empty( $es_text ) ) {
						$video_overrides['endscreenText'] = $es_text;
					}
					if ( ! empty( $es_url ) ) {
						$video_overrides['endscreenUrl'] = $es_url;
					}
					if ( ! empty( $video_overrides ) ) {
						$overrides_attr = ' data-player-overrides="' . esc_attr( wp_json_encode( $video_overrides ) ) . '"';
					}

					// Same poster attribute Renderer::render() prints.
					$poster = \MediaShield\CPT\Thumbnail::poster_url( (int) $video_post_id, 'large' );
					if ( $poster ) {
						$overrides_attr .= ' data-poster="' . esc_url( $poster ) . '"';
					}
				}

				// Auto-wrapped players must advertise the access type exactly as
				// Renderer::render() does, or a gated video looks ungated on this
				// path: the client never learns it should show that gate, so
				// the visitor just meets a player that refuses to stream. Same
				// filter, same attribute, so both render paths agree.
				$access_type       = (string) apply_filters( 'mediashield_player_access_type', '', $video_post_id );
				$access_type_attr  = '' !== $access_type
					? ' data-access-type="' . esc_attr( $access_type ) . '"'
					: '';
				$access_type_attr .= Renderer::guest_allowed_attr( $video_post_id );
				if ( '' !== \MediaShield\Access\AccessControl::context_string() ) {
					$access_type_attr .= ' data-ms-context="' . esc_attr( \MediaShield\Access\AccessControl::context_string() ) . '"';
				}
				if ( Renderer::withhold_addresses( $video_post_id, $platform_video_id, $src_url, $stream_url, (string) $platform ) ) {
					$access_type_attr .= ' data-access-denied="1"';
				}

				// Per-video playback options, same tri-state contract Renderer
				// uses ('1'/'0' explicit, '' = pristine -> adapter default). The
				// auto-wrap path emitted none of these, so autoplay/loop/muted/
				// controls set on the video were saved but silently ignored on
				// any page that auto-wrapped instead of using the shortcode.
				$playback_attr = '';
				foreach ( array(
					'_ms_autoplay'      => 'autoplay',
					'_ms_loop'          => 'loop',
					'_ms_muted'         => 'muted',
					'_ms_show_controls' => 'controls',
				) as $meta_key => $data_attr ) {
					$raw = (string) get_post_meta( $video_post_id, $meta_key, true );
					if ( '1' === $raw || '0' === $raw ) {
						$playback_attr .= ' data-' . $data_attr . '="' . esc_attr( $raw ) . '"';
					}
				}

				return sprintf(
					'<div class="ms-protected-player" data-video-id="%d" data-platform="%s" data-protection-level="%s" data-player-type="%s"%s>'
					. '<div class="ms-player-target" data-platform-video-id="%s" data-source-url="%s" data-stream-url="%s"%s%s></div>'
					. '<canvas class="ms-watermark-canvas" aria-hidden="true"></canvas>'
					. '<div class="ms-protection-overlay"></div>'
					. '<button class="ms-fullscreen-btn" aria-label="%s">' . \MediaShield\Support\Icons::svg( 'maximize', array( 'size' => 20 ) ) . '</button>'
					. '</div>',
					$video_post_id,
					esc_attr( $platform ),
					esc_attr( $protection ),
					esc_attr( $player_type ),
					$access_type_attr,
					esc_attr( $platform_video_id ),
					esc_url( $src_url ),
					esc_url( $stream_url ),
					$overrides_attr,
					$playback_attr,
					$fullscreen_label
				);
			},
			$html
		);
	}

	/**
	 * Which library video an embed is: [ video post ID (0 when not ours), source URL, platform video ID ].
	 *
	 * @param array  $matches  The pattern's match (group 1 is an iframe's src).
	 * @param string $platform Platform identifier.
	 * @return array{0:int,1:string,2:string}
	 */
	private static function resolve_embed( array $matches, string $platform ): array {
		// Self-hosted <video> tags carry no platform ID, so identify them by
		// their source URL — which is what the CPT stores for them.
		$src_url           = ( 'self' === $platform ) ? self::extract_source_url( $matches[0] ) : (string) ( $matches[1] ?? '' );
		$platform_video_id = self::extract_video_id( $src_url, $platform );
		return array( self::find_video_post_id( $platform, $platform_video_id, $src_url ), $src_url, $platform_video_id );
	}

	/**
	 * Withhold a gated video's embed from post content rendered off its own page.
	 *
	 * The page buffer wraps embeds on the single post, where the player shows
	 * the gate. Everywhere else the same content leaves as plain HTML: archives,
	 * search, feeds, excerpts and the REST API's content.rendered. There a
	 * viewer who may not watch gets a short line and a link to the post instead
	 * of the embed address, decided by the same AccessControl::can_watch() the
	 * player uses (Basecamp 10571128793). Videos the viewer may watch, and
	 * embeds that are not library videos, are left exactly as they are.
	 *
	 * @param mixed $content Rendered content.
	 * @return mixed
	 */
	public static function withhold_in_content( $content ) {
		if ( ! get_option( 'ms_enabled', true ) || ! is_string( $content ) || '' === $content || ! preg_match( '/<(iframe|video|div[^>]*wistia)/i', $content ) ) {
			return $content;
		}
		// On the post's own page the output buffer wraps the embed in the gated
		// player, so leave it to that. Asked of the page, not the loop, so page
		// builders are covered. With the buffer off (blocks-only sites) nothing
		// else gates it, so withhold it here too, without a link to this page.
		$own_page = is_singular() && (int) get_the_ID() === (int) get_queried_object_id();
		/** This filter is documented in includes/Player/PlayerWrapper.php (start_buffer). */
		if ( $own_page && apply_filters( 'mediashield_enable_output_buffer', true ) ) {
			return $content;
		}
		$link = $own_page ? '' : (string) get_permalink();
		foreach ( self::EMBED_PATTERNS as $platform => $pattern ) {
			$content = (string) preg_replace_callback(
				$pattern,
				static function ( $matches ) use ( $platform, $link ) {
					$video_id = self::resolve_embed( $matches, $platform )[0];
					if ( 0 === $video_id || self::viewer_may_watch( $video_id ) ) {
						return $matches[0];
					}
					return '<p class="ms-gated-embed">' . esc_html__( 'This video is for members.', 'mediashield' )
						. ( '' !== $link ? ' <a href="' . esc_url( $link ) . '">' . esc_html__( 'Watch it on the site', 'mediashield' ) . '</a>' : '' )
						. '</p>';
				},
				$content
			);
		}
		return $content;
	}

	/**
	 * May the current viewer watch this video? One answer per video per request.
	 *
	 * @param int $video_id Video CPT post ID.
	 * @return bool
	 */
	private static function viewer_may_watch( int $video_id ): bool {
		static $answers = array();
		$key            = get_current_user_id() . '|' . $video_id;
		if ( ! isset( $answers[ $key ] ) ) {
			$answers[ $key ] = (bool) \MediaShield\Access\AccessControl::can_watch( $video_id, get_current_user_id() )['allowed'];
		}
		return $answers[ $key ];
	}

	/**
	 * Extract platform video ID from an embed URL.
	 *
	 * @param string $url      Embed URL.
	 * @param string $platform Platform identifier.
	 * @return string Video ID or empty string.
	 */
	private static function extract_video_id( string $url, string $platform ): string {
		switch ( $platform ) {
			case 'youtube':
				if ( preg_match( '/embed\/([a-zA-Z0-9_-]+)/', $url, $m ) ) {
					return $m[1];
				}
				return '';

			case 'vimeo':
				if ( preg_match( '/video\/(\d+)/', $url, $m ) ) {
					return $m[1];
				}
				return '';

			case 'bunny':
				// The GUID alone. A Bunny embed URL is
				// iframe.mediadelivery.net/embed/{library}/{guid}, and this used
				// to return "{library}/{guid}" - but every write path stores the
				// bare GUID in `_ms_platform_video_id`, and find_video_post_id()
				// matches that meta exactly. The two could never agree, so no
				// Bunny video was ever recognised on the auto-wrap path: raw
				// Bunny embeds went out unwrapped, with no watermark, no
				// protection overlay and no session tracking. The library id is
				// not lost - it is stored separately as `_ms_library_id`.
				return Platforms::bunny_from_url( $url )['guid'] ?? '';

			case 'wistia':
				// For Wistia, the video ID is in the class name (captured by regex group 1).
				return $url; // Already the hashed_id from regex capture.

			case 'self':
				return ''; // Self-hosted is matched on its source URL, not an ID.

			default:
				return '';
		}
	}

	/**
	 * Pull the source URL out of a matched self-hosted <video> element.
	 *
	 * Handles both `<video src="...">` and `<video><source src="..."></video>`.
	 *
	 * @since 1.2.0
	 *
	 * @param string $embed The full matched <video> element.
	 * @return string Source URL, or empty string when none is present.
	 */
	private static function extract_source_url( string $embed ): string {
		if ( preg_match( '/<video[^>]*\ssrc=["\']([^"\']+)["\']/i', $embed, $m ) ) {
			return self::without_core_counter( $m[1] );
		}

		if ( preg_match( '/<source[^>]*\ssrc=["\']([^"\']+)["\']/i', $embed, $m ) ) {
			return self::without_core_counter( $m[1] );
		}

		return '';
	}

	/**
	 * A source URL as the video's own address: without the `_` counter
	 * core's [video] shortcode adds (`file.mp4?_=1`). With it the address
	 * never matched the video's `_ms_source_url`, so a library file placed
	 * with [video] played unprotected, its address and a download link in
	 * the page for guests.
	 *
	 * @param string $url Source URL as found in the markup.
	 * @return string
	 */
	private static function without_core_counter( string $url ): string {
		return remove_query_arg( '_', html_entity_decode( $url, ENT_QUOTES ) );
	}

	/**
	 * Resolve an embed to the mediashield_video CPT that manages it.
	 *
	 * Platform embeds are matched on their platform video ID; self-hosted videos
	 * have no such ID and are matched on their source URL instead. A page can
	 * carry many embeds, so results are memoised per request to keep this off the
	 * N+1 path.
	 *
	 * @since 1.2.0
	 *
	 * @param string $platform          Platform identifier.
	 * @param string $platform_video_id Platform video ID, empty for self-hosted.
	 * @param string $src_url           Source URL.
	 * @return int Video CPT post ID, or 0 when MediaShield does not manage it.
	 */
	private static function find_video_post_id( string $platform, string $platform_video_id, string $src_url ): int {
		static $cache = array();

		if ( 'self' === $platform ) {
			$meta_key   = '_ms_source_url';
			$meta_value = $src_url;
		} else {
			$meta_key   = '_ms_platform_video_id';
			$meta_value = $platform_video_id;
		}

		if ( '' === $meta_value ) {
			return 0;
		}

		$cache_key = $meta_key . '|' . $meta_value;
		if ( isset( $cache[ $cache_key ] ) ) {
			return $cache[ $cache_key ];
		}

		$found_posts = get_posts(
			array(
				'post_type'        => 'mediashield_video',
				'post_status'      => 'publish',
				'posts_per_page'   => 1,
				'fields'           => 'ids',
				'no_found_rows'    => true,
				'suppress_filters' => false,
				'meta_query'       => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'   => $meta_key,
						'value' => $meta_value,
					),
				),
			)
		);

		$cache[ $cache_key ] = ! empty( $found_posts ) ? (int) $found_posts[0] : 0;

		return $cache[ $cache_key ];
	}
}
