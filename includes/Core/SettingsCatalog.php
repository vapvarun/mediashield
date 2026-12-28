<?php
/**
 * Every setting an owner can change, in words: for the settings abilities.
 *
 * @package MediaShield\Core
 */

namespace MediaShield\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use MediaShield\Player\Protection;
use MediaShield\REST\SettingsController;
use WP_Error;
use WP_REST_Request;

/**
 * Names, help and limits of the settings, as the Settings screen
 * (src/admin/pages/Settings.js) shows them. Defaults and cleaning stay in
 * Settings::schema(), and saving in SettingsController: a value written here
 * goes through the same PUT /settings as the screen.
 *
 * @since 1.4.7
 */
final class SettingsCatalog {

	/**
	 * The parts of the Settings screen, in its order.
	 *
	 * @return array<string,string> Section => label.
	 */
	public static function sections(): array {
		return array(
			'protection'   => __( 'Protection', 'mediashield' ),
			'access'       => __( 'Who can watch', 'mediashield' ),
			'watermark'    => __( 'Watermark', 'mediashield' ),
			'player'       => __( 'Player', 'mediashield' ),
			'messages'     => __( 'Messages', 'mediashield' ),
			'ads'          => __( 'Video ads', 'mediashield' ),
			'uploads'      => __( 'Uploads', 'mediashield' ),
			'history'      => __( 'Watch history', 'mediashield' ),
			'integrations' => __( 'Lesson completion', 'mediashield' ),
		) + ( defined( 'MEDIASHIELD_PRO_VERSION' ) ? array( 'alerts' => __( 'Alerts and reports', 'mediashield' ) ) : array() );
	}

