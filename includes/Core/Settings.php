<?php
/**
 * Single source of truth for free-plugin settings: schema, defaults, types,
 * and the frontend payload emitted to JS.
 *
 * Owners must add new options here — Activator seeds, SettingsController
 * casts/saves, and Assets emits to the frontend all derive from this class.
 *
 * @package MediaShield\Core
 */

namespace MediaShield\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Settings {

	/**
	 * The protection levels, weakest first: the site default
	 * (`ms_default_protection`) and every video's own level are one of these.
	 */
	public const PROTECTION_LEVELS = array( 'none', 'basic', 'standard', 'strict' );

	/**
	 * Schema for every free-plugin option.
	 *
	 * Each entry: `array( 'type' => <scalar>, 'default' => <value>, 'validate' => ?callable, 'upgrade_default' => ?<value> )`.
	 *
	 * `upgrade_default` is the value a site that updates from an older version
	 * starts with when the setting is new to it (seed_defaults()); a Closure is
	 * called for it, to start from what the site stored.
	 *
	 * Translatable defaults must be returned from a method (not a const) so the
	 * text domain is loaded before the strings are read.
	 *
	 * `validate` runs AFTER type-casting in {@see self::sanitize()}. It must
	 * return the (possibly clamped/normalised) value to save, or `null` to
	 * reject — `Settings::sanitize()` propagates the null up and the REST
	 * controller skips the update so the existing value sticks.
	 *
	 * @return array<string, array{type: string, default: mixed, validate?: callable}>
	 */
	public static function schema(): array {
		// Validator helpers — declared inline so the schema entries read as a
		// single decision table.
		$enum         = static fn( array $allowed ) => static function ( $value ) use ( $allowed ) {
			return in_array( $value, $allowed, true ) ? $value : null;
		};
		$hex_color    = static function ( $value ) {
			return preg_match( '/^#([A-Fa-f0-9]{3}|[A-Fa-f0-9]{6})$/', (string) $value )
				? strtolower( (string) $value )
				: null;
		};
		$clamp        = static fn( float $min, float $max ) => static function ( $value ) use ( $min, $max ) {
			$num = is_numeric( $value ) ? (float) $value : $min;
			return max( $min, min( $max, $num ) );
		};
		$min_int      = static fn( int $min ) => static function ( $value ) use ( $min ) {
			$num = is_numeric( $value ) ? (int) $value : $min;
			return max( $min, $num );
		};
		$url_or_empty = static function ( $value ) {
			$value = trim( (string) $value );
			if ( '' === $value ) {
				return '';
			}
			$clean = esc_url_raw( $value );
			return '' !== $clean ? $clean : null;
		};

		return array(
			// Core.
			'ms_enabled'                 => array(
				'type'    => 'boolean',
				'default' => true,
			),
			'ms_default_protection'      => array(
				'type'     => 'string',
				'default'  => 'standard',
				'validate' => $enum( self::PROTECTION_LEVELS ),
			),
			'ms_require_login'           => array(
				'type'    => 'boolean',
				'default' => true,
			),

			// Watermark.
			'ms_watermark_opacity'       => array(
				'type'     => 'float',
				'default'  => 0.5,
				'validate' => $clamp( 0.0, 1.0 ),
			),
			'ms_watermark_color'         => array(
				'type'     => 'string',
				'default'  => '#ffffff',
				'validate' => $hex_color,
			),
			'ms_watermark_swap_interval' => array(
				'type'     => 'integer',
				'default'  => 30,
				'validate' => $min_int( 1 ),
			),
			// The viewer's email address in the watermark. Off on a new install:
			// an email on screen ends up in screen recordings and shared
			// screens. A site that updates from before 1.4.4 keeps showing it,
			// as it always did (`upgrade_default`, seed_defaults()), until the
			// owner turns it off (Basecamp 10545260667).
			'ms_watermark_show_email'    => array(
				'type'            => 'boolean',
				'default'         => false,
				'upgrade_default' => true,
			),
			// The viewer's IP address in the watermark. Off by default: an IP
			// is personal data (GDPR), so showing it is the owner's choice,
			// made next to a privacy note (Basecamp 10530930695).
			'ms_watermark_show_ip'       => array(
				'type'    => 'boolean',
				'default' => false,
			),
			// Off by default so existing sites keep the centre position.
			'ms_watermark_edges_only'    => array(
				'type'    => 'boolean',
				'default' => false,
			),

			// Access.
			'ms_allowed_domains'         => array(
				'type'    => 'string',
				'default' => '',
			),
			'ms_max_concurrent_streams'  => array(
				'type'     => 'integer',
				'default'  => 2,
				'validate' => $min_int( 1 ),
			),

			// Analytics retention.
			//
			// Months of watch-session history to keep in the live table before
			// moving rows to the archive. 0 = keep everything, and that is the
			// default ON PURPOSE.
			//
			// It used to archive at 24 months unconditionally, into a table no
			// read path queries - so at month 25 every report silently lost its
			// history with nothing in the UI to say data had moved
			// (BC#10217642180). An owner who never chose a retention policy
			// should not silently lose analytics; one who does choose gets told
			// what it means before the first move.
			'ms_session_retention_months' => array(
				'type'     => 'integer',
				'default'  => 0,
				'validate' => static function ( $v ) {
					return max( 0, min( 120, (int) $v ) );
				},
			),

			// LMS: share of a lesson's protected video a member must watch
			// before the LMS lets them complete the lesson. 0 = off (default),
			// so nothing changes for a site that has not chosen a share.
			// Enforced server-side for Learnomy (Integrations\Learnomy) and
			// LearnDash (Pro LearnDashAdapter).
			'ms_lms_require_watch_pct'   => array(
				'type'     => 'integer',
				'default'  => 0,
				'validate' => static function ( $v ) {
					return max( 0, min( 100, (int) $v ) );
				},
			),
			// Where a new Learnomy protected video lesson starts its "watch %"
			// (answers learnomy_protected_video_default_watch_pct). 80 on a new
			// install, as the Lesson completion card says; a site that updates
			// starts from its Require X% watched, which is also what Learnomy's
			// one-time move copies onto existing lessons (Basecamp 10545260590).
			'ms_learnomy_new_lesson_pct' => array(
				'type'            => 'integer',
				'default'         => 80,
				'upgrade_default' => static fn() => (int) get_option( 'ms_lms_require_watch_pct', 0 ),
				'validate'        => static function ( $v ) {
					return max( 0, min( 100, (int) $v ) );
				},
			),

			// Badge. Off for new installs: a vendor credit on the owner's paid
			// video is the owner's call (wordpress.org guideline 10, credits on
			// the public site are opt-in). seed_defaults() only adds missing
			// rows, so a site that already has the option keeps its choice
			// (Basecamp 10530931001).
			'ms_show_badge'              => array(
				'type'    => 'boolean',
				'default' => false,
			),

			// Login & access messages.
			// Defaults are plain strings, not __(): schema() is read by
			// seed_defaults() on plugins_loaded (before init), and calling __()
			// there triggers the WP 6.7+ "translation loaded too early" notice.
			// These are admin-editable message defaults (a seeded translation would
			// freeze the locale at activation time anyway), so literals are correct.
			'ms_login_overlay_text'      => array(
				'type'    => 'string',
				'default' => 'Please log in to watch this video',
			),
			'ms_login_button_text'       => array(
				'type'            => 'string',
				'default'         => 'Log in',
				// "Log in", as WordPress and My Videos write it (UX test
				// MSUX-33). A site still storing the old default is not
				// a custom text (message()).
				'former_defaults' => array( 'Log In' ),
			),
			'ms_access_denied_text'      => array(
				'type'    => 'string',
				'default' => 'You do not have access to this video',
			),
			// Shown to a member refused a course video, with %s as the course
			// name, above a button to the course (Basecamp 10530930631).
			'ms_course_denied_text'      => array(
				'type'    => 'string',
				'default' => 'This video is part of %s. Enroll to watch it.',
			),
			'ms_view_course_text'        => array(
				'type'    => 'string',
				'default' => 'View course',
			),
			// A video its host removed or made private.
			'ms_unavailable_text'        => array(
				'type'    => 'string',
				'default' => 'This video is unavailable.',
			),
			// Where a logged-in member who may not watch a video can get access:
			// the owner's membership or pricing page. Empty = no button
			// (Basecamp 10545260568). A course link from an LMS wins.
			'ms_access_denied_url'       => array(
				'type'     => 'string',
				'default'  => '',
				'validate' => $url_or_empty,
			),
			'ms_access_denied_button_text' => array(
				'type'    => 'string',
				'default' => 'See membership options',
			),

			// Player controls.
			'ms_player_speed_control'    => array(
				'type'    => 'boolean',
				'default' => true,
			),
			'ms_player_prevent_forward_seek' => array(
				'type'    => 'boolean',
				'default' => false,
			),
			'ms_player_sticky'           => array(
				'type'    => 'boolean',
				'default' => false,
			),
			'ms_player_keyboard'         => array(
				'type'    => 'boolean',
				'default' => true,
			),
			'ms_player_resume'           => array(
				'type'    => 'boolean',
				'default' => true,
			),
			'ms_player_endscreen'        => array(
				'type'    => 'boolean',
				'default' => false,
			),
			// Empty = follow the theme's primary colour (the stylesheet default).
			'ms_player_accent_color'     => array(
				'type'     => 'string',
				'default'  => '',
				'validate' => static fn( $value ) => '' === trim( (string) $value ) ? '' : $hex_color( $value ),
			),
			'ms_player_endscreen_text'   => array(
				'type'    => 'string',
				'default' => '',
			),
			'ms_player_endscreen_url'    => array(
				'type'     => 'string',
				'default'  => '',
				'validate' => $url_or_empty,
			),

			// In-video ads (pre / mid / post-roll engine + WB Ad Manager bridge).
			// These give the site owner plugin-level control over how sponsor
			// ads run inside protected videos without touching any ad plugin.
			'ms_ads_enabled'             => array(
				'type'    => 'boolean',
				'default' => true,
			),
			// Mandatory viewing: when on, the Skip button never appears and the
			// viewer must watch each ad in full before the lesson continues
			// (CLE / compliance use case). Overrides the per-ad skip delay.
			'ms_ads_require_full_view'   => array(
				'type'    => 'boolean',
				'default' => false,
			),
			// Seconds before the Skip button unlocks (only when full-view is
			// off). 0 = skippable immediately. Clamped 0-60.
			'ms_ads_skip_after'          => array(
				'type'     => 'integer',
				'default'  => 5,
				'validate' => static function ( $v ) {
					return max( 0, min( 60, (int) $v ) );
				},
			),
			// Play a pre-roll before the video starts.
			'ms_ads_preroll'             => array(
				'type'    => 'boolean',
				'default' => true,
			),
			// Play a post-roll after the video ends (1.4.6; off keeps the old behaviour).
			'ms_ads_postroll'            => array(
				'type'    => 'boolean',
				'default' => false,
			),
			// How many mid-rolls to space across the video (0 disables). Clamped 0-10.
			'ms_ads_midroll_count'       => array(
				'type'     => 'integer',
				'default'  => 3,
				'validate' => static function ( $v ) {
					return max( 0, min( 10, (int) $v ) );
				},
			),
			// Show the ad-break marker ruler under the player.
			'ms_ads_show_markers'        => array(
				'type'    => 'boolean',
				'default' => true,
			),

			// Protection controls (right-click, keyboard, devtools).
			'ms_block_right_click'       => array(
				'type'    => 'boolean',
				'default' => true,
			),
			'ms_block_keyboard'          => array(
				'type'    => 'boolean',
				'default' => false,
			),
			'ms_hide_source'             => array(
				'type'    => 'boolean',
				'default' => true,
			),
			'ms_detect_devtools'         => array(
				'type'    => 'boolean',
				'default' => true,
			),
			'ms_pause_on_devtools'       => array(
				'type'    => 'boolean',
				'default' => false,
			),
			// Plain-string defaults (see the login-message note above re: __() and
			// the early-translation notice).
			'ms_devtools_title'          => array(
				'type'    => 'string',
				'default' => 'Developer Tools Detected',
			),
			'ms_devtools_message'        => array(
				'type'    => 'string',
				'default' => 'Please close developer tools to continue watching this video.',
			),
		);
	}

