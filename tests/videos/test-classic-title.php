<?php
/**
 * The classic Add New screen never saves a video as "(no title)" (1.4.5, Basecamp 10572394728).
 *
 * The REST create (wizard, block) gave an untitled link the platform's title; the
 * classic form saved it empty. Fails on 1.4.5 before the fix: the title stays ''.
 *
 *   1. A pasted Vimeo link with no title: a real title (the platform's, or "Video N" when offline).
 *   2. A typed title is kept.
 *   3. An uploaded file with no title: named after the file.
 *   4. The mediashield_create_video door (Learnomy) with no title: named too.
 *
 * Run: wp eval-file wp-content/plugins/mediashield/tests/videos/test-classic-title.php
 *
 * @package MediaShield
 */

$fails = 0;
$made  = array();
$check = function ( $label, $ok, $got = '' ) use ( &$fails ) {
	$fails += $ok ? 0 : 1;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $label . ( '' !== $got ? "  [got: $got]" : '' ) . "\n";
};
// Save through the classic edit form: the meta box fields plus its nonce, the way post.php posts them.
$classic_save = function ( string $title, string $source, string $platform = '' ) use ( &$made ): int {
	$id     = (int) wp_insert_post( array( 'post_type' => 'mediashield_video', 'post_title' => '', 'post_status' => 'auto-draft' ) );
	$made[] = $id;
	$_POST  = array(
		'_ms_meta_nonce' => wp_create_nonce( 'mediashield_video_meta' ),
		'_ms_source_url' => $source,
		'_ms_platform'   => $platform,
	);
	wp_update_post( array( 'ID' => $id, 'post_title' => $title, 'post_status' => 'publish' ) );
	$_POST = array();
	clean_post_cache( $id );
	return $id;
};
wp_set_current_user( 1 );
try {
	$vimeo = $classic_save( '', 'https://vimeo.com/76979871' );
	$title = (string) get_post_field( 'post_title', $vimeo );
	$check( 'a pasted link with no title gets a real title', '' !== trim( $title ), $title );
	$check( 'that title does not show the platform id', false === strpos( $title, '76979871' ), $title );

	$typed = $classic_save( 'qa typed title', 'https://vimeo.com/76979871' );
	$check( 'a typed title is kept', 'qa typed title' === get_post_field( 'post_title', $typed ), (string) get_post_field( 'post_title', $typed ) );

	// Another plugin's door (Learnomy asks with no title and expects MediaShield to name it).
	$door   = apply_filters( 'mediashield_create_video', null, array( 'source_url' => 'https://vimeo.com/22439234', 'title' => '' ) );
	$door   = is_int( $door ) ? $door : 0;
	$made[] = $door;
	$dt     = (string) get_post_field( 'post_title', $door );
	$check( 'the create door names an untitled link video', $door > 0 && '' !== trim( $dt ), $dt );

	$file = $classic_save( '', home_url( '/wp-content/uploads/qa-intro_lesson.mp4' ), 'self' );
	$check( 'an uploaded file with no title is named after the file', 'qa intro lesson' === get_post_field( 'post_title', $file ), (string) get_post_field( 'post_title', $file ) );
} catch ( \Throwable $e ) {
	$check( 'no exception', false, $e->getMessage() );
} finally {
	foreach ( $made as $id ) {
		if ( $id > 0 ) {
			wp_delete_post( $id, true );
		}
	}
	echo $fails ? "RESULT: {$fails} FAILED\n" : "RESULT: ALL PASS\n";
}
