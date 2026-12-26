<?php
/**
 * Issue #210: the sitemap index listed a sitemap for every public post type,
 * even one with nothing published, stamped with the current time.
 *
 * Stubs run in a separate process so they do not collide with the suite-wide
 * stubs defined in other test files.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

class SitemapEmptyPostTypeTest extends TestCase {

	/**
	 * Load the class with stubbed WordPress and render the index.
	 *
	 * @param array<string, int>         $counts    Published items per post type.
	 * @param array<string, string|null> $lastmods  MAX(post_modified_gmt) per post type.
	 * @return array<string, string> lastmod keyed by sitemap URL.
	 */
	private function render_index( array $counts, array $lastmods ): array {
		$GLOBALS['swps_empty_pt_counts']   = $counts;
		$GLOBALS['swps_empty_pt_lastmods'] = $lastmods;
		require_once __DIR__ . '/../fixtures/empty-post-type-sitemap/stubs.php';
		require_once __DIR__ . '/../../includes/class-sitemap-manager.php';

		$ref    = new ReflectionClass( SWPS_Sitemap_Manager::class );
		$obj    = $ref->newInstanceWithoutConstructor();
		$method = $ref->getMethod( 'render_sitemap_index' );
		$method->setAccessible( true );

		ob_start();
		$method->invoke( $obj );
		$xml = (string) ob_get_clean();

		preg_match_all( '#<loc>(.*?)</loc>\s*<lastmod>(.*?)</lastmod>#', $xml, $m, PREG_SET_ORDER );
		$out = array();
		foreach ( $m as $row ) {
			$out[ $row[1] ] = $row[2];
		}
		return $out;
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_index_omits_post_type_with_nothing_published(): void {
		$index = $this->render_index(
			array( 'post' => 3, 'page' => 2, 'product' => 0 ),
			array( 'post' => '2026-12-01 10:00:00', 'page' => '2026-11-20 09:00:00', 'product' => null )
		);

		$this->assertArrayHasKey( 'https://example.com/post-sitemap.xml', $index );
		$this->assertArrayHasKey( 'https://example.com/page-sitemap.xml', $index );
		$this->assertArrayNotHasKey( 'https://example.com/product-sitemap.xml', $index );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_index_keeps_empty_page_sitemap_with_site_lastmod(): void {
		$index = $this->render_index(
			array( 'post' => 3, 'page' => 0, 'product' => 0 ),
			array( 'post' => '2026-12-01 10:00:00', 'page' => null, 'product' => null )
		);

		// The page sitemap carries the homepage URL, so it stays, dated by
		// the site's last change rather than the current time.
		$this->assertSame( '2026-12-01T10:00:00+00:00', $index['https://example.com/page-sitemap.xml'] ?? null );
		$this->assertArrayNotHasKey( 'https://example.com/product-sitemap.xml', $index );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_first_page_sitemap_is_dated_no_older_than_its_homepage_entry(): void {
		$index = $this->render_index(
			array( 'post' => 3, 'page' => 2, 'product' => 0 ),
			array( 'post' => '2026-12-01 10:00:00', 'page' => '2026-11-20 09:00:00', 'product' => null )
		);

		// Issue #320: page-sitemap.xml also lists the homepage, dated by the
		// site lastmod, so the index must not date that file older than it.
		$this->assertSame( '2026-12-01T10:00:00+00:00', $index['https://example.com/page-sitemap.xml'] ?? null );
		$this->assertSame( '2026-12-01T10:00:00+00:00', $index['https://example.com/post-sitemap.xml'] ?? null );
	}

	/**
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_empty_post_type_sitemap_is_not_served(): void {
		$this->render_index( array( 'post' => 3, 'page' => 2, 'product' => 0 ), array() );
		$obj = ( new ReflectionClass( SWPS_Sitemap_Manager::class ) )->newInstanceWithoutConstructor();

		$this->assertNull( $obj->get_sitemap_xml( 'product' ) );
	}
}
