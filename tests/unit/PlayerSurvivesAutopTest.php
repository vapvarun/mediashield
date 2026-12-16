<?php
/**
 * Regression test for Basecamp 10603368617 (1.4.6).
 *
 * @package MediaShield\Tests
 */

namespace MediaShield\Tests\Unit;

use MediaShield\Player\PlaylistRenderer;
use WP_UnitTestCase;

/**
 * A host that runs wpautop() after shortcodes (a LearnDash lesson, page
 * builders) must get the player markup back unchanged: wpautop wrapped the
 * canvas and fullscreen button in <p> and put a <br /> in the button, which
 * showed as a black strip under the video.
 */
class PlayerSurvivesAutopTest extends WP_UnitTestCase {

	/**
	 * Tags wpautop() adds that change the layout: any <br />, and any <p>
	 * that is not a direct child of a player (player.css takes that one's
	 * box away with display: contents).
	 */
	private function added_by_autop( string $html ): int {
		$doc = new \DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?><body>' . wpautop( $html ) . '</body>' );
		libxml_clear_errors();
		$xpath = new \DOMXPath( $doc );
		$bad   = $xpath->query( '//br | //p[not(parent::div[contains(concat(" ", normalize-space(@class), " "), " ms-protected-player ")])]' );
		return $bad->length - preg_match_all( '#<br\b|<p[\s>]#', $html );
	}

	private function video(): int {
		return self::factory()->post->create(
			array(
				'post_type'   => 'mediashield_video',
				'post_status' => 'publish',
				'meta_input'  => array(
					'_ms_platform'   => 'self',
					'_ms_source_url' => 'https://example.org/clip.mp4',
					'_ms_duration'   => 22,
				),
			)
		);
	}

	/**
	 * Fails on 1.4.5: a <br /> inside the fullscreen button.
	 */
	public function test_shortcode_player(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$this->assertSame( 0, $this->added_by_autop( do_shortcode( '[mediashield id="' . $this->video() . '"]' ) ) );
	}

	public function test_playlist(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
		$playlist = self::factory()->post->create( array( 'post_type' => 'mediashield_playlist', 'post_status' => 'publish' ) );
		global $wpdb;
		$wpdb->insert( $wpdb->prefix . 'ms_playlist_items', array( 'playlist_id' => $playlist, 'video_id' => $this->video(), 'sort_order' => 0 ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery

		$this->assertSame( 0, $this->added_by_autop( PlaylistRenderer::render( $playlist ) ) );
	}
}
