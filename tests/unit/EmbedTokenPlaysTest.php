<?php
/**
 * A signed embed link plays for the member it names, with no login cookie.
 *
 * @package MediaShield\Tests
 */

namespace MediaShield\Tests\Unit;

use MediaShield\Core\Settings;
use MediaShield\Embed\EmbedLink;
use MediaShield\Embed\EmbedPage;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Basecamp 10625802569 (1.4.7): the embed page showed "Please log in" to the
 * member the link was signed for, because the player config and its REST
 * calls read the cookie session. Fails before the fix: isLoggedIn false and
 * session/start 401 for a valid token.
 */
class EmbedTokenPlaysTest extends WP_UnitTestCase {

	const STREAM = 'https://cdn.example.test/v/playlist.m3u8';

	/**
	 * Published video.
	 *
	 * @var int
	 */
	private int $video = 0;

	/**
	 * Member the link is for.
	 *
	 * @var int
	 */
	private int $member = 0;

	/**
	 * Fixtures: a login-gated video and a member who may watch it.
	 */
	public function set_up(): void {
		parent::set_up();
		do_action( 'rest_api_init' );
		update_option( 'ms_require_login', true );
		$this->video = self::factory()->post->create( array( 'post_type' => 'mediashield_video', 'post_status' => 'publish' ) );
		update_post_meta( $this->video, '_ms_platform', 'self' );
		update_post_meta( $this->video, '_ms_stream_url', self::STREAM );
		$this->member = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( 0 );
	}

	/**
	 * Run a player route with no cookie, carrying a token.
	 *
	 * @param string $method Method.
	 * @param string $route  Route.
	 * @param int    $video  video_id param.
	 * @param string $token  ms_token.
	 * @return \WP_REST_Response
	 */
	private function call( string $method, string $route, int $video, string $token ) {
		$req = new WP_REST_Request( $method, $route );
		$req->set_param( 'video_id', $video );
		$req->set_param( 'ms_token', $token );
		return rest_do_request( $req );
	}

	/**
	 * The embed token a minted link carries, as the app receives it.
	 *
	 * @param int $video Video.
	 * @param int $user  User.
	 * @return string
	 */
	private static function embed_token( int $video, int $user ): string {
		parse_str( (string) wp_parse_url( EmbedLink::url( $video, $user ), PHP_URL_QUERY ), $query );
		return (string) $query[ EmbedLink::QUERY_VAR ];
	}

	/**
	 * An embed token with chosen times, signed the way EmbedLink signs.
	 *
	 * @param int $video   Video.
	 * @param int $user    User.
	 * @param int $issued  Unix time.
	 * @param int $expires Unix time.
	 * @return string
	 */
	private static function embed_token_at( int $video, int $user, int $issued, int $expires ): string {
		$sign = new \ReflectionMethod( EmbedLink::class, 'sign_embed' );
		return (string) $sign->invoke( null, $video, $user, $issued, $expires );
	}

	/**
	 * The page's player config names the token's member and carries the token.
	 */
	public function test_valid_token_builds_the_members_config(): void {
		$token = self::embed_token( $this->video, $this->member );
		EmbedPage::become_viewer( EmbedLink::verify( $token, EmbedLink::PURPOSE_EMBED ), $token );

		$config = Settings::frontend_config();
		$this->assertTrue( $config['isLoggedIn'] );
		$this->assertSame( $this->member, $config['userId'] );
		$this->assertSame( $token, $config['embedToken'] );

		// The cookieless REST call arrives as nobody; its nonce must verify there.
		wp_set_current_user( 0 );
		$this->assertNotFalse( wp_verify_nonce( $config['nonce'], 'wp_rest' ) );
	}

	/**
	 * A guest link changes nothing on the page.
	 */
	public function test_guest_token_builds_a_guest_config(): void {
		$token = self::embed_token( $this->video, 0 );
		EmbedPage::become_viewer( EmbedLink::verify( $token, EmbedLink::PURPOSE_EMBED ), $token );

		$config = Settings::frontend_config();
		$this->assertFalse( $config['isLoggedIn'] );
		$this->assertArrayNotHasKey( 'embedToken', $config );
	}

	/**
	 * With the token and no cookie, session/start answers as the member, and
	 * nobody is logged in once the request is done.
	 */
	public function test_valid_token_plays_over_rest(): void {
		$token = self::embed_token( $this->video, $this->member );

		$start = $this->call( 'POST', '/mediashield/v1/session/start', $this->video, $token );
		$this->assertSame( 200, $start->get_status(), wp_json_encode( $start->get_data() ) );
		$this->assertSame( 0, get_current_user_id() );

	}

	/**
	 * Security review 1: the stream refresh mints a six-hour stream token, so
	 * the fifteen-minute embed token does not open it.
	 */
	public function test_embed_token_does_not_mint_a_stream_url(): void {
		$res = $this->call( 'GET', "/mediashield/v1/stream/{$this->video}/url", $this->video, self::embed_token( $this->video, $this->member ) );
		$this->assertSame( 403, $res->get_status() );
		$this->assertSame( 0, get_current_user_id() );
	}

