<?php
/**
 * The standalone player page a signed embed link resolves to.
 *
 * WHY THIS EXISTS
 *
 * MediaShield could be embedded three ways — shortcode, block, PHP call — and
 * every one of them requires you to be rendering a WordPress page in PHP. A
 * native app cannot do any of them, so a MediaShield video reached the mobile
 * app as a bare post ID with nothing able to resolve it, and the lesson showed
 * an empty media area (Basecamp 10199485635).
 *
 * H5P solved the same problem years ago by serving its own self-contained embed
 * page, and the app frames it without ever learning H5P's internals. This is
 * that, for MediaShield: our player, our protection, our page. The consumer
 * gets a URL and nothing else.
 *
 * Rendered on `template_redirect` as a real front-end request rather than
 * through admin-ajax, because the player's own scripts and styles enqueue on
 * `wp_enqueue_scripts`. Serving it from admin-ajax would hand back markup with
 * no runtime attached — a player that renders and cannot play.
 *
 * @package MediaShield
 * @since   1.3.0
 */

namespace MediaShield\Embed;

use MediaShield\Access\AccessControl;
use MediaShield\Player\Renderer;

defined( 'ABSPATH' ) || exit;

/**
 * Serves the embed page.
 */
class EmbedPage {

	/**
	 * Hook up.
	 */
	public static function register(): void {
		// Priority 1: ahead of anything that might redirect or 404 first. This
		// request is not a normal page view and should never reach the theme.
		add_action( 'template_redirect', array( __CLASS__, 'maybe_render' ), 1 );

		// The player's own calls from that page carry the token instead of a cookie.
		add_filter( 'rest_request_before_callbacks', array( __CLASS__, 'rest_as_viewer' ), 10, 3 );
		add_filter( 'rest_request_after_callbacks', array( __CLASS__, 'rest_restore_user' ) );
	}

	/**
	 * The one route a page's token speaks for. Heartbeat and end carry their
	 * own signed session token; /stream/{id} reads its stream token itself.
	 * /stream/{id}/url is left out on purpose: it mints a six-hour stream
	 * token, which would outlive the fifteen-minute link that asked for it.
	 */
	private const TOKEN_ROUTES = '#^/mediashield/v1/session/start$#';

	/**
	 * May a token decide who is asking? Only when nobody is logged in: a
	 * token never replaces a signed-in account. Shared by the page and REST.
	 */
	private static function token_may_speak(): bool {
		return 0 === get_current_user_id();
	}

	/**
	 * True while a REST callback runs as a token's viewer.
	 *
	 * @var bool
	 */
	private static bool $acting = false;

	/**
	 * Play as the member the link was minted for, for the rest of this page
	 * request (it ends in exit; no cookie or session is created). The player
	 * config then says who is watching from the claim, and its REST calls
	 * carry the same token.
	 *
	 * A different account logged in on this browser is never replaced: the
	 * caller refuses the page instead (false). The same account needs nothing.
	 *
	 * @param array{video_id:int,user_id:int,expires:int,issued:int} $claim Verified claim.
	 * @param string                                                  $token The token it came from.
	 * @return bool False when another account is logged in.
	 */
	public static function become_viewer( array $claim, string $token ): bool {
		if ( ! self::token_may_speak() ) {
			return get_current_user_id() === $claim['user_id'];
		}
		if ( $claim['user_id'] <= 0 ) {
			return true;
		}
		// Minted for whoever REST will see (no cookie: nobody), or core's
		// cookie check refuses every call with "Cookie check failed".
		$nonce = wp_create_nonce( 'wp_rest' );
		wp_set_current_user( $claim['user_id'] );
		add_filter(
			'mediashield_frontend_config',
			static function ( array $config ) use ( $token, $nonce ): array {
				$config['embedToken'] = $token;
				$config['nonce']      = $nonce;
				return $config;
			}
		);
		return true;
	}

	/**
	 * Run one of TOKEN_ROUTES as the token's viewer.
	 *
	 * Only for a request with no logged-in user, only for the video the token
	 * names, only until it expires. can_watch() still runs in the route's own
	 * permission check; this only says who is asking.
	 *
	 * @param mixed            $response Response so far (WP_Error when params failed).
	 * @param array            $handler  Matched handler.
	 * @param \WP_REST_Request $request  Request.
	 * @return mixed
	 */
	public static function rest_as_viewer( $response, $handler, $request ) {
		unset( $handler );
		$token = (string) $request->get_param( 'ms_token' );
		if ( is_wp_error( $response ) || '' === $token || ! self::token_may_speak() || ! preg_match( self::TOKEN_ROUTES, (string) $request->get_route() ) ) {
			return $response;
		}

		$claim = EmbedLink::viewer( $token, EmbedLink::PURPOSE_EMBED, (int) $request->get_param( 'video_id' ) );
		if ( is_wp_error( $claim ) ) {
			return $claim;
		}

		if ( $claim['user_id'] > 0 ) {
			wp_set_current_user( $claim['user_id'] );
			self::$acting = true;
		}
		return $response;
	}

	/**
	 * Back to nobody once the route's callbacks are done.
	 *
	 * @param mixed $response Response.
	 * @return mixed
	 */
	public static function rest_restore_user( $response ) {
		if ( self::$acting ) {
			self::$acting = false;
			wp_set_current_user( 0 );
		}
		return $response;
	}