	/**
	 * Every setting by its ID. Types: boolean, integer, number, choice, choices
	 * (a list), text, color, url, email.
	 *
	 * @return array<string, array{section:string, type:string, label:string, description:string, default:mixed, choices?:array<string,string>, min?:int|float, max?:int|float, where?:string}>
	 */
	public static function fields(): array {
		$row = static fn( string $section, string $type, string $label, string $description = '', array $more = array() ): array => array(
			'section'     => $section,
			'type'        => $type,
			'label'       => $label,
			'description' => $description,
		) + $more;
		$to  = static fn( $min, $max ): array => array(
			'min' => $min,
			'max' => $max,
		);

		$fields = array(
			'ms_enabled'                     => $row( 'protection', 'boolean', __( 'Protect videos', 'mediashield' ), __( 'Off: every video plays with no MediaShield protection.', 'mediashield' ) ),
			'ms_default_protection'          => $row( 'protection', 'choice', __( 'Protection level', 'mediashield' ), __( 'The level a video uses unless it sets its own. Each level includes the one above it.', 'mediashield' ), array( 'choices' => array_map( static fn( $level ) => $level['label'], Protection::levels() ) ) ),
			'ms_block_right_click'           => $row( 'protection', 'boolean', __( 'Block right-click on every video', 'mediashield' ), __( 'Videos at Basic, Standard or Strict always block right-click. Turn this on to block it on videos set to None as well.', 'mediashield' ) ),
			'ms_block_keyboard'              => $row( 'protection', 'boolean', __( 'Block the save shortcut (Ctrl+S / Cmd+S)', 'mediashield' ), __( 'Stops Ctrl+S (Cmd+S on a Mac) from saving the page after the viewer clicks the player. Other shortcuts, such as View Source, still work.', 'mediashield' ) ),

			'ms_require_login'               => $row( 'access', 'boolean', __( 'Require login', 'mediashield' ), __( 'Only logged-in members can watch. Applies at every protection level. A video can also allow only one role.', 'mediashield' ) ),
			'ms_max_concurrent_streams'      => $row( 'access', 'integer', __( 'Streams at once per member', 'mediashield' ), __( 'How many videos one member can play at the same time, on any devices.', 'mediashield' ), array( 'min' => 1 ) ),
			'ms_allowed_domains'             => $row( 'access', 'text', __( 'Allowed domains', 'mediashield' ), __( 'Sites allowed to show your videos. One domain per line, or separated by commas. A full URL is fine too; only the domain is used. Leave empty to allow all.', 'mediashield' ) ),

			'ms_watermark_show_email'        => $row( 'watermark', 'boolean', __( 'Email address', 'mediashield' ), __( 'Email and IP address are personal data, so both start off. Turn one on only if your privacy policy says you show it. A site that set them keeps its choice.', 'mediashield' ) ),
			'ms_watermark_show_ip'           => $row( 'watermark', 'boolean', __( 'IP address', 'mediashield' ), __( 'Email and IP address are personal data, so both start off. Turn one on only if your privacy policy says you show it. A site that set them keeps its choice.', 'mediashield' ) ),
			'ms_watermark_opacity'           => $row( 'watermark', 'number', __( 'Opacity', 'mediashield' ), '', $to( 0, 1 ) ),
			'ms_watermark_color'             => $row( 'watermark', 'color', __( 'Watermark color', 'mediashield' ) ),
			'ms_watermark_swap_interval'     => $row( 'watermark', 'integer', __( 'Move the watermark every (seconds)', 'mediashield' ), __( 'Seconds between watermark position changes. Moving the watermark stops a viewer cropping it out, so lower is safer and higher is less distracting.', 'mediashield' ), array( 'min' => 1 ) ),
			'ms_watermark_edges_only'        => $row( 'watermark', 'boolean', __( 'Keep the watermark at the edges', 'mediashield' ), __( 'Keeps the watermark in the corners, off the center of the video.', 'mediashield' ) ),
			'ms_show_badge'                  => $row( 'watermark', 'boolean', __( 'Show MediaShield badge', 'mediashield' ), __( 'Off by default. Shows a small "Protected by MediaShield" label on the player, in your brand color, so viewers know the video is protected.', 'mediashield' ) ),

			'ms_player_speed_control'        => $row( 'player', 'boolean', __( 'Speed control', 'mediashield' ), __( 'Show playback speed selector (0.5x to 2x) on self-hosted and Bunny videos. Platform players (YouTube, Vimeo, Wistia) use their own speed controls.', 'mediashield' ) ),
			'ms_player_keyboard'             => $row( 'player', 'boolean', __( 'Keyboard shortcuts', 'mediashield' ), __( 'Shortcuts for play, seek, volume, mute and fullscreen after the viewer clicks the player.', 'mediashield' ) ),
			'ms_player_resume'               => $row( 'player', 'boolean', __( 'Resume playback', 'mediashield' ), __( 'Remember where the viewer left off and offer to resume on return.', 'mediashield' ) ),
			'ms_player_prevent_forward_seek' => $row( 'player', 'boolean', __( 'Prevent skipping ahead', 'mediashield' ), __( 'Stop viewers seeking past the furthest point they have watched. Rewinding stays allowed. Useful for course and compliance videos.', 'mediashield' ) ),
			'ms_player_sticky'               => $row( 'player', 'boolean', __( 'Sticky player', 'mediashield' ), __( 'Float the player in a corner when the viewer scrolls past it.', 'mediashield' ) ),
			'ms_player_endscreen'            => $row( 'player', 'boolean', __( 'End screen', 'mediashield' ), __( 'Show a call-to-action overlay when the video finishes.', 'mediashield' ) ),
			'ms_player_endscreen_text'       => $row( 'player', 'text', __( 'End screen message', 'mediashield' ) ),
			'ms_player_endscreen_url'        => $row( 'player', 'url', __( 'End screen button URL', 'mediashield' ) ),
			'ms_player_accent_color'         => $row( 'player', 'color', __( 'Brand color', 'mediashield' ), __( 'Used for the player\'s buttons, focus outlines and the current playlist item. Pick a color to use your own instead of your theme\'s.', 'mediashield' ) ),

			'ms_login_overlay_text'          => $row( 'messages', 'text', __( 'Login overlay text', 'mediashield' ), __( 'Message shown on the video overlay when login is required.', 'mediashield' ) ),
			'ms_login_button_text'           => $row( 'messages', 'text', __( 'Login button text', 'mediashield' ), __( 'Label for the login button on the video overlay.', 'mediashield' ) ),
			'ms_access_denied_text'          => $row( 'messages', 'text', __( 'Access denied text', 'mediashield' ), __( 'Message shown when a logged-in member does not have permission to view a video.', 'mediashield' ) ),
			'ms_access_denied_url'           => $row( 'messages', 'url', __( 'Membership page', 'mediashield' ), __( 'Where a logged-in member who may not watch a video can get access, such as your membership or pricing page. Leave empty to show no button. A course link from your LMS is used instead when there is one.', 'mediashield' ) ),
			'ms_access_denied_button_text'   => $row( 'messages', 'text', __( 'Membership button text', 'mediashield' ) ),
			/* translators: %s is typed as written; the site replaces it with the course name. */
			'ms_course_denied_text'          => $row( 'messages', 'text', __( 'Course access text', 'mediashield' ), __( 'Shown to a member who is not enrolled in the course a video belongs to, above a button to the course. %s is replaced by the course name.', 'mediashield' ) ),
			'ms_view_course_text'            => $row( 'messages', 'text', __( 'Course button text', 'mediashield' ) ),
			'ms_unavailable_text'            => $row( 'messages', 'text', __( 'Unavailable video text', 'mediashield' ), __( 'Shown when the video host says the video was removed or made private.', 'mediashield' ) ),
			'ms_devtools_title'              => $row( 'messages', 'text', __( 'Developer tools title (Strict)', 'mediashield' ), __( 'Shown on a Strict video that pauses because developer tools are open.', 'mediashield' ) ),
			'ms_devtools_message'            => $row( 'messages', 'text', __( 'Developer tools message (Strict)', 'mediashield' ) ),

			'ms_ads_enabled'                 => $row( 'ads', 'boolean', __( 'Enable in-video ads', 'mediashield' ), __( 'Master switch for ad breaks inside the player. Off means no ads play anywhere, no matter what is set below.', 'mediashield' ) ),
			'ms_ads_preroll'                 => $row( 'ads', 'boolean', __( 'Pre-roll', 'mediashield' ), __( 'Play one ad before the video starts.', 'mediashield' ) ),
			'ms_ads_midroll_count'           => $row( 'ads', 'integer', __( 'Mid-roll count', 'mediashield' ), __( 'Ad breaks spaced evenly across the middle of the video. 0 plays none.', 'mediashield' ), $to( 0, 10 ) ),
			'ms_ads_postroll'                => $row( 'ads', 'boolean', __( 'Post-roll', 'mediashield' ), __( 'Play one ad after the video ends.', 'mediashield' ) ),
			'ms_ads_require_full_view'       => $row( 'ads', 'boolean', __( 'Require full view', 'mediashield' ), __( 'Viewers must watch each ad in full. The Skip button never appears. Overrides the skip delay below.', 'mediashield' ) ),
			'ms_ads_skip_after'              => $row( 'ads', 'integer', __( 'Skip delay (seconds)', 'mediashield' ), __( 'Seconds before the Skip button unlocks on each ad, from 0 to 60. 0 means viewers can skip at once. An ad with its own skip delay in Ad Manager keeps it; an ad whose own delay is blank or 0 uses this value.', 'mediashield' ), $to( 0, 60 ) ),
			'ms_ads_show_markers'            => $row( 'ads', 'boolean', __( 'Show break markers', 'mediashield' ), __( 'Shows a marker on the seek bar for each upcoming ad break.', 'mediashield' ) ),

			'ms_session_retention_months'    => $row( 'history', 'integer', __( 'Keep watch history for (months)', 'mediashield' ), __( '0 keeps it forever, which is recommended. Watch history older than this is moved out of your reports every month. Views, completion rates and top videos stop counting it, and this cannot be undone from here.', 'mediashield' ), $to( 0, 120 ) ),

			'ms_learnomy_new_lesson_pct'     => $row( 'integrations', 'integer', __( 'Default for new protected video lessons (%)', 'mediashield' ), __( 'The share a new Learnomy lesson that plays a protected video starts with. It changes only lessons created from now on; each existing lesson keeps its own % in Learnomy. 0: MediaShield sets no starting %, and Learnomy uses its own.', 'mediashield' ), $to( 0, 100 ) ),
			'ms_lms_require_watch_pct'       => $row( 'integrations', 'integer', __( 'Require this % of the video watched before Complete', 'mediashield' ), __( '0 turns this off. With 80, the lesson\'s Complete button stays disabled with "Watch 80% to complete" until the member has watched 80% of the lesson video (time spent watching; skipping ahead does not count, and a part watched twice counts once). Site administrators are not held back.', 'mediashield' ), $to( 0, 100 ) ),
		);
		foreach ( Settings::schema() as $id => $entry ) {
			if ( isset( $fields[ $id ] ) ) {
				$fields[ $id ]['default'] = $entry['default'];
			}
		}

		/**
		 * Add settings to the settings abilities (MediaShield Pro adds its own here).
		 *
		 * The ID is the key GET and PUT /settings use.
		 *
		 * @since 1.4.7
		 *
		 * @param array $fields ID => section, type, label, description, default and, where they apply, choices, min, max and where.
		 */
		return (array) apply_filters( 'mediashield_settings_catalog', $fields );
	}

