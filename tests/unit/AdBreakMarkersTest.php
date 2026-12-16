<?php
/**
 * Regression test for Basecamp 10502007194 (1.4.3).
 *
 * @package MediaShield\Tests
 */

namespace MediaShield\Tests\Unit;

use MediaShield\Integrations\AdManagerBridge;
use WP_UnitTestCase;

/**
 * The ad engine gets real booleans, so "Show Break Markers" off hides the ruler.
 */
class AdBreakMarkersTest extends WP_UnitTestCase {

	/**
	 * Fails on 1.4.2: wp_localize_script sent showMarkers as "", and the
	 * engine's `showMarkers === false` never matched.
	 */
	public function test_markers_off_reaches_the_engine_as_false(): void {
		if ( ! wp_script_is( 'mediashield-ad-breaks', 'registered' ) ) {
			wp_register_script( 'mediashield-ad-breaks', 'ad-breaks.js', array(), '1', true );
		}
		update_option( 'ms_ads_show_markers', 0 );
		update_option( 'ms_ads_require_full_view', 1 );

		( new AdManagerBridge() )->localize_tracking();

		$printed = (string) wp_scripts()->get_data( 'mediashield-ad-breaks', 'data' ) . implode( "\n", (array) wp_scripts()->get_data( 'mediashield-ad-breaks', 'before' ) );
		$this->assertStringContainsString( '"showMarkers":false', $printed );
		$this->assertStringContainsString( '"requireFullView":true', $printed );
	}

	/**
	 * Build a break from a creative row, as the bridge would.
	 *
	 * @param array $ad Creative row.
	 * @return array|null
	 */
	private function to_break( array $ad ) {
		$bridge = new AdManagerBridge();
		$method = new \ReflectionMethod( $bridge, 'to_break' );

		return $method->invoke( $bridge, 'pre', 0, $ad );
	}

	/**
	 * WB Ad Manager 3.2.0 refuses the impression claim without the ad's view
	 * key, so the break must carry the row's `k` through to the engine.
	 */
	public function test_break_carries_the_view_key(): void {
		$break = $this->to_break(
			array(
				'id'        => 7,
				'video_url' => 'https://example.test/ad.mp4',
				'click_url' => '',
				'k'         => 'abc123',
			)
		);

		$this->assertSame( 'abc123', $break['k'] );
		$this->assertSame( 7, $break['adId'] );
	}

	/**
	 * Rows from WB Ad Manager before 3.2.0 have no key: the break gets an
	 * empty one, which the engine does not send.
	 */
	public function test_break_without_a_view_key_is_empty_not_an_error(): void {
		$break = $this->to_break(
			array(
				'id'        => 7,
				'video_url' => 'https://example.test/ad.mp4',
				'click_url' => '',
			)
		);

		$this->assertSame( '', $break['k'] );
	}
}
