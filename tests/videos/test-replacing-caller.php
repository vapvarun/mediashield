<?php
/**
 * A caller that asks once with `replacing` still gets its file protected (1.4.5).
 *
 * Learnomy 2.4.1 asks for the video once, naming the lesson it is about to switch,
 * and points the lesson at the video only after the call returns. 1.4.5 no longer
 * skips that lesson while checking the file, so the file stayed 'in_use' for good.
 * The file is now checked once more when the request ends. Fails on 1.4.5 before
 * the self-audit fix.
 *
 * Run: wp eval-file wp-content/plugins/mediashield/tests/videos/test-replacing-caller.php
 *
 * @package MediaShield
 */

$fails = 0;
$check = function ( $label, $ok, $got = '' ) use ( &$fails ) {
	$fails += $ok ? 0 : 1;
	echo ( $ok ? 'PASS ' : 'FAIL ' ) . $label . ( '' !== $got ? "  [got: $got]" : '' ) . "\n";
};
if ( ! class_exists( '\Learnomy\Models\Lesson' ) ) {
	echo "SKIP Learnomy is not active (the 2.4.1 caller is a Learnomy lesson)\n";
	return;
}
wp_set_current_user( 1 );

$uploads = wp_upload_dir();
$sample  = (string) ( glob( $uploads['basedir'] . '/20*/*/*.mp4' )[0] ?? '' );
$dest    = trailingslashit( $uploads['path'] ) . 'qa-replacing-' . wp_generate_password( 6, false, false ) . '.mp4';
$att     = 0;
$course  = 0;
$lesson  = 0;
$video   = 0;
try {
	if ( '' === $sample || ! copy( $sample, $dest ) ) {
		throw new RuntimeException( 'no sample mp4 to copy' );
	}
	$att    = (int) wp_insert_attachment( array( 'post_mime_type' => 'video/mp4', 'post_title' => 'qa replacing', 'post_status' => 'inherit' ), $dest );
	$course = (int) \Learnomy\Models\Course::create( array( 'title' => 'qa replacing', 'status' => 'draft', 'author_id' => 1 ) );
	$lesson = (int) \Learnomy\Models\Lesson::create(
		array(
			'course_id'    => $course,
			'title'        => 'qa replacing lesson',
			'status'       => 'published',
			'content_type' => 'video',
			'media_id'     => $att,
			'video_url'    => (string) wp_get_attachment_url( $att ),
		)
	);
	if ( $att <= 0 || $course <= 0 || $lesson <= 0 ) {
		throw new RuntimeException( 'fixture failed' );
	}

	// Learnomy 2.4.1: one ask, naming the lesson about to switch...
	$video = apply_filters( 'mediashield_create_video', null, array( 'attachment_id' => $att, 'replacing' => array( 'type' => 'learnomy_lesson', 'id' => $lesson ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	$video = is_int( $video ) ? $video : 0;
	$check( 'the video is made', $video > 0 );
	$check( 'the file is still in use while the lesson plays it', 'in_use' === get_post_meta( $video, '_ms_library_file', true ), (string) get_post_meta( $video, '_ms_library_file', true ) );

	// ...then the lesson switches, and the request ends.
	\Learnomy\Models\Lesson::update( $lesson, array( 'content_type' => 'mediashield', 'video_url' => (string) $video, 'media_id' => null ) );
	do_action( 'shutdown' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook, the end of the request.

	$check( 'at the end of the request the file is protected', 'moved' === get_post_meta( $video, '_ms_library_file', true ), (string) get_post_meta( $video, '_ms_library_file', true ) );
	$check( 'the file left its public address', ! file_exists( $dest ) );

} catch ( Throwable $e ) {
	$check( 'no exception', false, $e->getMessage() );
} finally {
	if ( $lesson > 0 ) {
		\Learnomy\Services\Lesson_Service::delete( $lesson, $course );
	}
	if ( $course > 0 ) {
		( new \Learnomy\Services\Course_Service() )->delete( $course );
	}
	if ( $video > 0 ) {
		wp_delete_post( $video, true );
	}
	if ( $att > 0 ) {
		wp_delete_attachment( $att, true );
	}
	if ( file_exists( $dest ) ) {
		wp_delete_file( $dest );
	}
	echo $fails ? "RESULT: $fails FAILED\n" : "RESULT: ALL PASS\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
