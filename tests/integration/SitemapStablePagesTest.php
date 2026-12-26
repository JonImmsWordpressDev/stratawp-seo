<?php
/**
 * Issue #320: post type sitemap pages were ordered by modified date, so
 * editing an old post reshuffled every page, and the index stamped every
 * page with the post type's newest change.
 *
 * @package StrataWP_SEO
 */

class SitemapStablePagesTest extends WP_UnitTestCase {

	/**
	 * Post IDs, oldest first.
	 *
	 * @var int[]
	 */
	private array $ids = array();

	public function set_up(): void {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );
		// 100 is the lowest URLs-per-sitemap the plugin accepts: 101 posts
		// make two pages.
		update_option( 'swps_sitemap_urls_per_page', 100 );

		for ( $i = 0; $i < 101; $i++ ) {
			$this->ids[] = self::factory()->post->create(
				array(
					'post_status' => 'publish',
					'post_date'   => '2024-01-01 00:00:00',
				)
			);
		}
		$this->set_modified( $this->ids, '2024-01-01 00:00:00' );
		$this->set_modified( array( end( $this->ids ) ), '2025-06-01 12:00:00' );
		$this->bust_cache();
	}

	/**
	 * Make cached sitemaps stale. flush_cache() runs once per request, and a
	 * test is one request.
	 */
	private function bust_cache(): void {
		update_option( SWPS_Sitemap_Manager::CACHE_GEN_OPTION, (int) get_option( SWPS_Sitemap_Manager::CACHE_GEN_OPTION, 0 ) + 1, false );
	}

	private function manager(): SWPS_Sitemap_Manager {
		return StrataWP_SEO::instance()->sitemap_manager;
	}

	/**
	 * Set post_modified directly: wp_update_post() always stamps the current time.
	 *
	 * @param int[]  $ids  Post IDs.
	 * @param string $date GMT date.
	 */
	private function set_modified( array $ids, string $date ): void {
		global $wpdb;
		foreach ( $ids as $id ) {
			$wpdb->update(
				$wpdb->posts,
				array(
					'post_modified'     => $date,
					'post_modified_gmt' => $date,
				),
				array( 'ID' => $id )
			);
			clean_post_cache( $id );
		}
	}

	/**
	 * @return string[] The <loc> values of one post sitemap page.
	 */
	private function page_urls( int $page ): array {
		preg_match_all( '#<url>\s*<loc>(.*?)</loc>#', (string) $this->manager()->get_sitemap_xml( 'post', $page ), $m );
		return $m[1];
	}

	/**
	 * @return array<string, string> Index lastmod keyed by sitemap URL.
	 */
	private function index_lastmods(): array {
		preg_match_all( '#<loc>(.*?)</loc>\s*<lastmod>(.*?)</lastmod>#', (string) $this->manager()->get_sitemap_xml( 'index' ), $m, PREG_SET_ORDER );
		$out = array();
		foreach ( $m as $row ) {
			$out[ $row[1] ] = $row[2];
		}
		return $out;
	}

	public function test_editing_an_old_post_changes_only_its_own_page(): void {
		$page1 = $this->page_urls( 1 );
		$page2 = $this->page_urls( 2 );
		$this->assertCount( 100, $page1 );
		$this->assertCount( 1, $page2 );

		$this->set_modified( array( $this->ids[0] ), '2026-12-01 09:00:00' );
		$this->bust_cache();

		$this->assertSame( $page1, $this->page_urls( 1 ) );
		$this->assertSame( $page2, $this->page_urls( 2 ) );
	}

	public function test_new_posts_land_on_the_last_page(): void {
		$this->assertSame( array( get_permalink( end( $this->ids ) ) ), $this->page_urls( 2 ) );
	}

	public function test_index_dates_each_page_by_its_own_posts(): void {
		$index = $this->index_lastmods();
		$this->assertSame( '2024-01-01T00:00:00+00:00', $index[ home_url( '/post-sitemap.xml' ) ] ?? null );
		$this->assertSame( '2025-06-01T12:00:00+00:00', $index[ home_url( '/post-sitemap2.xml' ) ] ?? null );

		$this->set_modified( array( $this->ids[0] ), '2026-12-01 09:00:00' );
		$this->bust_cache();

		$index = $this->index_lastmods();
		$this->assertSame( '2026-12-01T09:00:00+00:00', $index[ home_url( '/post-sitemap.xml' ) ] ?? null );
		$this->assertSame( '2025-06-01T12:00:00+00:00', $index[ home_url( '/post-sitemap2.xml' ) ] ?? null );
	}
}
