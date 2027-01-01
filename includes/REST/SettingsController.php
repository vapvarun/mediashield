<?php
/**
 * REST API controller for plugin settings.
 *
 * Routes:
 *   GET /mediashield/v1/settings — Get all settings
 *   PUT /mediashield/v1/settings — Update settings (auto-save)
 *
 * @package MediaShield\REST
 */

namespace MediaShield\REST;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use MediaShield\Core\Settings;
use WP_REST_Controller;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;
use WP_Error;

class SettingsController extends WP_REST_Controller {

	/**
	 * REST namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'mediashield/v1';

	/**
	 * Register routes.
	 */
	public function register_routes(): void {
		register_rest_route(
			$this->namespace,
			'/settings',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'get_settings' ),
					'permission_callback' => array( $this, 'admin_permissions_check' ),
				),
				array(
					'methods'             => 'PUT',
					'callback'            => array( $this, 'update_settings' ),
					'permission_callback' => array( $this, 'admin_permissions_check' ),
				),
			)
		);
	}

	/**
	 * Admin only.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return bool
	 */
	public function admin_permissions_check( WP_REST_Request $request ): bool {
		return current_user_can( 'manage_options' );
	}

	/**
	 * GET /settings — return all settings.
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response
	 */
	public function get_settings( WP_REST_Request $request ): WP_REST_Response {
		$settings = Settings::get_all();

		// The pre-1.4.4 site-wide switches this site still uses, for the note
		// on the Protection card (Protection::legacy_switches()).
		$settings['ms_legacy_switches'] = \MediaShield\Player\Protection::legacy_switches();

		/**
		 * Filter the settings response.
		 *
		 * Pro hooks this to merge pro settings (watermark fields, DRM, etc.).
		 *
		 * @since 1.0.0
		 *
		 * @param array $settings All settings.
		 */
		$settings = apply_filters( 'mediashield_settings_response', $settings );

		return rest_ensure_response( $settings );
	}

	/**
	 * Which values cannot be saved. Nothing is saved when any is refused.
	 *
	 * @since 1.4.7
	 *
	 * @param array $data Setting key => value.
	 * @return WP_Error|null
	 */
	public static function refused( array $data ): ?WP_Error {
		// Check every known key first: a value the schema refuses (a decimal
		// for a whole number, text for a number, out of range) answers 400
		// with the reason, and nothing is saved. Unknown keys (not in the
		// schema and not consumed by Pro) are ignored.
		$schema   = Settings::schema();
		$refused  = array();
		foreach ( $data as $key => $value ) {
			$key = (string) $key;
			if ( ! isset( $schema[ $key ] ) ) {
				continue;
			}
			if ( null === Settings::sanitize( $key, $value ) ) {
				$refused[ $key ] = match ( $schema[ $key ]['type'] ) {
					'integer' => __( 'needs a whole number in the allowed range', 'mediashield' ),
					'float'   => __( 'needs a number in the allowed range', 'mediashield' ),
					default   => __( 'has a value that is not allowed', 'mediashield' ),
				};
			}
		}

		/**
		 * Refuse values of settings that are not in the free schema. Nothing is saved when any is refused.
		 *
		 * @since 1.4.7
		 *
		 * @param array<string,string> $refused Setting key => reason, such as "has a value that is not allowed".
		 * @param array                $data    Settings data from the request.
		 */
		$refused = (array) apply_filters( 'mediashield_settings_refused', $refused, $data );

		if ( $refused ) {
			return new WP_Error(
				'mediashield_setting_refused',
				sprintf(
					/* translators: %s: setting keys with the reason, e.g. "ms_max_concurrent_streams needs a whole number in the allowed range". */
					__( 'Nothing was saved: %s.', 'mediashield' ),
					implode( '; ', array_map( static fn( $key, $why ) => $key . ' ' . $why, array_keys( $refused ), $refused ) )
				),
				array(
					'status'  => 400,
					'refused' => array_keys( $refused ),
				)
			);
		}
		return null;
	}

	/**
	 * PUT /settings — update settings (supports partial updates for auto-save).
	 *
	 * @param WP_REST_Request $request Request object.
	 * @return WP_REST_Response|WP_Error
	 */
	public function update_settings( WP_REST_Request $request ): WP_REST_Response|WP_Error {
		$data = $request->get_json_params();

		if ( empty( $data ) || ! is_array( $data ) ) {
			return new WP_Error( 'invalid_data', __( 'No settings provided.', 'mediashield' ), array( 'status' => 400 ) );
		}

		$refused = self::refused( $data );
		if ( $refused ) {
			return $refused;
		}

		// Picking a level on the Protection card moves a site that kept its
		// pre-1.4.4 site-wide switches onto the levels: the switches go, and
		// source hiding and developer-tools detection are Strict's from now
		// on (Protection::legacy_switches()).
		if ( isset( $data['ms_default_protection'] ) ) {
			foreach ( \MediaShield\Player\Protection::LEGACY_SWITCHES as $switch ) {
				delete_option( $switch );
			}
			delete_option( \MediaShield\Player\Protection::SWITCHES_KEPT );
			unset( $data['ms_hide_source'], $data['ms_detect_devtools'], $data['ms_pause_on_devtools'] );
		}

		/**
		 * Filter the settings data before saving.
		 *
		 * Runs only when no value was refused. Pro hooks this to handle pro-specific fields. Pro callbacks unset
		 * their keys from $data after persisting them so the loop below skips them.
		 *
		 * @since 1.0.0
		 *
		 * @param array $data Settings data from the request.
		 */
		$data = apply_filters( 'mediashield_settings_update', $data );

		foreach ( $data as $key => $value ) {
			$sanitized = Settings::sanitize( (string) $key, $value );
			if ( null !== $sanitized ) {
				update_option( $key, $sanitized );
			}
		}

		// Return updated settings.
		return $this->get_settings( $request );
	}
}
