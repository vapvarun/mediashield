<?php
/**
 * Restoring a video from Trash brings it back as it was (1.4.5, Basecamp 10570411548).
 *
 * WordPress 5.6+ restores every trashed post as a draft, and a draft video is
 * "unavailable" in every embed. Fails on 1.4.4. Also checks that a route about
 * one video answers 404 for a missing id (Basecamp 10565224174).
 *
 * Run: wp eval-file wp-content/plugins/mediashield/tests/videos/test-trash-restore.php
 *
 * @package MediaShield
 */

$fails = 0;
$made  = array();
$check = function ( $label, $ok, $got = '' ) use ( &$fails ) {
	$fails += $ok ? 0 : 1;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $label . ( '' !== $got ? "  [got: $got]" : '' ) . "\n";
};
$bulk = function ( int $id, string $action ) {
	$r = new WP_REST_Request( 'POST', '/mediashield/v1/videos/bulk' );
	$r->set_body_params( array( 'ids' => array( $id ), 'action' => $action ) );
	return rest_do_request( $r )->get_status();
};
wp_set_current_user( 1 );
try {
	foreach ( array( 'publish', 'private' ) as $status ) {
		$id = wp_insert_post( array( 'post_type' => 'mediashield_video', 'post_title' => "qa-restore-$status", 'post_status' => $status ) );
		$id = is_wp_error( $id ) ? 0 : (int) $id;
		$made[] = $id;
		$bulk( $id, 'trash' );
		$bulk( $id, 'restore' );
		$check( "a $status video restored from Trash is $status again", $status === get_post_status( $id ), (string) get_post_status( $id ) );
	}

	$id     = wp_insert_post( array( 'post_type' => 'mediashield_video', 'post_title' => 'qa-restore-core', 'post_status' => 'publish' ) );
	$made[] = (int) $id;
	wp_trash_post( $id );
	wp_untrash_post( $id ); // Core's own Trash > Restore link.
	$check( 'core Restore keeps it published', 'publish' === get_post_status( $id ), (string) get_post_status( $id ) );

	$post = wp_insert_post( array( 'post_title' => 'qa-restore-post', 'post_status' => 'publish' ) );
	$made[] = (int) $post;
	wp_trash_post( $post );
	wp_untrash_post( $post );
	$check( 'other post types keep WordPress\'s default (draft)', 'draft' === get_post_status( $post ), (string) get_post_status( $post ) );

	$res = rest_do_request( new WP_REST_Request( 'GET', '/mediashield/v1/videos/99999999/summary' ) );
	$check( 'a missing video answers 404, not "not allowed"', 404 === $res->get_status(), (string) $res->get_status() );
} finally {
	foreach ( array_filter( $made ) as $id ) {
		wp_delete_post( $id, true );
	}
	echo 'cleanup: deleted ' . count( array_filter( $made ) ) . "\n";
	echo $fails ? "RESULT: $fails FAILED\n" : "RESULT: ALL PASS\n";
}