	/**
	 * The settings with their value, for a search in plain words, one section, or all.
	 *
	 * @param string $search  Words that must all be found.
	 * @param string $section Section key.
	 * @return array<int, array<string, mixed>>
	 */
	public static function read( string $search = '', string $section = '' ): array {
		$sections = self::sections();
		$values   = self::values();
		$words    = preg_split( '/\s+/', $search, -1, PREG_SPLIT_NO_EMPTY ) ?: array();
		$out      = array();
		foreach ( self::fields() as $id => $field ) {
			$text = str_replace( '_', ' ', $id ) . " {$id} {$field['label']} {$field['description']} {$sections[ $field['section'] ]}";
			if ( ( '' !== $section && $section !== $field['section'] ) || array_filter( $words, static fn( $word ) => false === mb_stripos( $text, $word ) ) ) {
				continue;
			}
			$choices = array();
			foreach ( $field['choices'] ?? array() as $value => $label ) {
				$choices[] = array(
					'value' => (string) $value,
					'label' => $label,
				);
			}
			$out[] = array(
				'id'          => $id,
				'label'       => $field['label'],
				'description' => $field['description'],
				'section'     => $field['section'],
				/* translators: %s: part of the Settings screen */
				'where'       => $field['where'] ?? sprintf( __( 'MediaShield > Settings > %s', 'mediashield' ), $sections[ $field['section'] ] ),
				'type'        => $field['type'],
				'value'       => self::cast( $field['type'], $values[ $id ] ?? $field['default'] ),
				'default'     => $field['default'],
				'choices'     => $choices,
			);
		}
		return $out;
	}

