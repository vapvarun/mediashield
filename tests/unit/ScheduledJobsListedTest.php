<?php
/**
 * Every job Free schedules is in Cleanup::JOBS, so deactivation and uninstall
 * clear it (Basecamp 10554261161), and deactivation really clears them.
 *
 * @package MediaShield\Tests
 */

use MediaShield\Core\Deactivator;
use MediaShield\Cron\Cleanup;

/**
 * Scheduled jobs and the one list that clears them.
 */
class ScheduledJobsListedTest extends WP_UnitTestCase {

	/**
	 * Hooks named at every scheduling call in includes/: literal strings, or a
	 * class constant of the file's own class (self::JOB).
	 *
	 * @return string[]
	 */
	private function scheduled_hooks(): array {
		$root  = dirname( __DIR__, 2 ) . '/includes';
		$calls = 'schedule_single|as_schedule_single_action|as_enqueue_async_action|as_schedule_recurring_action|wp_schedule_single_event|wp_schedule_event';
		$hooks = array();
		$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $files as $file ) {
			if ( 'php' !== $file->getExtension() ) {
				continue;
			}
			$src = (string) file_get_contents( $file->getPathname() ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local source file.
			// The hook is the first argument, except for the time-first calls.
			preg_match_all( '/\b(?:' . $calls . ')\(\s*(?:[^,;]*,\s*){0,2}?(\'(?:ms|mediashield)_[a-z_]+\'|self::[A-Z_]+)/', $src, $m );
			foreach ( $m[1] as $arg ) {
				if ( 0 === strpos( $arg, "'" ) ) {
					$hooks[] = trim( $arg, "'" );
				} elseif ( preg_match( '/const\s+' . substr( $arg, 6 ) . '\s*=\s*\'([^\']+)\'/', $src, $v ) ) {
					$hooks[] = $v[1];
				}
			}
		}
		return array_values( array_unique( $hooks ) );
	}

	/**
	 * No scheduled hook is missing from the list.
	 */
	public function test_every_scheduled_job_is_listed(): void {
		$found = $this->scheduled_hooks();
		$this->assertNotEmpty( $found );
		$this->assertSame( array(), array_values( array_diff( $found, Cleanup::JOBS ) ), 'Add these to Cleanup::JOBS.' );
		$this->assertContains( 'edd_sl_sdk_weekly_license_check_mediashield', Cleanup::JOBS, 'The license library schedules this one.' );
	}

	/**
	 * Deactivation clears every listed job, with arguments, from WP-Cron.
	 */
	public function test_deactivation_clears_every_job(): void {
		foreach ( Cleanup::JOBS as $hook ) {
			wp_schedule_single_event( time() + HOUR_IN_SECONDS, $hook, array( 'x' => 1 ) );
		}
		Deactivator::deactivate();
		foreach ( Cleanup::JOBS as $hook ) {
			$this->assertFalse( wp_next_scheduled( $hook, array( 'x' => 1 ) ), $hook );
		}
	}
}
