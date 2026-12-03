<?php
/**
 * A gated library video placed as a raw embed is withheld wherever the post's
 * content renders, not only on its own page (1.4.5, Basecamp 10571128793).
 *
 * The auto-wrap only buffered the single post, so a guest got the playable
 * embed address from the home page, archives, search, the feed and the REST
 * API's content.rendered.
 *
 *   1. Guest, gated video: content rendered off the single page has no embed
 *      address, and a short line with a link instead.
 *   2. Admin (may watch): the embed is left as it is.
 *   3. A signed-in member: a video they may watch is left as it is, the
 *      administrator-only one is still withheld.
 *   4. An embed that is not a library video: left as it is.
 *   5. REST: content.rendered for a guest carries no address.
 *
 * Run: wp eval-file wp-content/plugins/mediashield/tests/videos/test-embed-withheld.php
 *
 * @package MediaShield
 */

$fails = 0;
$check = function ( $label, $ok, $got = '' ) use ( &$fails ) {
	$fails += $ok ? 0 : 1;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $label . ( '' !== (string) $got ? "  [got: $got]" : '' ) . "\n";
};

$ids = array();
try {
	wp_set_current_user( 1 );
	$make_video = static function ( string $yt, string $role ) use ( &$ids ): int {
		$v = (int) wp_insert_post( array( 'post_type' => 'mediashield_video', 'post_title' => 'qa embed ' . $yt, 'post_status' => 'publish' ) );
		update_post_meta( $v, '_ms_platform', 'youtube' );
		update_post_meta( $v, '_ms_platform_video_id', $yt );
		if ( '' !== $role ) {
			update_post_meta( $v, '_ms_access_role', $role );
		}
		$ids[] = $v;
		return $v;
	};
	$make_video( 'qaGatedVid1', 'administrator' );
	$make_video( 'qaOpenVid01', '' );
	$post  = (int) wp_insert_post(
		array(
			'post_type'    => 'post',
			'post_title'   => 'qa embed withheld',
			'post_status'  => 'publish',
			'post_content' => '<iframe src="https://www.youtube.com/embed/qaGatedVid1"></iframe>'
				. '<iframe src="https://www.youtube.com/embed/qaOpenVid01"></iframe>'
				. '<iframe src="https://www.youtube.com/embed/notOurVideo"></iframe>',
		)
	);
	$ids[] = $post;

	$render = static function ( int $user ) use ( $post ): string {
		wp_set_current_user( $user );
		$GLOBALS['post'] = get_post( $post ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- test sets up the loop post.
		setup_postdata( $GLOBALS['post'] );
		$html = (string) apply_filters( 'the_content', get_post_field( 'post_content', $post ) );
		wp_reset_postdata();
		return $html;
	};

	$guest = $render( 0 );
	$check( 'guest: the gated address is withheld', false === strpos( $guest, 'embed/qaGatedVid1' ) );
	$check( 'guest: a line with a link to the post shows instead', false !== strpos( $guest, 'ms-gated-embed' ) && false !== strpos( $guest, esc_url( get_permalink( $post ) ) ) );
	$check( 'guest: an embed that is not a library video is left as it is', false !== strpos( $guest, 'embed/notOurVideo' ) );

	$member = (int) wp_insert_user( array( 'user_login' => 'qa-embed-' . wp_generate_password( 6, false, false ), 'user_pass' => wp_generate_password(), 'role' => 'subscriber' ) );
	$html   = $render( $member );
	$check( 'member: a video they may watch is left as it is', false !== strpos( $html, 'embed/qaOpenVid01' ) );
	$check( 'member: the administrator-only video is still withheld', false === strpos( $html, 'embed/qaGatedVid1' ) );

	$admin = $render( 1 );
	$check( 'admin (may watch): the gated embed is left as it is', false !== strpos( $admin, 'embed/qaGatedVid1' ) && false === strpos( $admin, 'ms-gated-embed' ) );

	// MediaShield switched off: nothing is withheld, like every other render path.
	$keep_enabled = get_option( 'ms_enabled', null );
	update_option( 'ms_enabled', false );
	$off = $render( 0 );
	null === $keep_enabled ? delete_option( 'ms_enabled' ) : update_option( 'ms_enabled', $keep_enabled );
	$check( 'MediaShield off: the embed is left as it is', false !== strpos( $off, 'embed/qaGatedVid1' ) && false === strpos( $off, 'ms-gated-embed' ) );

	// The post's own page. With the output buffer on, the buffer wraps the
	// embed in the gated player, so the content filter leaves it. With the
	// buffer off (blocks-only sites) nothing else gates it, so it is withheld
	// here too, with no link back to the same page.
	$keep_query          = $GLOBALS['wp_query'];
	$GLOBALS['wp_query'] = new WP_Query( array( 'p' => $post, 'post_type' => 'post' ) ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- test sets the queried post.
	$own                 = $render( 0 );
	add_filter( 'mediashield_enable_output_buffer', '__return_false' );
	$own_nobuf           = $render( 0 );
	remove_filter( 'mediashield_enable_output_buffer', '__return_false' );
	$GLOBALS['wp_query'] = $keep_query; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
	$check( "the post's own page, buffer on: left to the buffer's gated player", false === strpos( $own, 'ms-gated-embed' ) );
	$check( "the post's own page, buffer off: withheld, no link to itself", false === strpos( $own_nobuf, 'embed/qaGatedVid1' ) && false !== strpos( $own_nobuf, 'ms-gated-embed' ) && false === strpos( $own_nobuf, 'Watch it on the site' ) );

	wp_set_current_user( 0 );
	$res  = rest_do_request( new WP_REST_Request( 'GET', '/wp/v2/posts/' . $post ) );
	$rest = (string) ( $res->get_data()['content']['rendered'] ?? '' );
	$check( 'REST content.rendered (guest): no gated address', '' !== $rest && false === strpos( $rest, 'embed/qaGatedVid1' ), (string) $res->get_status() );
} catch ( \Throwable $e ) {
	$check( 'no exception', false, $e->getMessage() . ' @' . basename( $e->getFile() ) . ':' . $e->getLine() );
} finally {
	foreach ( $ids as $id ) {
		wp_delete_post( $id, true );
	}
	if ( ! empty( $member ) ) {
		require_once ABSPATH . 'wp-admin/includes/user.php';
		wp_delete_user( $member );
	}
	echo $fails ? "RESULT: $fails FAILED\n" : "RESULT: ALL PASS\n";
}
