<?php
/**
 * Regression guard for Basecamp 10585811809 and 10585812089 (1.4.6).
 *
 * @package MediaShield\Tests
 */

namespace MediaShield\Tests\Unit;

use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Every paged GET route answers a bad page or per_page with 400 or a clamped
 * first page, never a fatal and never "N total, zero rows". Routes are found
 * from the REST server, so a new paged route is covered without editing this.
 */
class RestPagingArgsTest extends WP_UnitTestCase {

	/**
	 * Paged GET routes in the mediashield/v1 namespace without path parameters.
	 *
	 * @return string[]
	 */
	private function paged_routes(): array {
		$out = array();
		foreach ( rest_get_server()->get_routes( 'mediashield/v1' ) as $route => $handlers ) {
			if ( false !== strpos( $route, '(?P<' ) ) {
				continue;
			}
			foreach ( $handlers as $handler ) {
				if ( ! empty( $handler['methods']['GET'] ) && isset( $handler['args']['per_page'] ) ) {
					$out[] = $route;
					break;
				}
			}
		}
		return $out;
	}

	public function test_bad_paging_values_never_fatal(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$routes = $this->paged_routes();
		$this->assertContains( '/mediashield/v1/analytics/milestones', $routes );
		$this->assertContains( '/mediashield/v1/tags', $routes );

		foreach ( $routes as $route ) {
			foreach ( array( array( 'per_page', 0 ), array( 'per_page', 'abc' ), array( 'per_page', -5 ), array( 'page', 0 ), array( 'page', -1 ) ) as $case ) {
				$request = new WP_REST_Request( 'GET', $route );
				$request->set_param( $case[0], $case[1] );
				try {
					$status = rest_do_request( $request )->get_status();
				} catch ( \Throwable $e ) {
					$this->fail( "$route {$case[0]}={$case[1]} threw " . get_class( $e ) );
				}
				$this->assertContains( $status, array( 200, 400 ), "$route {$case[0]}={$case[1]} answered $status" );
			}
		}
	}

	public function test_page_zero_returns_the_rows_it_counts(): void {
		global $wpdb;
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$video = self::factory()->post->create( array( 'post_type' => 'mediashield_video' ) );
		$user  = self::factory()->user->create();
		$wpdb->insert( $wpdb->prefix . 'ms_milestones', array( 'video_id' => $video, 'user_id' => $user, 'milestone_pct' => 25, 'reached_at' => current_time( 'mysql', true ) ) );

		$request = new WP_REST_Request( 'GET', '/mediashield/v1/analytics/milestones' );
		$request->set_param( 'page', 0 );
		$response = rest_do_request( $request );

		if ( 400 === $response->get_status() ) {
			$this->assertSame( 400, $response->get_status() );
			return;
		}
		$total = (int) ( $response->get_headers()['X-WP-Total'] ?? 0 );
		$this->assertGreaterThan( 0, $total );
		$this->assertNotEmpty( $response->get_data(), 'X-WP-Total is ' . $total . ' but no rows came back' );
	}
}