	/**
	 * Change settings, all or none.
	 *
	 * @param array<string,mixed> $settings Setting ID => new value; numbers and switches may come as text.
	 * @param bool                $dry_run  Only check and compare.
	 * @return array<int, array{id:string, old:mixed, new:mixed}>|WP_Error What changed.
	 */
	public static function update( array $settings, bool $dry_run = false ) {
		$fields = self::fields();
		$before = self::values();
		$new    = array();
		foreach ( $settings as $id => $value ) {
			if ( ! isset( $fields[ $id ] ) ) {
				/* translators: %s: setting ID */
				return self::wrong( sprintf( __( 'There is no setting "%s".', 'mediashield' ), $id ) );
			}
			$value = self::check( (string) $id, $fields[ $id ], $value );
			if ( is_wp_error( $value ) ) {
				return $value;
			}
			$old = self::cast( $fields[ $id ]['type'], $before[ $id ] ?? $fields[ $id ]['default'] );
			if ( $old !== $value ) {
				$new[ $id ] = $value;
			}
		}
		$refused = SettingsController::refused( $new );
		if ( $refused || ! $new ) {
			return $refused ?? array();
		}

		$after = $new;
		if ( ! $dry_run ) {
			$request = new WP_REST_Request( 'PUT', '/mediashield/v1/settings' );
			$request->set_header( 'Content-Type', 'application/json' );
			$request->set_body( (string) wp_json_encode( $new ) );
			$response = rest_do_request( $request );
			if ( $response->is_error() ) {
				return $response->as_error();
			}
			$after = self::values();
		}
		$changed = array();
		foreach ( $new as $id => $value ) {
			$changed[] = array(
				'id'  => (string) $id,
				'old' => self::cast( $fields[ $id ]['type'], $before[ $id ] ?? $fields[ $id ]['default'] ),
				'new' => self::cast( $fields[ $id ]['type'], $after[ $id ] ?? $value ),
			);
		}
		return $changed;
	}

