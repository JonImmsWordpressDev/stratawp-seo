<?php
/**
 * The GitHub updater must work in background update checks, not only wp-admin.
 *
 * WordPress runs auto-updates from cron, where is_admin() is false.
 *
 * @package StrataWP_SEO
 */

class GitHubUpdaterTest extends WP_UnitTestCase {

	private const NEW_VERSION = '999.0.0';

	public function set_up(): void {
		parent::set_up();
		delete_site_transient( 'update_plugins' );
		delete_transient( 'swps_github_release_v1' );
		add_filter( 'pre_http_request', array( $this, 'fake_http' ), 10, 3 );
	}

	/**
	 * Answer the WordPress.org update check and the GitHub release lookup.
	 *
	 * @param mixed  $response Preempted response.
	 * @param array  $args     Request args.
	 * @param string $url      Request URL.
	 * @return array
	 */
	public function fake_http( $response, $args, $url ) {
		$body = array(
			'plugins'      => array(),
			'no_update'    => array(),
			'translations' => array(),
		);
		if ( false !== strpos( $url, 'api.github.com' ) ) {
			$body = array(
				'tag_name' => 'v' . self::NEW_VERSION,
				'assets'   => array(
					array(
						'name'                 => 'stratawp-seo.zip',
						'browser_download_url' => 'https://example.org/stratawp-seo.zip',
					),
				),
			);
		}
		return array(
			'headers'  => array(),
			'body'     => wp_json_encode( $body ),
			'response' => array(
				'code'    => 200,
				'message' => 'OK',
			),
			'cookies'  => array(),
			'filename' => null,
		);
	}

	public function test_background_update_check_offers_the_new_release(): void {
		add_filter( 'wp_doing_cron', '__return_true' );
		$this->assertFalse( is_admin(), 'precondition: cron does not run in wp-admin' );

		wp_update_plugins();

		$basename = SWPS_PLUGIN_BASENAME;
		$updates  = get_site_transient( 'update_plugins' );
		$this->assertArrayHasKey( $basename, $updates->response );
		$this->assertSame( self::NEW_VERSION, $updates->response[ $basename ]->new_version );
		$this->assertSame( 'https://example.org/stratawp-seo.zip', $updates->response[ $basename ]->package );
	}

	public function test_release_already_on_disk_is_not_offered_again(): void {
		// Right after a background update the old SWPS_VERSION is still loaded,
		// but WordPress has read the new version from the plugin header.
		$basename           = SWPS_PLUGIN_BASENAME;
		$transient          = new stdClass();
		$transient->checked = array( $basename => self::NEW_VERSION );

		set_site_transient( 'update_plugins', $transient );

		$updates = get_site_transient( 'update_plugins' );
		$this->assertArrayNotHasKey( $basename, $updates->response ?? array() );
		$this->assertArrayHasKey( $basename, $updates->no_update ?? array() );
	}
}
