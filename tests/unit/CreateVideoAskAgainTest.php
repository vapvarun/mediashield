<?php
/**
 * mediashield_create_video asked again (1.4.5): a file left in place because
 * the site still used it moves once every use points at the video.
 *
 * @package MediaShield\Tests
 */

namespace MediaShield\Tests\Unit;

use WP_UnitTestCase;

/**
 * Learnomy's "Protect this video" asks for the video, points every lesson
 * playing the file at it, then asks again. Protection is per file: no
 * reference is singled out (owner, 2026-12-03).
 *
 * In its own process: the \\Learnomy\\table() stub would otherwise stay
 * defined for later tests, whose Learnomy lookups would then find no table.
 *
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class CreateVideoAskAgainTest extends WP_UnitTestCase {

	/**
	 * A real video file (copied into the test container; MS_TEST_VIDEO points elsewhere).
	 */
	private const VIDEO_FILE = '/cache/fixtures/beach-male.mp4';

	/** @var int */
	private $attachment;

	/** @var string */
	private $url;

	public function set_up(): void {
		parent::set_up();
		global $wpdb;
		if ( ! function_exists( '\\Learnomy\\table' ) ) {
			eval( 'namespace Learnomy; function table( $name ) { global $wpdb; return $wpdb->prefix . "lrn_" . $name; }' ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- test stub of Learnomy's table().
		}
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- temporary test tables (WP_UnitTestCase makes CREATE TABLE temporary).
		$wpdb->query( "CREATE TABLE {$wpdb->prefix}lrn_lessons ( id bigint unsigned NOT NULL AUTO_INCREMENT, video_url varchar(500), content longtext, media_id bigint unsigned, PRIMARY KEY (id) )" );
		$wpdb->query( "CREATE TABLE {$wpdb->prefix}lrn_courses ( id bigint unsigned NOT NULL AUTO_INCREMENT, video_url varchar(500), content longtext, description longtext, PRIMARY KEY (id) )" );
		// phpcs:enable WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching

		add_filter( 'pre_http_request', array( $this, 'offline' ) );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );

		$file = getenv( 'MS_TEST_VIDEO' ) ? (string) getenv( 'MS_TEST_VIDEO' ) : self::VIDEO_FILE;
		$this->assertFileExists( $file );
		$uploads = wp_upload_dir();
		$dest    = trailingslashit( $uploads['path'] ) . 'ask-again-' . wp_generate_password( 6, false ) . '.mp4';
		copy( $file, $dest );
		$this->attachment = self::factory()->attachment->create_object(
			$dest,
			0,
			array(
				'post_mime_type' => 'video/mp4',
				'post_title'     => 'Lesson file',
				'post_author'    => get_current_user_id(),
			)
		);
		$this->url = (string) wp_get_attachment_url( $this->attachment );
	}

	public function tear_down(): void {
		remove_filter( 'pre_http_request', array( $this, 'offline' ) );
		parent::tear_down();
	}

	/**
	 * Refuse every HTTP request.
	 *
	 * @return \WP_Error
	 */
	public function offline() {
		return new \WP_Error( 'offline', 'Offline in tests.' );
	}

	private function lesson(): int {
		global $wpdb;
		$wpdb->insert( $wpdb->prefix . 'lrn_lessons', array( 'video_url' => $this->url, 'content' => '' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		return (int) $wpdb->insert_id;
	}

	private function post_using_file(): int {
		return self::factory()->post->create( array( 'post_content' => '<!-- wp:video --><figure class="wp-block-video"><video src="' . esc_url( $this->url ) . '"></video></figure><!-- /wp:video -->' ) );
	}

	private function create() {
		return apply_filters( 'mediashield_create_video', null, array( 'attachment_id' => $this->attachment ) );
	}

	private function moved( int $video ): bool {
		return false !== strpos( (string) get_post_meta( $video, '_ms_source_url', true ), 'mediashield/v1/stream/' . $video );
	}

	/** Point every lesson that plays the file at the video, as Learnomy does. */
	private function switch_lessons( int $video ): void {
		global $wpdb;
		$wpdb->query( $wpdb->prepare( "UPDATE {$wpdb->prefix}lrn_lessons SET video_url = %s, media_id = NULL WHERE video_url = %s", (string) $video, $this->url ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
	}

	/**
	 * Lessons still play the file: it stays where it is.
	 */
	public function test_a_file_lessons_use_stays(): void {
		$this->lesson();
		$this->lesson();
		$id = $this->create();
		$this->assertIsInt( $id );
		$this->assertFalse( $this->moved( $id ) );
	}

	/**
	 * Every lesson switched, then asked again: the file is protected. Fails on 1.4.4,
	 * which re-checked only when the caller named one `replacing` reference.
	 */
	public function test_asked_again_after_every_lesson_switched_the_file_moves(): void {
		$this->lesson();
		$this->lesson();
		$first = $this->create();
		$this->assertFalse( $this->moved( $first ) );

		$this->switch_lessons( $first );
		$again = $this->create();
		$this->assertSame( $first, $again );
		$this->assertTrue( $this->moved( $first ) );
		$this->assertSame( 'private', get_post_status( $this->attachment ) );
	}

	/**
	 * A post outside Learnomy still embeds the file: it stays, whatever the lessons do.
	 */
	public function test_a_file_also_used_by_a_post_stays(): void {
		$this->lesson();
		$this->post_using_file();
		$id = $this->create();
		$this->switch_lessons( $id );
		$this->create();
		$this->assertFalse( $this->moved( $id ) );
		$this->assertSame( 'in_use', get_post_meta( $id, '_ms_library_file', true ) );
	}

	/**
	 * A lesson's text that links the file keeps it in place too.
	 */
	public function test_a_file_a_lesson_body_links_stays(): void {
		global $wpdb;
		$wpdb->insert( $wpdb->prefix . 'lrn_lessons', array( 'video_url' => '', 'content' => '<a href="' . esc_url( $this->url ) . '">clip</a>' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
		$id = $this->create();
		$this->create();
		$this->assertFalse( $this->moved( $id ) );
	}
}
