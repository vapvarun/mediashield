<?php
/**
 * Regression guard for Basecamp 10598114948 and 10598119587 (1.4.6).
 *
 * @package MediaShield\Tests
 */

namespace MediaShield\Tests\Unit;

use MediaShield\CPT\VideoStatus;
use WP_REST_Request;
use WP_UnitTestCase;

/**
 * A trashed video reads as In Trash everywhere, and only a trashed video can be
 * deleted permanently from the Videos list.
 */
class TrashStatusTest extends WP_UnitTestCase {

	private function video( string $status ): int {
		$id = self::factory()->post->create(
			array(
				'post_type'   => 'mediashield_video',
				'post_status' => 'trash' === $status ? 'publish' : $status,
			)
		);
		update_post_meta( $id, '_ms_platform', 'youtube' );
		update_post_meta( $id, '_ms_platform_video_id', 'aqz-KE-bpKQ' );
		update_post_meta( $id, '_ms_source_url', 'https://www.youtube.com/watch?v=aqz-KE-bpKQ' );
		if ( 'trash' === $status ) {
			wp_trash_post( $id );
		}
		return $id;
	}

	/**
	 * The Status the Videos list shows, read the way the list reads it.
	 */
	private function list_status( int $id ): string {
		$request = new WP_REST_Request( 'GET', '/wp/v2/mediashield-videos' );
		$request->set_param( 'status', get_post_status( $id ) );
		$request->set_param( 'include', array( $id ) );
		$request->set_param( 'context', 'edit' );
		$rows = rest_do_request( $request )->get_data();
		return (string) ( $rows[0]['ms_list']['status'] ?? '' );
	}

	public function test_trashed_video_reads_trash_and_live_ones_do_not(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$trashed = $this->video( 'trash' );
		$live    = $this->video( 'publish' );
		$draft   = $this->video( 'draft' );

		$this->assertSame( 'trash', VideoStatus::of( $trashed ) );
		$this->assertSame( 'trash', $this->list_status( $trashed ) );
		$this->assertSame( 'ready', $this->list_status( $live ) );
		$this->assertSame( 'draft', $this->list_status( $draft ) );
	}

	public function test_bulk_delete_removes_only_trashed_videos(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$trashed = $this->video( 'trash' );
		$live    = $this->video( 'publish' );

		$request = new WP_REST_Request( 'POST', '/mediashield/v1/videos/bulk' );
		$request->set_body_params(
			array(
				'action' => 'delete',
				'ids'    => array( $trashed, $live ),
			)
		);
		$response = rest_do_request( $request );

		$this->assertSame( 200, $response->get_status() );
		$this->assertNull( get_post( $trashed ), 'trashed video is gone' );
		$this->assertSame( 'publish', get_post_status( $live ), 'a live video is never deleted permanently' );
	}

	public function test_bulk_delete_needs_delete_rights(): void {
		$trashed = $this->video( 'trash' );
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'subscriber' ) ) );

		$request = new WP_REST_Request( 'POST', '/mediashield/v1/videos/bulk' );
		$request->set_body_params(
			array(
				'action' => 'delete',
				'ids'    => array( $trashed ),
			)
		);
		rest_do_request( $request );

		$this->assertNotNull( get_post( $trashed ) );
	}
}
