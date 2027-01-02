<?php
/**
 * Deleting a video takes the poster MediaShield made for it, and only that.
 *
 * Basecamp 10611743323 (1.4.6). Fails before the fix: the generated poster
 * stayed in the Media Library, attached to a video that no longer exists.
 *
 * @package MediaShield\Tests
 */

namespace MediaShield\Tests\Unit;

use MediaShield\CPT\Thumbnail;
use WP_UnitTestCase;

/**
 * Poster cleanup on permanent video delete.
 */
class VideoDeleteRemovesPosterTest extends WP_UnitTestCase {

	/**
	 * A video with a featured image.
	 *
	 * @param bool $generated Whether MediaShield made the image.
	 * @return array{0:int,1:int} Video id, attachment id.
	 */
	private function video_with_poster( bool $generated ): array {
		$video  = self::factory()->post->create( array( 'post_type' => 'mediashield_video' ) );
		$poster = self::factory()->attachment->create( array( 'post_parent' => $video, 'post_mime_type' => 'image/jpeg' ) );
		if ( $generated ) {
			update_post_meta( $poster, Thumbnail::PLATFORM_POSTER, '1' );
		}
		update_post_meta( $video, '_thumbnail_id', $poster ); // set_post_thumbnail() needs a real image file.
		return array( $video, $poster );
	}

	/**
	 * The poster MediaShield generated goes with the video.
	 */
	public function test_generated_poster_is_deleted(): void {
		list( $video, $poster ) = $this->video_with_poster( true );

		wp_delete_post( $video, true );

		$this->assertNull( get_post( $poster ) );
	}

	/**
	 * The upload screen's poster, made the way assets/js/admin-video.js
	 * capturePoster() makes it: POST wp/v2/media with the mark, then the
	 * video takes it as featured_media. QA bounce on 10611743323: that path
	 * never set the mark, so the poster outlived the video.
	 *
	 * Own process: once an earlier test defines REST_REQUEST, core's media
	 * route sends a header() that fails under the test runner.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_poster_made_on_the_upload_screen_is_deleted(): void {
		// The test case resets post types between tests, which drops meta
		// registered on init; a live site registers it once and keeps it.
		\MediaShield\CPT\VideoPostType::register_meta();
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );
		do_action( 'rest_api_init' );
		$video = self::factory()->post->create( array( 'post_type' => 'mediashield_video', 'post_author' => get_current_user_id() ) );

		$tmp = wp_tempnam( 'poster.jpg' );
		$img = imagecreatetruecolor( 32, 18 );
		imagejpeg( $img, $tmp );
		$upload = new \WP_REST_Request( 'POST', '/wp/v2/media' );
		$upload->set_file_params( array( 'file' => array( 'name' => 'clip-poster.jpg', 'type' => 'image/jpeg', 'tmp_name' => $tmp, 'error' => 0, 'size' => filesize( $tmp ) ) ) );
		$upload->set_body_params( array( 'post' => $video, 'meta' => array( Thumbnail::PLATFORM_POSTER => true ) ) );
		$res = rest_do_request( $upload );
		$this->assertSame( 201, $res->get_status(), wp_json_encode( $res->get_data() ) );
		$poster = (int) $res->get_data()['id'];

		$take = new \WP_REST_Request( 'POST', '/wp/v2/mediashield-videos/' . $video );
		$take->set_body_params( array( 'featured_media' => $poster ) );
		$this->assertSame( 200, rest_do_request( $take )->get_status() );

		wp_delete_post( $video, true );

		$this->assertNull( get_post( $poster ) );
	}

	/**
	 * The owner replaced the generated poster with their own picture: the
	 * generated one still goes with the video, theirs stays.
	 */
	public function test_replaced_generated_poster_is_deleted(): void {
		list( $video, $made ) = $this->video_with_poster( true );
		$own = self::factory()->attachment->create( array( 'post_parent' => $video, 'post_mime_type' => 'image/jpeg' ) );
		update_post_meta( $video, '_thumbnail_id', $own );

		wp_delete_post( $video, true );

		$this->assertNull( get_post( $made ) );
		$this->assertNotNull( get_post( $own ) );
	}

	/**
	 * A poster the owner picked stays in the Media Library.
	 */
	public function test_owner_picked_poster_stays(): void {
		list( $video, $poster ) = $this->video_with_poster( false );

		wp_delete_post( $video, true );

		$this->assertNotNull( get_post( $poster ) );
	}

	/**
	 * A generated poster another post also uses stays.
	 */
	public function test_shared_generated_poster_stays(): void {
		list( $video, $poster ) = $this->video_with_poster( true );
		update_post_meta( self::factory()->post->create(), '_thumbnail_id', $poster );

		wp_delete_post( $video, true );

		$this->assertNotNull( get_post( $poster ) );
	}

	/**
	 * Another video showing it counts too, also from the Trash, where Restore brings it back.
	 */
	public function test_generated_poster_shared_with_another_video_stays(): void {
		foreach ( array( false, true ) as $trash ) {
			list( $video, $poster ) = $this->video_with_poster( true );
			$other                  = self::factory()->post->create( array( 'post_type' => 'mediashield_video' ) );
			update_post_meta( $other, '_thumbnail_id', $poster );
			if ( $trash ) {
				wp_trash_post( $other );
			}

			wp_delete_post( $video, true );

			$this->assertNotNull( get_post( $poster ) );
		}
	}

	/**
	 * Moving to the Trash keeps the poster, so Restore brings the video back whole.
	 */
	public function test_trash_keeps_the_poster(): void {
		list( $video, $poster ) = $this->video_with_poster( true );

		wp_trash_post( $video );

		$this->assertNotNull( get_post( $poster ) );
	}
}
