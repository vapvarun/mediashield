<?php
/**
 * Regression test for Basecamp 10649702355 (1.4.7).
 *
 * @package MediaShield\Tests
 */

namespace MediaShield\Tests\Unit;

use WP_UnitTestCase;

/**
 * On a phone the quality menu opens in two columns, like the speed menu: one
 * column showed three choices and hid the best ones.
 */
class PhonePlayerMenuCssTest extends WP_UnitTestCase {

	public function test_the_quality_menu_opens_in_two_columns(): void {
		$css = (string) file_get_contents( dirname( __DIR__, 2 ) . '/assets/css/player.css' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents

		$this->assertMatchesRegularExpression(
			'/\.ms-controls \.ms-menu-control\.is-open \.ms-menu-control__menu\s*\{\s*display:\s*grid;\s*grid-template-columns:\s*1fr 1fr;/',
			$css
		);
	}
}
