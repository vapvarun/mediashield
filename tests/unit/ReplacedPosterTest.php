<?php
/**
 * A picture MediaShield made leaves with the file it came from; the owner's never does (1.4.7).
 *
 * @package MediaShield
 */

use MediaShield\CPT\Thumbnail;

/**
 * Replacing a video's poster.
 */
class ReplacedPosterTest extends WP_UnitTestCase {

	/**
	 * An image attached to a video.
	 *
	 * @param int  $video Parent.
	 * @param bool $ours  Whether MediaShield made it.
	 * @return int
	 */
	private function image( int $video, bool $ours ): int {
		$id = self::factory()->attachment->create_object( 'poster.jpg', $video, array( 'post_mime_type' => 'image/jpeg' ) );
		if ( $ours ) {
			update_post_meta( $id, Thumbnail::PLATFORM_POSTER, 1 );
		}
		return $id;
	}

	/**
	 * Ours replaced by ours: the old one is deleted and the new one stays set.
	 */
	public function test_our_old_poster_goes(): void {
		$video = self::factory()->post->create( array( 'post_type' => 'mediashield_video' ) );
		$old   = $this->image( $video, true );
		$new   = $this->image( $video, true );
		update_post_meta( $video, '_thumbnail_id', $old );
		update_post_meta( $video, '_thumbnail_id', $new );

		$this->assertNull( get_post( $old ) );
		$this->assertSame( $new, (int) get_post_thumbnail_id( $video ) );
	}

	/**
	 * Kept: an owner's picture, ours when the owner picks another, and ours when another post shows it.
	 */
	public function test_everything_else_stays(): void {
		$video  = self::factory()->post->create( array( 'post_type' => 'mediashield_video' ) );
		$theirs = $this->image( $video, false );
		$ours   = $this->image( $video, true );
		$next   = $this->image( $video, true );
		$other  = self::factory()->post->create();

		update_post_meta( $video, '_thumbnail_id', $theirs );
		update_post_meta( $video, '_thumbnail_id', $ours );
		$this->assertNotNull( get_post( $theirs ) );

		update_post_meta( $video, '_thumbnail_id', $theirs );
		$this->assertNotNull( get_post( $ours ) );

		update_post_meta( $video, '_thumbnail_id', $ours );
		update_post_meta( $other, '_thumbnail_id', $ours );
		update_post_meta( $video, '_thumbnail_id', $next );
		$this->assertNotNull( get_post( $ours ) );
	}
}
