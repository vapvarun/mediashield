<?php
/**
 * Plain text from a stored WordPress string.
 *
 * @package MediaShield\Support
 */

namespace MediaShield\Support;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The one decode rule for names and titles shown "as written".
 */
class Text {

	/**
	 * A stored title or name as plain text, for React, CSV, email and the watermark.
	 *
	 * WordPress stores "Tom & Jerry" as "Tom &amp; Jerry" and texturizes titles
	 * to numeric entities ("Lesson 3 &#8211; Intro"). wp_specialchars_decode()
	 * leaves numeric entities alone, so they showed raw (Basecamp 10499835721).
	 * The result is text: escape it for its output context as usual.
	 *
	 * @param string $value Stored value.
	 * @return string
	 */
	public static function plain( string $value ): string {
		return html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
	}

	/**
	 * The name shown for a viewer on every MediaShield and MediaShield Pro
	 * screen and export: their display name, "Deleted member" once the account
	 * is gone (their history stays), or "Guest" for a logged-out viewer. One
	 * rule, so no two screens disagree (Basecamp 10611723293).
	 *
	 * @param int         $user_id      Viewer id; 0 for a guest.
	 * @param string|null $display_name The users table name, null when the account is gone.
	 * @return string Plain text.
	 */
	public static function viewer_name( int $user_id, ?string $display_name ): string {
		if ( null !== $display_name ) {
			return sanitize_text_field( self::plain( $display_name ) );
		}
		return $user_id > 0 ? __( 'Deleted member', 'mediashield' ) : __( 'Guest', 'mediashield' );
	}
}