	/**
	 * Map of option name → scalar type.
	 *
	 * @return array<string, string>
	 */
	public static function types(): array {
		return array_map( static fn( array $entry ): string => $entry['type'], self::schema() );
	}

	/**
	 * Map of option name → default value.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults(): array {
		return array_map( static fn( array $entry ): mixed => $entry['default'], self::schema() );
	}

	/**
	 * Get a single setting, falling back to the schema default.
	 *
	 * Always returns the correctly-typed value — callers can stop casting at call sites.
	 *
	 * @param string $key Option name.
	 * @return mixed Typed setting value, or null if the key is unknown.
	 */
	public static function get( string $key ): mixed {
		$schema = self::schema();
		if ( ! isset( $schema[ $key ] ) ) {
			return null;
		}

		$entry = $schema[ $key ];
		$value = get_option( $key, $entry['default'] );

		return self::cast( $value, $entry['type'] );
	}

	/**
	 * Get all settings as a typed map, applying defaults for any missing options.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_all(): array {
		$out = array();
		foreach ( self::schema() as $key => $entry ) {
			$out[ $key ] = self::cast( get_option( $key, $entry['default'] ), $entry['type'] );
		}
		return $out;
	}

	/**
	 * Seed defaults for every option that does not yet exist. Idempotent — safe
	 * to call on every activation.
	 *
	 * A site that already ran MediaShield is updating, not installing: a
	 * setting new to it that declares `upgrade_default` starts at that value,
	 * so an update never changes what the site did before. The caller decides
	 * which, once, before anything is seeded (Migrator::run(), Activator),
	 * because the version option is written by the first seeding run.
	 *
	 * A false default is stored as '0': WordPress does not store an
	 * add_option() of false, so the row stayed missing and the next seeding
	 * run read the site as one updating and stored the upgrade_default
	 * instead (a fresh install got the watermark email on).
	 *
	 * @param bool|null $updating True for a site that ran MediaShield before; null reads ms_db_version.
	 */
	public static function seed_defaults( ?bool $updating = null ): void {
		if ( null === $updating ) {
			$updating = (int) get_option( 'ms_db_version', 0 ) > 0;
		}
		foreach ( self::schema() as $key => $entry ) {
			if ( false === get_option( $key, false ) ) {
				$value = $updating && array_key_exists( 'upgrade_default', $entry ) ? $entry['upgrade_default'] : $entry['default'];
				// An upgrade_default may be worked out from what the site stored.
				if ( $value instanceof \Closure ) {
					$value = $value();
				}
				add_option( $key, false === $value ? '0' : $value );
			}
		}
	}

