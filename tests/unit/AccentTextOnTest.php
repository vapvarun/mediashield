<?php
/**
 * Button text on the player's accent reads (Basecamp 10545260730, 1.4.5).
 *
 * @package MediaShield\Tests
 */

namespace MediaShield\Tests\Unit;

use MediaShield\Core\Assets;
use WP_UnitTestCase;

/**
 * An owner accent gets the text colour that contrasts with it.
 */
class AccentTextOnTest extends WP_UnitTestCase {

	/**
	 * White on a light orange was 2.4:1 before 1.4.5.
	 */
	public function test_light_fills_get_black_and_dark_fills_get_white(): void {
		$this->assertSame( '#000000', Assets::text_on( '#F5821F' ) );
		$this->assertSame( '#000000', Assets::text_on( '#ff6b6b' ) );
		$this->assertSame( '#000000', Assets::text_on( '#ff0' ) );
		$this->assertSame( '#ffffff', Assets::text_on( '#c92a2b' ) );
		$this->assertSame( '#ffffff', Assets::text_on( '#2271b1' ) );
		$this->assertSame( '#ffffff', Assets::text_on( '#000' ) );
	}
}
