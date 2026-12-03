<?php
/**
 * Viewers > Stop playback really stops the video (1.4.5, Basecamp 10572492013).
 *
 * Before: the session row ended, but the player's next heartbeat got a plain 401
 * and the stream link kept serving, so a playing video played on.
 *
 *   1. After Stop, the viewing's next heartbeat answers 410 mediashield_session_ended.
 *   2. A stream link minted before Stop is refused; one minted after is not.
 *   3. A viewing started after Stop is not ended by it.
 *
 * Run: wp eval-file wp-content/plugins/mediashield/tests/videos/test-stop-playback.php
 *
 * @package MediaShield
 */

use MediaShield\Access\SessionManager;
use MediaShield\Embed\EmbedLink;

$fails = 0;
$check = function ( $label, $ok, $got = '' ) use ( &$fails ) {
	$fails += $ok ? 0 : 1;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $label . ( '' !== $got ? "  [got: $got]" : '' ) . "\n";
};
$video  = 0;
$member = 0;
try {
	$video  = (int) wp_insert_post( array( 'post_type' => 'mediashield_video', 'post_title' => 'qa stop playback', 'post_status' => 'publish' ) );
	$member = (int) wp_insert_user( array( 'user_login' => 'qa-stop-' . wp_generate_password( 5, false ), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
	if ( $video <= 0 || $member <= 0 ) {
		throw new \RuntimeException( 'fixture create failed' );
	}
	$beat = function ( string $token ) {
		$r = new WP_REST_Request( 'POST', '/mediashield/v1/session/heartbeat' );
		$r->set_header( 'content-type', 'application/json' );
		$r->set_body( wp_json_encode( array( 'token' => $token, 'position' => 5, 'duration' => 60, 'playing' => true, 'focused' => true ) ) );
		return rest_do_request( $r );
	};
	$stream_ok = function ( string $token ) use ( $video ) {
		$r = new WP_REST_Request( 'GET', '/mediashield/v1/stream/' . $video );
		$r->set_param( 'video_id', $video );
		$r->set_param( 'ms_token', $token );
		$gate = ( new \MediaShield\REST\StreamController() )->stream_permissions_check( $r );
		return ! ( is_wp_error( $gate ) && 'mediashield_session_ended' === $gate->get_error_code() );
	};

	wp_set_current_user( $member );
	$start = SessionManager::start( $video, $member );
	$token = is_array( $start ) ? (string) ( $start['session_token'] ?? '' ) : '';
	$check( 'a viewing starts', '' !== $token );
	$first = $beat( $token )->get_status();
	$check( 'its heartbeat is recorded before Stop', 200 === $first, (string) $first );
	$old_link = EmbedLink::token( $video, $member, EmbedLink::STREAM_TTL );

	sleep( 1 );
	wp_set_current_user( 1 );
	SessionManager::revoke_user( $member );
	wp_set_current_user( $member );

	$res = $beat( $token );
	$check( 'after Stop the heartbeat answers 410', 410 === $res->get_status(), (string) $res->get_status() );
	$check( 'with the session-ended code', 'mediashield_session_ended' === ( $res->as_error() ? $res->as_error()->get_error_code() : '' ) );
	$check( 'a stream link from before Stop is refused', ! $stream_ok( $old_link ) );

	sleep( 1 );
	$check( 'a stream link minted after Stop works', $stream_ok( EmbedLink::token( $video, $member, EmbedLink::STREAM_TTL ) ) );
	$again = SessionManager::start( $video, $member );
	$t2    = is_array( $again ) ? (string) ( $again['session_token'] ?? '' ) : '';
	$check( 'a viewing started after Stop is recorded', '' !== $t2 && 200 === $beat( $t2 )->get_status() );
} catch ( \Throwable $e ) {
	$check( 'no exception', false, $e->getMessage() . ' @' . basename( $e->getFile() ) . ':' . $e->getLine() );
} finally {
	wp_set_current_user( 1 );
	if ( $video > 0 ) {
		wp_delete_post( $video, true );
	}
	if ( $member > 0 ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $member );
	}
	echo $fails ? "RESULT: {$fails} FAILED\n" : "RESULT: ALL PASS\n";
}
