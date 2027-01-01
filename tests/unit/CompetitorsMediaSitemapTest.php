<?php
/**
 * Tests for SWPS_Competitors::is_media_sitemap(), which decides which child
 * sitemaps of a sitemap index the competitor scan skips.
 *
 * Pure-PHP, no WordPress. The class is required for its static method only;
 * the constructor (which needs WP) is never called.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-competitors.php';

/**
 * Which child sitemaps the competitor scan skips.
 *
 * @covers SWPS_Competitors
 */
class CompetitorsMediaSitemapTest extends TestCase {

	/**
	 * Image, video and news sitemaps are skipped.
	 *
	 * @dataProvider media_sitemaps
	 *
	 * @param string $loc Child sitemap URL.
	 */
	public function test_media_sitemaps_are_skipped( string $loc ): void {
		$this->assertTrue( SWPS_Competitors::is_media_sitemap( $loc ) );
	}

	/**
	 * Child sitemap URLs that hold images, videos or news.
	 *
	 * @return array
	 */
	public function media_sitemaps(): array {
		return array(
			array( 'https://rival.example/image-sitemap.xml' ),
			array( 'https://rival.example/video-sitemap.xml' ),
			array( 'https://rival.example/news-sitemap.xml' ),
			array( 'https://rival.example/sitemap-news.xml' ),
			array( 'https://rival.example/sitemap_images.xml.gz' ),
			array( 'https://rival.example/VIDEO-SITEMAP.XML' ),
		);
	}

	/**
	 * Post sitemaps are kept, whatever the host or folder is called.
	 *
	 * @dataProvider post_sitemaps
	 *
	 * @param string $loc Child sitemap URL.
	 */
	public function test_post_sitemaps_are_kept( string $loc ): void {
		$this->assertFalse( SWPS_Competitors::is_media_sitemap( $loc ) );
	}

	/**
	 * Child sitemap URLs that hold posts.
	 *
	 * @return array
	 */
	public function post_sitemaps(): array {
		return array(
			'plain host'     => array( 'https://rival.example/wp-sitemap-posts-post-1.xml' ),
			'news in host'   => array( 'https://citynews.example/wp-sitemap-posts-post-1.xml' ),
			'video in host'  => array( 'https://videopro.example/wp-sitemap-posts-post-1.xml' ),
			'image in host'  => array( 'https://imagely.example/post-sitemap.xml' ),
			'news folder'    => array( 'https://rival.example/news/post-sitemap.xml' ),
			'newsroom file'  => array( 'https://rival.example/newsroom-sitemap.xml' ),
			'news post type' => array( 'https://rival.example/wp-sitemap-posts-news-1.xml' ),
		);
	}
}
