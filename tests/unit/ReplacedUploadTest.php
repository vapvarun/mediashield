<?php
/**
 * A replaced upload leaves the disk; a file another video owns stays.
 *
 * @package MediaShield\Tests
 */

namespace MediaShield\Tests\Unit;

use MediaShield\Upload\Drivers\SelfHosted;
use WP_UnitTestCase;

/**
 * Basecamp 10639187363: every replaced upload stayed in uploads/mediashield for good.
 */
class ReplacedUploadTest extends WP_UnitTestCase {

	/**
	 * A video that owns a file on disk.
	 *
	 * @param string $file   Stored name.
	 * @param string $status Post status.
	 */
	private function video( string $file, string $status = 'publish' ): int {
		$dir = trailingslashit( wp_upload_dir()['basedir'] ) . 'mediashield/';
		wp_mkdir_p( $dir );
		file_put_contents( $dir . $file, 'x' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$id = self::factory()->post->create( array( 'post_type' => 'mediashield_video', 'post_status' => $status ) );
		update_post_meta( $id, '_ms_platform', 'self' );
		update_post_meta( $id, '_ms_platform_video_id', $file );
		update_post_meta( $id, '_ms_owned_file', $file );
		return $id;
	}

	/**
	 * Path of a stored file.
	 *
	 * @param string $file Stored name.
	 */
	private function path( string $file ): string {
		return trailingslashit( wp_upload_dir()['basedir'] ) . 'mediashield/' . $file;
	}

	/**
	 * Upload a small real MP4 onto a video.
	 *
	 * @param int $id Video.
	 */
	private function replace( int $id ): string {
		$tmp = wp_tempnam( 'new.mp4' );
		file_put_contents( $tmp, "\x00\x00\x00\x18ftypmp42\x00\x00\x00\x00mp42isom" . str_repeat( "\0", 64 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents
		$done = ( new SelfHosted() )->upload( $tmp, array( 'original_name' => 'new.mp4', 'attach_to' => $id ) );
		$this->assertTrue( $done['success'], $done['error'] );
		return $done['platform_video_id'];
	}

	/** The old file goes, the new one plays, and nothing is left after a delete. */
	public function test_replaced_file_is_deleted(): void {
		$id  = $this->video( 'first-replaced.mp4' );
		$new = $this->replace( $id );
		$this->assertFileDoesNotExist( $this->path( 'first-replaced.mp4' ) );
		$this->assertFileExists( $this->path( $new ) );
		wp_delete_post( $id, true );
		$this->assertFileDoesNotExist( $this->path( $new ) );
	}

	/** Another owner of the same file, even in the Trash, keeps it. */
	public function test_shared_file_stays(): void {
		$id    = $this->video( 'shared-replaced.mp4' );
		$other = $this->video( 'shared-replaced.mp4', 'trash' );
		$this->replace( $id );
		$this->assertFileExists( $this->path( 'shared-replaced.mp4' ) );
		wp_delete_post( $other, true );
		$this->assertFileDoesNotExist( $this->path( 'shared-replaced.mp4' ) );
	}

	/** A video later pointed at a link takes its old upload with it when deleted. */
	public function test_file_behind_a_link_goes_with_the_video(): void {
		$id = $this->video( 'behind-link.mp4' );
		update_post_meta( $id, '_ms_platform', 'youtube' );
		update_post_meta( $id, '_ms_platform_video_id', 'abc12345678' );
		wp_delete_post( $id, true );
		$this->assertFileDoesNotExist( $this->path( 'behind-link.mp4' ) );
	}
}
