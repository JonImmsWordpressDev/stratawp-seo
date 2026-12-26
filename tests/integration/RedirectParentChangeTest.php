<?php
/**
 * Auto-redirects when a page's URL changes because it moved to another
 * parent, or an ancestor was renamed (issue #330).
 *
 * @package StrataWP_SEO
 */

class RedirectParentChangeTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );
		delete_transient( 'swps_redirects_cache' );
	}

	/**
	 * Stored redirects as source => target path.
	 *
	 * @return array<string, string>
	 */
	private function redirects(): array {
		global $wpdb;
		$rows = $wpdb->get_results( "SELECT source_url, target_url FROM {$wpdb->prefix}swps_redirects" ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		$out  = array();
		foreach ( $rows as $row ) {
			$out[ rtrim( $row->source_url, '/' ) ] = rtrim( (string) wp_parse_url( $row->target_url, PHP_URL_PATH ), '/' );
		}
		ksort( $out );
		return $out;
	}

	private function page( string $slug, int $parent = 0 ): int {
		return self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'publish',
				'post_name'   => $slug,
				'post_title'  => $slug,
				'post_parent' => $parent,
			)
		);
	}

	public function test_moving_a_page_under_another_parent_redirects_it_and_its_children(): void {
		$services = $this->page( 'services' );
		$about    = $this->page( 'about' );
		$team     = $this->page( 'team', $services );
		$this->page( 'jon', $team );

		wp_update_post(
			array(
				'ID'          => $team,
				'post_parent' => $about,
			)
		);

		$this->assertSame(
			array(
				'/services/team'     => '/about/team',
				'/services/team/jon' => '/about/team/jon',
			),
			$this->redirects()
		);
	}

	public function test_renaming_a_parent_redirects_every_descendant(): void {
		$about = $this->page( 'about' );
		$team  = $this->page( 'team', $about );
		$this->page( 'jon', $team );
		$this->page( 'history', $about );

		wp_update_post(
			array(
				'ID'        => $about,
				'post_name' => 'about-us',
			)
		);

		$this->assertSame(
			array(
				'/about'          => '/about-us',
				'/about/history'  => '/about-us/history',
				'/about/team'     => '/about-us/team',
				'/about/team/jon' => '/about-us/team/jon',
			),
			$this->redirects()
		);
	}

	public function test_draft_children_get_no_redirect(): void {
		$about = $this->page( 'about' );
		self::factory()->post->create(
			array(
				'post_type'   => 'page',
				'post_status' => 'draft',
				'post_name'   => 'draft-child',
				'post_parent' => $about,
			)
		);

		wp_update_post(
			array(
				'ID'        => $about,
				'post_name' => 'about-us',
			)
		);

		$this->assertSame( array( '/about' => '/about-us' ), $this->redirects() );
	}

	public function test_a_save_that_changes_no_url_adds_nothing(): void {
		$about = $this->page( 'about' );
		$this->page( 'team', $about );

		wp_update_post(
			array(
				'ID'         => $about,
				'post_title' => 'About us',
			)
		);

		$this->assertSame( array(), $this->redirects() );
	}

	public function test_moving_back_leaves_no_redirect_hiding_the_live_page(): void {
		$services = $this->page( 'services' );
		$about    = $this->page( 'about' );
		$team     = $this->page( 'team', $services );

		foreach ( array( $about, $services ) as $new_parent ) {
			wp_update_post(
				array(
					'ID'          => $team,
					'post_parent' => $new_parent,
				)
			);
		}

		$this->assertSame( array( '/about/team' => '/services/team' ), $this->redirects() );
	}
}
