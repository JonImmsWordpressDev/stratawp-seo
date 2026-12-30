<?php
/**
 * Which post type archive URL a post type sitemap lists (issue #390).
 *
 * Custom post types with an archive were never listed in any sitemap,
 * though breadcrumbs and schema link to the archive.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-sitemap-manager.php';

class SitemapPostTypeArchiveTest extends TestCase {

	private const HOME = 'https://example.com/';

	public function test_public_type_with_archive_lists_it(): void {
		$this->assertSame(
			'https://example.com/portfolio/',
			SWPS_Sitemap_Manager::post_type_archive_url( 'portfolio', true, true, 'https://example.com/portfolio/', self::HOME )
		);
	}

	public function test_type_without_archive_lists_nothing(): void {
		$this->assertSame( '', SWPS_Sitemap_Manager::post_type_archive_url( 'portfolio', true, false, '', self::HOME ) );
		$this->assertSame( '', SWPS_Sitemap_Manager::post_type_archive_url( 'portfolio', true, true, '', self::HOME ) );
	}

	public function test_non_public_type_lists_nothing(): void {
		$this->assertSame( '', SWPS_Sitemap_Manager::post_type_archive_url( 'portfolio', false, true, 'https://example.com/portfolio/', self::HOME ) );
	}

	public function test_post_archive_is_left_to_the_page_sitemap(): void {
		$this->assertSame( '', SWPS_Sitemap_Manager::post_type_archive_url( 'post', true, true, 'https://example.com/blog/', self::HOME ) );
	}

	public function test_archive_on_the_homepage_is_not_listed_twice(): void {
		$this->assertSame( '', SWPS_Sitemap_Manager::post_type_archive_url( 'product', true, true, 'https://example.com', self::HOME ) );
		$this->assertSame( '', SWPS_Sitemap_Manager::post_type_archive_url( 'product', true, true, 'http://EXAMPLE.com/', self::HOME ) );
	}

	public function test_plain_permalink_archive_is_listed(): void {
		$this->assertSame(
			'https://example.com/?post_type=portfolio',
			SWPS_Sitemap_Manager::post_type_archive_url( 'portfolio', true, true, 'https://example.com/?post_type=portfolio', self::HOME )
		);
	}
}