	/**
	 * Render the page when the request carries a token.
	 */
	public static function maybe_render(): void {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- the signed token IS the credential; verified below.
		$token = isset( $_GET[ EmbedLink::QUERY_VAR ] ) ? sanitize_text_field( wp_unslash( $_GET[ EmbedLink::QUERY_VAR ] ) ) : '';
		if ( '' === $token ) {
			return;
		}

		$claim = EmbedLink::viewer( $token, EmbedLink::PURPOSE_EMBED );
		if ( is_wp_error( $claim ) ) {
			if ( 'mediashield_session_ended' === $claim->get_error_code() ) {
				self::refuse( $claim->get_error_message(), __( 'Open the lesson again to get a fresh one.', 'mediashield' ), 403 );
			}
			self::refuse(
				__( 'This video link has expired.', 'mediashield' ),
				__( 'Open the lesson again to get a fresh one.', 'mediashield' ),
				410
			);
		}

		// The token says who it was minted for; this says whether they may
		// still watch. A revoked viewer holding a link that has not yet expired
		// is refused here, which is the whole reason the check is repeated
		// rather than trusted from minting time.
		$access = AccessControl::can_watch( $claim['video_id'], $claim['user_id'] );
		if ( empty( $access['allowed'] ) ) {
			self::refuse(
				__( 'This video is not available to you.', 'mediashield' ),
				(string) ( $access['reason'] ?? '' ),
				403
			);
		}

		if ( ! self::become_viewer( $claim, $token ) ) {
			self::refuse(
				__( 'This video link is for another account.', 'mediashield' ),
				__( 'Log out, or open the lesson from your own account.', 'mediashield' ),
				403
			);
		}

		// No admin bar. This frame is the video and nothing else: an operator
		// watching their own course would otherwise get 32px of WordPress
		// chrome inside the app, with links that lead out of it.
		add_filter( 'show_admin_bar', '__return_false' );

		$player = Renderer::render( $claim['video_id'] );
		if ( '' === $player ) {
			self::refuse(
				__( 'This video is no longer available.', 'mediashield' ),
				__( 'It may have been removed since the lesson was published.', 'mediashield' ),
				404
			);
		}

		self::send( $claim['video_id'], $player );
	}

	/**
	 * Output the page and stop.
	 *
	 * @param int    $video_id Video being shown.
	 * @param string $player   Player markup from the renderer.
	 */
	private static function send( int $video_id, string $player ): void {
		// Never cached by a proxy: the URL is per-viewer and short-lived, and a
		// shared cache would serve one person's link to the next.
		nocache_headers();
		status_header( 200 );

		// Same-origin framing only. The app loads this in its own web view,
		// which is same-origin to the site it was given; a third-party site
		// embedding it would be a way around the protection this plugin exists
		// to provide.
		header( 'X-Frame-Options: SAMEORIGIN' );
		header( "Content-Security-Policy: frame-ancestors 'self'" );

		?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>">
			<meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
			<meta name="robots" content="noindex, nofollow">
			<title><?php echo esc_html( get_the_title( $video_id ) ); ?></title>
			<?php
			// wp_head() so the player's registered scripts and styles load the
			// same way they do on any page. Renderer::render() has already run
			// Assets::enqueue(), so the runtime is queued by this point.
			wp_head();

			// Printed after wp_head() so the frame rules still win over any theme
			// stylesheet, as the inline block they replace did.
			self::register_styles();
			wp_print_styles( 'mediashield-embed-player' );
			?>
		</head>
		<body <?php body_class( 'ms-embed' ); ?>>
			<div class="ms-embed-stage">
				<?php
				// Trusted, pre-escaped player markup from the renderer — the
				// same output the shortcode returns on any page.
				echo $player; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
				?>
			</div>
			<?php wp_footer(); ?>
		</body>
		</html>
		<?php
		exit;
	}

	/**
	 * Say plainly why there is no video, in the frame, and stop.
	 *
	 * A blank frame is what this whole card was about. A refusal that reads as
	 * a sentence is recoverable; a black rectangle is not.
	 *
	 * @param string $title  Headline.
	 * @param string $detail Optional second line.
	 * @param int    $status HTTP status.
	 */
	private static function refuse( string $title, string $detail, int $status ): never {
		nocache_headers();
		status_header( $status );
		header( 'X-Frame-Options: SAMEORIGIN' );

		?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>">
			<meta name="viewport" content="width=device-width, initial-scale=1">
			<meta name="robots" content="noindex, nofollow">
			<title><?php echo esc_html( $title ); ?></title>
			<?php
			// No wp_head() here: a refusal needs no theme or player assets, only the frame.
			self::register_styles();
			wp_print_styles( 'mediashield-embed' );
			?>
		</head>
		<body>
			<div class="ms-embed-stage">
				<div class="ms-embed-message">
					<p><?php echo esc_html( $title ); ?></p>
					<?php if ( '' !== $detail ) : ?>
						<p class="ms-embed-message__detail"><?php echo esc_html( $detail ); ?></p>
					<?php endif; ?>
				</div>
			</div>
		</body>
		</html>
		<?php
		exit;
	}

	/**
	 * Register the embed page stylesheets.
	 *
	 * The page is a full HTML document of its own, so the sheets are printed
	 * directly with wp_print_styles() rather than queued for a theme's head.
	 */
	private static function register_styles(): void {
		wp_register_style( 'mediashield-embed', MEDIASHIELD_URL . 'assets/css/embed.css', array(), MEDIASHIELD_VERSION );
		wp_register_style( 'mediashield-embed-player', MEDIASHIELD_URL . 'assets/css/embed-player.css', array( 'mediashield-embed' ), MEDIASHIELD_VERSION );
	}
}