	/**
	 * Security review 1: embed and stream tokens are not interchangeable.
	 */
	public function test_tokens_are_bound_to_their_purpose(): void {
		$stream = EmbedLink::token( $this->video, $this->member, EmbedLink::STREAM_TTL );
		$embed  = self::embed_token( $this->video, $this->member );

		// A stream token (in the page HTML for six hours) does not start a session or open the page.
		$this->assertSame( 401, $this->call( 'POST', '/mediashield/v1/session/start', $this->video, $stream )->get_status() );
		$this->assertNull( EmbedLink::verify( $stream, EmbedLink::PURPOSE_EMBED ) );

		// An embed token does not serve media ranges as the member.
		$req = new WP_REST_Request( 'GET', "/mediashield/v1/stream/{$this->video}" );
		$req->set_param( 'video_id', $this->video );
		$req->set_param( 'ms_token', $embed );
		$this->assertSame( 403, ( new \MediaShield\REST\StreamController() )->stream_permissions_check( $req )->get_error_data()['status'] ?? 0 );
		$this->assertNull( EmbedLink::verify( $embed ) );

		// Same claim re-shaped as a 4-part token with the embed signature fails too.
		$p = explode( '.', $embed );
		$this->assertNull( EmbedLink::verify( "{$p[0]}.{$p[1]}.{$p[3]}.{$p[4]}" ) );
	}

	/**
	 * Security review 2: a link minted before Viewers > Stop playback is refused,
	 * as StreamController refuses its stream token; one minted after plays.
	 */
	public function test_link_minted_before_stop_playback_is_refused(): void {
		$before = self::embed_token_at( $this->video, $this->member, time() - 60, time() + 600 );
		update_user_meta( $this->member, \MediaShield\Access\SessionManager::STOPPED_META, time() - 30 );

		$this->assertSame( 403, $this->call( 'POST', '/mediashield/v1/session/start', $this->video, $before )->get_status() );
		$this->assertSame( 'mediashield_session_ended', EmbedLink::viewer( $before, EmbedLink::PURPOSE_EMBED )->get_error_code() );
		$this->assertSame( 0, get_current_user_id() );

		$after = self::embed_token( $this->video, $this->member );
		$this->assertSame( 200, $this->call( 'POST', '/mediashield/v1/session/start', $this->video, $after )->get_status() );
	}

	/**
	 * Security review 3: on the page, a token never replaces another account
	 * logged in on the browser; the same account plays as itself.
	 */
	public function test_page_never_replaces_a_logged_in_account(): void {
		$token = self::embed_token( $this->video, $this->member );
		$claim = EmbedLink::verify( $token, EmbedLink::PURPOSE_EMBED );

		$other = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $other );
		$this->assertFalse( EmbedPage::become_viewer( $claim, $token ) );
		$this->assertSame( $other, get_current_user_id() );
		$this->assertArrayNotHasKey( 'embedToken', Settings::frontend_config() );

		wp_set_current_user( $this->member );
		$this->assertTrue( EmbedPage::become_viewer( $claim, $token ) );
		$this->assertSame( $this->member, get_current_user_id() );
	}

	/**
	 * Access is still checked: a member a rule refuses is refused with a valid token.
	 */
	public function test_valid_token_still_asks_can_watch(): void {
		$deny = static fn() => array(
			'allowed' => false,
			'reason'  => 'Not enrolled.',
		);
		add_filter( 'mediashield_can_watch', $deny );
		$status = $this->call( 'POST', '/mediashield/v1/session/start', $this->video, self::embed_token( $this->video, $this->member ) )->get_status();
		remove_filter( 'mediashield_can_watch', $deny );

		$this->assertSame( 403, $status );
	}

	/**
	 * Expired, tampered and wrong-video tokens are refused.
	 */
	public function test_bad_tokens_are_refused(): void {
		$other = self::factory()->post->create( array( 'post_type' => 'mediashield_video', 'post_status' => 'publish' ) );
		$good  = self::embed_token( $this->video, $this->member );
		$parts = explode( '.', $good );

		$bad = array(
			'expired'     => self::embed_token_at( $this->video, $this->member, time() - 1000, time() - 1 ),
			'tampered'    => $parts[0] . '.' . ( $this->member + 1 ) . '.' . $parts[2] . '.' . $parts[3] . '.' . $parts[4],
			'wrong video' => self::embed_token( $other, $this->member ),
		);
		foreach ( $bad as $label => $token ) {
			$this->assertSame( 401, $this->call( 'POST', '/mediashield/v1/session/start', $this->video, $token )->get_status(), $label );
			$this->assertSame( 0, get_current_user_id(), $label );
		}
		$this->assertNull( EmbedLink::verify( $bad['expired'], EmbedLink::PURPOSE_EMBED ) );
	}

	/**
	 * No other route is widened: an admin's token does not open revoke-user.
	 */
	public function test_other_routes_ignore_the_token(): void {
		$admin = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$req   = new WP_REST_Request( 'POST', '/mediashield/v1/session/revoke-user' );
		$req->set_param( 'user_id', $this->member );
		$req->set_param( 'video_id', $this->video );
		$req->set_param( 'ms_token', self::embed_token( $this->video, $admin ) );

		$this->assertContains( rest_do_request( $req )->get_status(), array( 401, 403 ) );
	}

	/**
	 * A cookie login is untouched: the logged-in viewer stays who they are.
	 */
	public function test_logged_in_viewer_is_not_replaced(): void {
		$other = self::factory()->user->create( array( 'role' => 'subscriber' ) );
		wp_set_current_user( $other );

		$seen = 0;
		$spy  = static function ( $access, $video_id, $user_id ) use ( &$seen ) {
			$seen = $user_id;
			return $access;
		};
		add_filter( 'mediashield_can_watch', $spy, 10, 3 );
		$status = $this->call( 'POST', '/mediashield/v1/session/start', $this->video, self::embed_token( $this->video, $this->member ) )->get_status();
		remove_filter( 'mediashield_can_watch', $spy, 10 );

		$this->assertSame( 200, $status );
		$this->assertSame( $other, $seen );
		$this->assertSame( $other, get_current_user_id() );
	}
}