	/**
	 * Cast a stored value to its declared scalar type.
	 *
	 * @param mixed  $value Raw value from get_option().
	 * @param string $type  One of: boolean, integer, float, string.
	 */
	private static function cast( mixed $value, string $type ): mixed {
		return match ( $type ) {
			'boolean' => (bool) $value,
			'integer' => (int) $value,
			'float'   => (float) $value,
			default   => (string) ( $value ?? '' ),
		};
	}

	/**
	 * Sanitize an incoming value for a known setting key.
	 *
	 * Pipeline:
	 *   1. Reject unknown keys (return `null`).
	 *   2. Type-cast (boolean/integer/float/string with sanitize_textarea_field).
	 *   3. Apply the per-field `validate` callable from the schema, if any.
	 *      The validator must return the (possibly clamped/normalised) value
	 *      or `null` to reject.
	 *
	 * `null` propagates up: `SettingsController::update_settings()` skips
	 * `update_option()` for `null` values, so the existing stored value sticks.
	 *
	 * @param string $key   Option name.
	 * @param mixed  $value Raw value from a REST request.
	 * @return mixed|null Sanitized value, or null if the key is unknown or the input is invalid.
	 */
	public static function sanitize( string $key, mixed $value ): mixed {
		$schema = self::schema();
		if ( ! isset( $schema[ $key ] ) ) {
			return null;
		}

		$entry = $schema[ $key ];
		// A number setting refuses text: (float) 'abc' is 0, an invisible watermark.
		if ( in_array( $entry['type'], array( 'integer', 'float' ), true ) && ! is_numeric( $value ) ) {
			return null;
		}
		// A whole-number setting refuses 1.5 instead of saving 1.
		if ( 'integer' === $entry['type'] && (float) $value !== (float) (int) $value ) {
			return null;
		}
		$sanitized = match ( $entry['type'] ) {
			'boolean' => (bool) $value,
			'integer' => (int) $value,
			'float'   => (float) $value,
			default   => sanitize_textarea_field( (string) $value ),
		};

		if ( isset( $entry['validate'] ) && is_callable( $entry['validate'] ) ) {
			$validated = ( $entry['validate'] )( $sanitized );
			if ( null === $validated ) {
				return null;
			}
			return $validated;
		}

		return $sanitized;
	}