	/**
	 * The JSON Schema type of a setting's value.
	 *
	 * @param array $field Row of fields().
	 * @return array<string,mixed>
	 */
	public static function json_type( array $field ): array {
		$limits = array_filter(
			array(
				'minimum' => $field['min'] ?? null,
				'maximum' => $field['max'] ?? null,
			),
			static fn( $limit ) => null !== $limit
		);
		return match ( $field['type'] ) {
			'boolean', 'integer', 'number' => array( 'type' => $field['type'] ) + $limits,
			'choice'  => array(
				'type' => 'string',
				'enum' => array_map( 'strval', array_keys( $field['choices'] ) ),
			),
			'choices' => array(
				'type'  => 'array',
				'items' => array( 'type' => 'string' ),
			),
			default   => array( 'type' => 'string' ),
		};
	}

	/**
	 * Every stored value, as GET /settings gives it.
	 */
	private static function values(): array {
		return (array) ( new SettingsController() )->get_settings( new WP_REST_Request() )->get_data();
	}

	/**
	 * A stored value in its setting's type.
	 *
	 * @param string $type  Setting type.
	 * @param mixed  $value Value.
	 * @return mixed
	 */
	private static function cast( string $type, $value ) {
		return match ( $type ) {
			'boolean' => (bool) $value,
			'integer' => (int) $value,
			'number'  => (float) $value,
			'choices' => array_map( 'strval', array_values( (array) $value ) ),
			default   => (string) $value,
		};
	}

	/**
	 * A new value, cleaned to its setting's type, or why it cannot be used.
	 *
	 * @param string $id    Setting ID.
	 * @param array  $field Row of fields().
	 * @param mixed  $value New value.
	 * @return mixed|WP_Error
	 */
	private static function check( string $id, array $field, $value ) {
		$min = $field['min'] ?? null;
		$max = $field['max'] ?? null;
		switch ( $field['type'] ) {
			case 'boolean':
				return rest_is_boolean( $value ) ? rest_sanitize_boolean( $value )
					/* translators: %s: setting ID */
					: self::wrong( sprintf( __( '%s must be true or false.', 'mediashield' ), $id ) );
			case 'integer':
			case 'number':
				if ( ! ( 'integer' === $field['type'] ? rest_is_integer( $value ) : is_numeric( $value ) ) || ( null !== $min && $value < $min ) || ( null !== $max && $value > $max ) ) {
					return self::wrong(
						null === $max
							/* translators: 1: setting ID, 2: lowest number */
							? sprintf( __( '%1$s must be a number, %2$s or more.', 'mediashield' ), $id, $min )
							/* translators: 1: setting ID, 2: lowest number, 3: highest number */
							: sprintf( __( '%1$s must be a number from %2$s to %3$s.', 'mediashield' ), $id, $min, $max )
					);
				}
				return self::cast( $field['type'], $value );
			case 'choice':
			case 'choices':
				$picked = 'choice' === $field['type'] ? array( $value ) : ( is_array( $value ) ? $value : wp_parse_list( $value ) );
				foreach ( $picked as $one ) {
					if ( ! is_scalar( $one ) || ! isset( $field['choices'][ (string) $one ] ) ) {
						/* translators: 1: setting ID, 2: list of values */
						return self::wrong( sprintf( __( '%1$s must be one of: %2$s.', 'mediashield' ), $id, implode( ', ', array_keys( $field['choices'] ) ) ) );
					}
				}
				return self::cast( $field['type'], 'choice' === $field['type'] ? $value : array_unique( $picked ) );
		}

		$value = is_scalar( $value ) ? trim( sanitize_textarea_field( (string) $value ) ) : null;
		$valid = null !== $value && ( '' === $value ? 'color' !== $field['type'] || '' === $field['default'] : match ( $field['type'] ) {
			'color' => (bool) sanitize_hex_color( $value ),
			'url'   => '' !== esc_url_raw( $value ),
			'email' => (bool) is_email( $value ),
			default => true,
		} );
		if ( ! $valid ) {
			/* translators: 1: setting ID, 2: kind of value, such as url or color */
			return self::wrong( sprintf( __( '%1$s is not a valid %2$s.', 'mediashield' ), $id, $field['type'] ) );
		}
		return 'color' === $field['type'] ? strtolower( $value ) : $value;
	}

	/**
	 * A refusal: nothing was changed.
	 *
	 * @param string $message Why.
	 */
	private static function wrong( string $message ): WP_Error {
		return new WP_Error( 'mediashield_setting_refused', $message . ' ' . __( 'Nothing was saved.', 'mediashield' ), array( 'status' => 400 ) );
	}
}
