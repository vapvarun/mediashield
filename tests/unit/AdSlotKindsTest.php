<?php
/**
 * Regression test for Basecamp 10594957007 (1.4.6, with WB Ad Manager Pro 3.2.1).
 *
 * @package MediaShield\Tests
 */

namespace MediaShield\Tests\Unit;

use MediaShield\Integrations\AdManagerBridge;
use WBAM_Pro\Modules\AdTypes\Video_Ad_Resolver;
use WP_UnitTestCase;

require_once dirname( __DIR__ ) . '/stubs/wbam-video-ad-resolver.php';

/**
 * A pre-roll-only ad plays only as the pre-roll, a mid-roll-only ad only in
 * a mid-roll break, and a break nothing may fill is skipped without moving
 * the later breaks.
 */
class AdSlotKindsTest extends WP_UnitTestCase {

	public function tear_down(): void {
		Video_Ad_Resolver::$ads   = array();
		Video_Ad_Resolver::$asked = null;
		parent::tear_down();
	}

	private function ad( int $id, string $slot ): array {
		return array(
			'id'         => $id,
			'label'      => "Ad $id",
			'video_url'  => "https://example.com/$id.mp4",
			'click_url'  => '',
			'skip_after' => 0,
			'slot'       => $slot,
		);
	}

	private function breaks(): array {
		update_option( 'ms_ads_enabled', 1 );
		update_option( 'ms_ads_preroll', 1 );
		update_option( 'ms_ads_midroll_count', 2 );
		return ( new AdManagerBridge() )->supply_breaks( array(), 1, 600 );
	}

	/**
	 * Fails on 1.4.5: the bridge asked for a count, so the 60s mid-roll ad
	 * was placed in the pre-roll slot.
	 */
	public function test_each_ad_plays_in_its_own_kind_of_break(): void {
		Video_Ad_Resolver::$ads = array( $this->ad( 60, 'mid' ), $this->ad( 30, 'pre' ) );

		$breaks = $this->breaks();

		$this->assertSame( array( 'pre', 'mid', 'mid' ), Video_Ad_Resolver::$asked );
		$this->assertSame( array( 'pre' => array( 30 ), 'mid' => array( 60, 60 ) ), $this->by_type( $breaks ) );
	}

	public function test_an_unfilled_pre_roll_keeps_the_mid_rolls(): void {
		Video_Ad_Resolver::$ads = array( $this->ad( 60, 'mid' ) );

		$this->assertSame( array( 'mid' => array( 60, 60 ) ), $this->by_type( $this->breaks() ) );
	}

	/**
	 * Fails on 1.4.5: the site plan hard-coded post-roll off, so a site switch could not turn it on.
	 */
	public function test_site_post_roll_switch_asks_for_a_post_roll(): void {
		Video_Ad_Resolver::$ads = array( $this->ad( 30, 'pre' ) );
		update_option( 'ms_ads_postroll', 1 );

		$this->breaks();

		$this->assertSame( array( 'pre', 'mid', 'mid', 'post' ), Video_Ad_Resolver::$asked );
		delete_option( 'ms_ads_postroll' );
		$this->breaks();
		$this->assertSame( array( 'pre', 'mid', 'mid' ), Video_Ad_Resolver::$asked, 'Off by default, as before' );
	}

	private function by_type( array $breaks ): array {
		$out = array();
		foreach ( $breaks as $b ) {
			$out[ $b['type'] ][] = $b['adId'];
		}
		return $out;
	}
}