	/**
	 * An owner-editable message, translated while it is still the default.
	 *
	 * The defaults are seeded as English literals (see schema()), so a site
	 * in another language showed English until the owner retyped each one.
	 * A value the owner has changed is theirs and is returned untouched.
	 *
	 * @param string $key        Option key.
	 * @param string $translated The schema default, already translated.
	 * @return string
	 */
	public static function message( string $key, string $translated ): string {
		$value = (string) self::get( $key );
		$entry = self::schema()[ $key ] ?? array();

		// The default (or a default an earlier version stored) shows translated.
		$defaults = array_merge( array( $entry['default'] ?? null ), $entry['former_defaults'] ?? array() );
		return in_array( $value, $defaults, true ) ? $translated : $value;
	}

	/**
	 * Build the frontend config payload exposed to JS as `mediashieldConfig`.
	 *
	 * Carries only the keys the frontend actually needs (player options, badge
	 * toggle, login/access messages, devtools strings). Pro can extend via
	 * the `mediashield_frontend_config` filter.
	 *
	 * @return array<string, mixed>
	 */
	public static function frontend_config(): array {
		$user = wp_get_current_user();

		$config = array(
			'restUrl'    => rest_url( 'mediashield/v1/' ),
			'nonce'      => wp_create_nonce( 'wp_rest' ),
			'isLoggedIn' => is_user_logged_in(),
			'userId'     => $user->ID,
			'loginUrl'   => wp_login_url( get_permalink() ),
			// The login gate the client applies before it will call
			// /session/start. Without this key the wrapper fell back to
			// gating on `isLoggedIn` alone, so turning the setting OFF
			// changed nothing for a guest: the player showed the login
			// overlay and returned before the permissive server decision
			// was ever reached. The setting was inert for exactly the case
			// it exists to serve - a public marketing video with analytics.
			'requireLogin' => (bool) self::get( 'ms_require_login' ),
			'interval'   => 30000,
			'player'     => array(
				'speedControl'  => self::get( 'ms_player_speed_control' ),
				'preventForwardSeek' => self::get( 'ms_player_prevent_forward_seek' ),
				'keyboard'      => self::get( 'ms_player_keyboard' ),
				'resume'        => self::get( 'ms_player_resume' ),
				'sticky'        => self::get( 'ms_player_sticky' ),
				'endscreen'     => self::get( 'ms_player_endscreen' ),
				'endscreenText' => self::get( 'ms_player_endscreen_text' ),
				'endscreenUrl'  => self::get( 'ms_player_endscreen_url' ),
			),
			// Every string the player shows a viewer. The player scripts are
			// plain scripts with no wp.i18n, so this is the one place their
			// text is translated; each key has an English fallback in the JS
			// for a page cached before the key existed.
			'messages'   => array(
				'loginOverlay'    => self::message( 'ms_login_overlay_text', __( 'Please log in to watch this video', 'mediashield' ) ),
				'loginButton'     => self::message( 'ms_login_button_text', __( 'Log in', 'mediashield' ) ),
				'accessDenied'    => self::message( 'ms_access_denied_text', __( 'You do not have access to this video', 'mediashield' ) ),
				'unavailable'     => self::message( 'ms_unavailable_text', __( 'This video is unavailable.', 'mediashield' ) ),
				'viewCourse'      => self::message( 'ms_view_course_text', __( 'View course', 'mediashield' ) ),
				// The second line of each state (Basecamp 10545260568).
				'loginSub'        => __( 'Already a member? Log in to continue.', 'mediashield' ),
				'unavailableSub'  => __( 'The site owner has been told. Please try again later.', 'mediashield' ),
				// A refused member with no course or membership page to go to.
				'askOwner'        => __( 'Ask the site owner for access.', 'mediashield' ),
				// Shown only to someone who may edit the video, with an Edit video link.
				'adminNote'       => __( 'Only editors see this:', 'mediashield' ),
				'editVideo'       => __( 'Edit video', 'mediashield' ),
				/* translators: %s: video platform, for example YouTube. */
				'causeRemoved'    => __( '%s says this video was removed or is private.', 'mediashield' ),
				/* translators: %s: video platform, for example YouTube. */
				'causeNoEmbed'    => __( '%s will not play this video here. It may be private, removed, or not allowed on other sites.', 'mediashield' ),
				'thePlatform'     => __( 'The video platform', 'mediashield' ),
				// Shown when the media element never loads anything and never
				// fires an error either - the silent-hang case a bad source URL
				// produces. Without it the viewer just stares at a dead player.
				'retry'           => __( 'Try again', 'mediashield' ),
				// Shown while a stalled single-file stream is reset (Basecamp 10506484970).
				'reconnecting'    => __( 'Reconnecting…', 'mediashield' ),
				'loadFailed'      => __( 'This video could not be loaded. If you are the site owner, check the video URL in the admin.', 'mediashield' ),
				// Viewers > Stop playback ended this viewing (Basecamp 10572492013).
				'sessionEnded'    => __( 'This video was stopped by the site. Reload the page to watch it again if you still have access.', 'mediashield' ),
				'concurrentLimit' => __( 'You are playing too many videos at once. Close another video first.', 'mediashield' ),
				'playlistFailed'  => __( 'This video could not be loaded. Please try again.', 'mediashield' ),
				'badge'           => __( 'Protected by MediaShield', 'mediashield' ),
				'speed'           => __( 'Playback speed', 'mediashield' ),
				'closeSticky'     => __( 'Close sticky player', 'mediashield' ),
				'endscreen'       => __( 'Thanks for watching!', 'mediashield' ),
				'continue'        => __( 'Continue', 'mediashield' ),
				'replay'          => __( 'Replay', 'mediashield' ),
				'playVideo'       => __( 'Play video', 'mediashield' ),
				// The player's own control bar (native video).
				'videoControls'   => __( 'Video controls', 'mediashield' ),
				'play'            => __( 'Play', 'mediashield' ),
				'pause'           => __( 'Pause', 'mediashield' ),
				'seek'            => __( 'Seek', 'mediashield' ),
				'mute'            => __( 'Mute', 'mediashield' ),
				'unmute'          => __( 'Unmute', 'mediashield' ),
				'captions'        => __( 'Captions', 'mediashield' ),
				'quality'         => __( 'Quality', 'mediashield' ),
				'auto'            => __( 'Auto', 'mediashield' ),
				/* translators: %s: playback position, for example 12:34. */
				'resumeFrom'      => __( 'Resume from %s', 'mediashield' ),
				'startOver'       => __( 'Start over', 'mediashield' ),
				'adBreaks'        => __( 'Ad breaks', 'mediashield' ),
				'ad'              => __( 'Ad', 'mediashield' ),
				'advertisement'   => __( 'Advertisement', 'mediashield' ),
				'preRoll'         => __( 'Pre-roll', 'mediashield' ),
				'postRoll'        => __( 'Post-roll', 'mediashield' ),
				'skipAd'          => __( 'Skip Ad', 'mediashield' ),
				/* translators: %s: number of seconds until the ad can be skipped. */
				'skipIn'          => __( 'Skip in %ss', 'mediashield' ),
				/* translators: %s: number of seconds left in the ad. */
				'adRemaining'     => __( 'Ad · %ss', 'mediashield' ),
			),
		);

		/**
		 * Filter the frontend config payload before it is localized to JS.
		 *
		 * Pro hooks this to inject premium player options, DRM hints, etc.
		 *
		 * @since 1.1.0
		 *
		 * @param array $config Frontend config payload.
		 */
		return apply_filters( 'mediashield_frontend_config', $config );
	}
}
