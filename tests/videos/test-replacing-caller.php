<?php
/**
 * A caller that asks once with `replacing` still gets its file protected (1.4.5).
 *
 * Learnomy 2.4.1 asks for the video once, naming the lesson it is about to switch
 * (POST /protected-videos), and switches the lesson in a LATER request (Save
 * lesson, PATCH /lessons/{id}). 1.4.5 no longer skips that lesson while checking
 * the file, so the file stayed 'in_use' and the student's player pointed at a
 * file it may not read (Basecamp 10571424112). Now the lesson save re-checks the
 * file (Learnomy's learnomy_lesson_saved), and a deferred job is the backstop.
 * Fails on the shutdown-only re-check: that ran while the lesson still played the file.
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
$att2    = 0;
$lesson2 = 0;
$video2  = 0;
$dest2   = '';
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

	$ask = static function ( int $attachment, int $lesson_id ) {
		$id = apply_filters( 'mediashield_create_video', null, array( 'attachment_id' => $attachment, 'replacing' => array( 'type' => 'learnomy_lesson', 'id' => $lesson_id ) ) ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		return is_int( $id ) ? $id : 0;
	};
	$queued = static function ( int $video_id ): bool {
		return function_exists( 'as_has_scheduled_action' )
			? as_has_scheduled_action( \MediaShield\Upload\LibraryFiles::RECHECK_JOB, array( $video_id, 1 ), 'mediashield' )
			: (bool) wp_next_scheduled( \MediaShield\Upload\LibraryFiles::RECHECK_JOB, array( $video_id, 1 ) );
	};

	// Request 1, Learnomy 2.4.1 "Protect": one ask, naming the lesson about to switch; the request ends.
	$video = $ask( $att, $lesson );
	do_action( 'shutdown' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- core hook, the end of request 1.
	$check( 'the video is made', $video > 0 );
	$check( 'after request 1 the file is still in use (the lesson still plays it)', 'in_use' === get_post_meta( $video, '_ms_library_file', true ), (string) get_post_meta( $video, '_ms_library_file', true ) );
	$check( 'a deferred re-check is queued as the backstop', $queued( $video ) );

	// Request 2, Learnomy "Save lesson": the real REST PATCH, which fires learnomy_lesson_saved.
	$req = new WP_REST_Request( 'PATCH', '/learnomy/v1/lessons/' . $lesson );
	$req->set_header( 'Content-Type', 'application/json' );
	$req->set_body( (string) wp_json_encode( array( 'content_type' => 'mediashield', 'video_url' => (string) $video ) ) );
	$res = rest_do_request( $req );
	$check( 'request 2: the lesson save succeeds', $res->get_status() < 300, (string) $res->get_status() );
	$check( 'after the lesson save the file is protected', 'moved' === get_post_meta( $video, '_ms_library_file', true ), (string) get_post_meta( $video, '_ms_library_file', true ) );
	$check( 'the file left its public address', ! file_exists( $dest ) );

	// Backstop: a lesson switched by a path that fires no hook is caught by the deferred job.
	$dest2 = trailingslashit( $uploads['path'] ) . 'qa-replacing-' . wp_generate_password( 6, false, false ) . '.mp4';
	copy( $sample, $dest2 );
	$att2    = (int) wp_insert_attachment( array( 'post_mime_type' => 'video/mp4', 'post_title' => 'qa replacing 2', 'post_status' => 'inherit' ), $dest2 );
	$lesson2 = (int) \Learnomy\Models\Lesson::create( array( 'course_id' => $course, 'title' => 'qa replacing lesson 2', 'status' => 'published', 'content_type' => 'video', 'media_id' => $att2, 'video_url' => (string) wp_get_attachment_url( $att2 ) ) );
	$video2  = $ask( $att2, $lesson2 );
	\Learnomy\Models\Lesson::update( $lesson2, array( 'content_type' => 'mediashield', 'video_url' => (string) $video2, 'media_id' => null ) );
	$check( 'backstop: still in use before the job runs', 'in_use' === get_post_meta( $video2, '_ms_library_file', true ), (string) get_post_meta( $video2, '_ms_library_file', true ) );
	do_action( \MediaShield\Upload\LibraryFiles::RECHECK_JOB, $video2, 1 ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
	$check( 'backstop: the deferred job protects the file', 'moved' === get_post_meta( $video2, '_ms_library_file', true ) && ! file_exists( $dest2 ), (string) get_post_meta( $video2, '_ms_library_file', true ) );

} catch ( Throwable $e ) {
	$check( 'no exception', false, $e->getMessage() );
} finally {
	foreach ( array( $lesson, $lesson2 ) as $lid ) {
		if ( $lid > 0 ) {
			\Learnomy\Services\Lesson_Service::delete( $lid, $course );
		}
	}
	if ( $course > 0 ) {
		( new \Learnomy\Services\Course_Service() )->delete( $course );
	}
	foreach ( array( $video, $video2 ) as $vid ) {
		if ( $vid > 0 ) {
			foreach ( array( 1, 2 ) as $try ) {
				function_exists( 'as_unschedule_all_actions' ) ? as_unschedule_all_actions( \MediaShield\Upload\LibraryFiles::RECHECK_JOB, array( $vid, $try ), 'mediashield' ) : wp_clear_scheduled_hook( \MediaShield\Upload\LibraryFiles::RECHECK_JOB, array( $vid, $try ) );
			}
			\MediaShield\Upload\LibraryFiles::restore( $vid );
			wp_delete_post( $vid, true );
		}
	}
	foreach ( array( $att, $att2 ) as $aid ) {
		if ( $aid > 0 ) {
			wp_delete_attachment( $aid, true );
		}
	}
	foreach ( array( $dest, $dest2 ) as $file ) {
		if ( '' !== $file && file_exists( $file ) ) {
			wp_delete_file( $file );
		}
	}
	echo $fails ? "RESULT: $fails FAILED\n" : "RESULT: ALL PASS\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
}
