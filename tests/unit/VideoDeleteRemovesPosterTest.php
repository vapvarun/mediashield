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
	 * Moving to the Trash keeps the poster, so Restore brings the video back whole.
	 */
	public function test_trash_keeps_the_poster(): void {
		list( $video, $poster ) = $this->video_with_poster( true );

		wp_trash_post( $video );

		$this->assertNotNull( get_post( $poster ) );
	}
}
