<?php
/**
 * Deactivating the plugin leaves none of its cron events scheduled.
 *
 * @package StrataWP_SEO
 */

class DeactivateCronTest extends WP_UnitTestCase {

	private function swps_cron_hooks(): array {
		$hooks = array();
		foreach ( (array) _get_cron_array() as $events ) {
			foreach ( array_keys( (array) $events ) as $hook ) {
				if ( 0 === strpos( (string) $hook, 'swps_' ) ) {
					$hooks[] = $hook;
				}
			}
		}
		return array_values( array_unique( $hooks ) );
	}

	public function tear_down(): void {
		swps_activate();
		parent::tear_down();
	}

	public function test_deactivate_clears_every_swps_cron_event(): void {
		swps_activate();
		$this->assertContains( 'swps_prune_404_logs', $this->swps_cron_hooks(), 'activation should schedule the 404 log prune' );
		$this->assertContains( 'swps_link_maintenance', $this->swps_cron_hooks(), 'activation should schedule link maintenance' );

		swps_deactivate();

		$this->assertSame( array(), $this->swps_cron_hooks(), 'deactivation must leave no swps_ cron event scheduled' );
	}
}
