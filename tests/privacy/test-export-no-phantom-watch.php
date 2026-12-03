<?php
/**
 * The privacy export lists Time Watched only for videos really watched (1.4.5, Basecamp 10572509254).
 *
 * With no watch history (or after an erase) the meta is '', and (array) '' gave a
 * phantom row: video '', 0 seconds. Fails on 1.4.5 before the fix.
 *
 *   1. A member with no history exports no Time Watched row.
 *   2. A member who watched one video exports exactly one row, for that video.
 *
 * Run: wp eval-file wp-content/plugins/mediashield/tests/privacy/test-export-no-phantom-watch.php
 *
 * @package MediaShield
 */

use MediaShield\Access\WatchedSpans;
use MediaShield\Privacy\PrivacyExporter;

$fails = 0;
$check = function ( $label, $ok, $got = '' ) use ( &$fails ) {
	$fails += $ok ? 0 : 1;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $label . ( '' !== $got ? "  [got: $got]" : '' ) . "\n";
};
$watched_rows = function ( string $email ): array {
	$out = PrivacyExporter::export( $email, 1 );
	return array_values( array_filter( (array) ( $out['data'] ?? array() ), static fn( $i ) => 'mediashield-watched-time' === ( $i['group_id'] ?? '' ) ) );
};
$user  = 0;
$video = 0;
try {
	$email = 'qa-export-' . wp_generate_password( 6, false ) . '@example.com';
	$user  = (int) wp_insert_user( array( 'user_login' => 'qa-export-' . wp_generate_password( 5, false ), 'user_email' => $email, 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
	$video = (int) wp_insert_post( array( 'post_type' => 'mediashield_video', 'post_title' => 'qa export video', 'post_status' => 'publish' ) );
	if ( $user <= 0 || $video <= 0 ) {
		throw new \RuntimeException( 'fixture create failed' );
	}

	$rows = $watched_rows( $email );
	$check( 'no history: no Time Watched row', 0 === count( $rows ), (string) count( $rows ) );

	update_user_meta( $user, WatchedSpans::META_KEY, array( $video => array( 's' => array( array( 0, 12 ) ), 'p' => 12 ) ) );
	$rows = $watched_rows( $email );
	$check( 'one video watched: one row', 1 === count( $rows ), (string) count( $rows ) );
	$check( 'that row names the video', 'qa export video' === ( $rows[0]['data'][0]['value'] ?? '' ), (string) ( $rows[0]['data'][0]['value'] ?? '' ) );
} catch ( \Throwable $e ) {
	$check( 'no exception', false, $e->getMessage() );
} finally {
	if ( $video > 0 ) {
		wp_delete_post( $video, true );
	}
	if ( $user > 0 ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $user );
	}
	echo $fails ? "RESULT: {$fails} FAILED\n" : "RESULT: ALL PASS\n";
}
