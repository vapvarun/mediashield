<?php
/**
 * Setup: is the site ready, and what the setup wizard saves.
 *
 * @package MediaShield\Core
 */

namespace MediaShield\Core;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_Error;

/**
 * Used by the setup wizard and by the setup abilities.
 *
 * @since 1.4.7
 */
final class Setup {

	/** The settings the wizard asks for (src/admin/wizard/steps). */
	public const SETTINGS = array( 'ms_enabled', 'ms_default_protection', 'ms_require_login', 'ms_watermark_opacity', 'ms_watermark_color', 'ms_watermark_swap_interval' );

	/**
	 * Each part of the setup: done or not, and where to finish it.
	 *
	 * @return array{complete: bool, steps: array<int, array<string, mixed>>}
	 */
	public static function state(): array {
		$videos = (int) ( wp_count_posts( 'mediashield_video' )->publish ?? 0 );
		$steps  = array(
			self::step( 'protection', __( 'General settings', 'mediashield' ), true, (bool) Settings::get( 'ms_enabled' ), __( 'Protect videos is off, so every video plays with no MediaShield protection.', 'mediashield' ), __( 'MediaShield > Settings > Protection', 'mediashield' ) ),
			self::step( 'watermark', __( 'Watermark settings', 'mediashield' ), false, (float) Settings::get( 'ms_watermark_opacity' ) > 0, __( 'The watermark opacity is 0, so viewers do not see it.', 'mediashield' ), __( 'MediaShield > Settings > Watermark', 'mediashield' ) ),
			self::step( 'first-video', __( 'First video', 'mediashield' ), false, $videos > 0, __( 'There is no published video yet.', 'mediashield' ), __( 'Videos > Add New', 'mediashield' ) ),
		);
		return array(
			'complete' => ! array_filter( $steps, static fn( $step ) => $step['required'] && ! $step['done'] ),
			'steps'    => $steps,
		);
	}

	/**
	 * Save the wizard's choices, except where the owner already chose, and finish the wizard.
	 *
	 * @param array $input   Any of SETTINGS.
	 * @param bool  $dry_run Only say what would happen.
	 * @return array{complete: bool, changes: string[], kept: string[]}|WP_Error
	 */
	public static function run( array $input, bool $dry_run = false ) {
		$fields  = SettingsCatalog::fields();
		$current = array_column( SettingsCatalog::read(), 'value', 'id' );
		$new     = array();
		$kept    = array();
		foreach ( array_intersect_key( $input, array_flip( self::SETTINGS ) ) as $id => $value ) {
			// Not the default any more: the owner chose it.
			if ( $current[ $id ] === $fields[ $id ]['default'] ) {
				$new[ $id ] = $value;
			} else {
				$kept[] = $fields[ $id ]['label'];
			}
		}
		$changed = SettingsCatalog::update( $new, $dry_run );
		if ( is_wp_error( $changed ) ) {
			return $changed;
		}
		$changes = array_map( static fn( $row ) => $fields[ $row['id'] ]['label'], $changed );
		if ( ! get_option( 'ms_wizard_completed' ) ) {
			$changes[] = __( 'Setup wizard marked as finished', 'mediashield' );
			if ( ! $dry_run ) {
				self::finish();
			}
		}
		return array(
			'complete' => self::state()['complete'],
			'changes'  => $changes,
			'kept'     => $kept,
		);
	}

	/**
	 * The wizard is finished: it does not open by itself again.
	 */
	public static function finish(): void {
		update_option( 'ms_wizard_completed', true );
	}

	/**
	 * One step of state().
	 *
	 * @param string $id       Step ID.
	 * @param string $label    Name on the wizard.
	 * @param bool   $required MediaShield does not work without it.
	 * @param bool   $done     Whether it is done.
	 * @param string $missing  What is missing when it is not.
	 * @param string $where    Screen.
	 */
	private static function step( string $id, string $label, bool $required, bool $done, string $missing, string $where ): array {
		return array(
			'id'       => $id,
			'label'    => $label,
			'required' => $required,
			'done'     => $done,
			'missing'  => $done ? null : $missing,
			'where'    => $where,
		);
	}
}
