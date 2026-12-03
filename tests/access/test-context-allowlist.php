<?php
/**
 * A watch context is kept only when an integration vouches for it
 * (1.4.5, Basecamp 10571128863).
 *
 * Any logged-in member could start sessions with made-up ms_context values
 * ("qa_rft_ctx:2001"…) and grow their own _ms_watched_spans row without limit:
 * every new context added an entry, and every heartbeat rewrote the whole row.
 *
 *   1. Forty made-up contexts record the video's own entry only, no context entries.
 *   2. As a backstop, no member keeps more than WatchedSpans::MAX_CONTEXTS context
 *      entries for one video, the oldest dropped first.
 *
 * Run: wp eval-file wp-content/plugins/mediashield/tests/access/test-context-allowlist.php
 *
 * @package MediaShield
 */

use MediaShield\Access\AccessControl;
use MediaShield\Access\SessionManager;
use MediaShield\Access\WatchedSpans;

$fails = 0;
$check = function ( $label, $ok, $got = '' ) use ( &$fails ) {
	$fails += $ok ? 0 : 1;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $label . ( '' !== (string) $got ? "  [got: $got]" : '' ) . "\n";
};

$video = 0;
$user  = 0;
try {
	$video = (int) wp_insert_post(
		array(
			'post_type'   => 'mediashield_video',
			'post_title'  => 'qa context allowlist video',
			'post_status' => 'publish',
		)
	);
	update_post_meta( $video, '_ms_duration', 100 );
	$user = (int) wp_insert_user(
		array(
			'user_login' => 'qa-ctx-' . wp_generate_password( 6, false, false ),
			'user_pass'  => wp_generate_password(),
			'role'       => 'subscriber',
		)
	);
	wp_set_current_user( $user );
	$check( 'fixtures created', $video > 0 && $user > 0 );

	// 1. Forty made-up contexts, each one session start + one heartbeat, as the card's repro.
	for ( $i = 2001; $i <= 2040; $i++ ) {
		$req = new WP_REST_Request( 'POST', '/mediashield/v1/session/start' );
		$req->set_param( 'ms_context', 'qa_rft_ctx:' . $i );
		AccessControl::context_from_request( null, array(), $req );
		$started = SessionManager::start( $video, $user, '10.9.0.1', 'qa-ctx' );
		$token   = is_array( $started ) ? (string) $started['session_token'] : '';
		SessionManager::heartbeat( $token, 2.0, 100.0, true, true, array( array( 0, 2 ) ) );
		SessionManager::end( $token );
	}
	$all      = (array) get_user_meta( $user, WatchedSpans::META_KEY, true );
	$contexts = array_filter( array_keys( $all ), static fn( $k ) => 0 === strpos( (string) $k, $video . '@' ) );
	$check( 'made-up contexts add no entries', 0 === count( $contexts ), (string) count( $contexts ) );
	$check( "the video's own entry is still recorded", isset( $all[ $video ] ) );
	$check( 'the row stays small', strlen( maybe_serialize( $all ) ) < 1000, (string) strlen( maybe_serialize( $all ) ) );

	// 2. Backstop: even vouched-for contexts are capped per video.
	delete_user_meta( $user, WatchedSpans::META_KEY );
	$cap = WatchedSpans::MAX_CONTEXTS;
	for ( $i = 1; $i <= $cap + 10; $i++ ) {
		WatchedSpans::record( $user, $video, array(), 100.0, 0.0, 'learnomy_lesson:' . ( 900000 + $i ) );
	}
	$all  = (array) get_user_meta( $user, WatchedSpans::META_KEY, true );
	$keys = array_values( array_filter( array_keys( $all ), static fn( $k ) => 0 === strpos( (string) $k, $video . '@' ) ) );
	$check( "context entries capped at $cap", count( $keys ) === $cap, (string) count( $keys ) );
	$check( 'the oldest were dropped, the newest kept', ! in_array( $video . '@learnomy_lesson:900001', $keys, true ) && in_array( $video . '@learnomy_lesson:' . ( 900000 + $cap + 10 ), $keys, true ) );
} catch ( \Throwable $e ) {
	$check( 'no exception', false, $e->getMessage() . ' @' . basename( $e->getFile() ) . ':' . $e->getLine() );
} finally {
	global $wpdb;
	if ( $video > 0 ) {
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->prefix}ms_watch_sessions WHERE video_id = %d", $video ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		wp_delete_post( $video, true );
	}
	if ( $user > 0 ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $user );
	}
	echo $fails ? "RESULT: $fails FAILED\n" : "RESULT: ALL PASS\n";
}
