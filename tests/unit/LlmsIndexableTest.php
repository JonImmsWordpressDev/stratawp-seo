<?php
/**
 * /llms.txt and /llms-full.txt leave out what the sitemap leaves out:
 * noindexed, sitemap-excluded and canonicalized-away posts and pages, and
 * noindexed categories (#252).
 *
 * Each test runs in a separate process because the stubs replace WordPress
 * functions that other suite files stub differently.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class LlmsIndexableTest extends TestCase {

	protected function setUp(): void {
		require_once __DIR__ . '/../fixtures/llms-txt/stubs.php';

		$GLOBALS['swps_llms'] = array(
			'posts'      => array(
				1 => new WP_Post( array(
					'ID'           => 1,
					'post_title'   => 'Public post',
					'post_content' => '<p>Anyone can read this.</p>',
				) ),
				2 => new WP_Post( array(
					'ID'           => 2,
					'post_title'   => 'Noindexed notes',
					'post_content' => '<p>Internal pricing notes.</p>',
				) ),
				3 => new WP_Post( array(
					'ID'           => 3,
					'post_title'   => 'Syndicated copy',
					'post_content' => '<p>Copy of another URL.</p>',
				) ),
				4 => new WP_Post( array(
					'ID'           => 4,
					'post_title'   => 'Sitemap excluded',
					'post_content' => '<p>Left out of the sitemap.</p>',
				) ),
				5 => new WP_Post( array(
					'ID'           => 5,
					'post_title'   => 'Thank you page',
					'post_type'    => 'page',
					'post_content' => '<p>Thanks for your order.</p>',
				) ),
				6 => new WP_Post( array(
					'ID'           => 6,
					'post_title'   => 'About',
					'post_type'    => 'page',
					'post_content' => '<p>About us.</p>',
				) ),
				7 => new WP_Post( array(
					'ID'           => 7,
					'post_title'   => 'Self canonical',
					'post_content' => '<p>Points at itself.</p>',
				) ),
				8 => new WP_Post( array(
					'ID'            => 8,
					'post_title'    => 'Members only',
					'post_password' => 'secret',
					'post_content'  => '<p>Hidden body.</p>',
				) ),
				9 => new WP_Post( array(
					'ID'            => 9,
					'post_title'    => 'Noindexed members',
					'post_password' => 'secret',
					'post_content'  => '<p>Hidden body.</p>',
				) ),
				10 => new WP_Post( array(
					'ID'           => 10,
					'post_title'   => 'Noindexed home',
					'post_type'    => 'page',
					'post_content' => '<p>Home body.</p>',
				) ),
			),
			'meta'       => array(
				2  => array( '_swps_robots' => 'noindex, follow' ),
				3  => array( '_swps_canonical_url' => 'https://other.example/original' ),
				4  => array( '_swps_sitemap_exclude' => '1' ),
				5  => array( '_swps_robots' => 'noindex, nofollow' ),
				7  => array( '_swps_canonical_url' => 'https://example.com/?p=7' ),
				9  => array( '_swps_robots' => 'noindex' ),
				10 => array( '_swps_robots' => 'noindex' ),
			),
			'options'    => array( 'page_on_front' => 10 ),
			'categories' => array(
				(object) array( 'term_id' => 11, 'name' => 'Guides' ),
				(object) array( 'term_id' => 12, 'name' => 'Hidden category' ),
			),
			'term_meta'  => array(
				12 => array( '_swps_robots' => 'noindex' ),
			),
		);

		require_once __DIR__ . '/../../includes/class-hooks.php';
		require_once __DIR__ . '/../../includes/class-sitemap-manager.php';
		require_once __DIR__ . '/../../includes/class-ai-bots.php';
	}

	private function bots(): SWPS_AI_Bots {
		return ( new ReflectionClass( SWPS_AI_Bots::class ) )->newInstanceWithoutConstructor();
	}

	public function test_llms_txt_lists_only_indexable_posts_pages_and_categories(): void {
		$out = $this->bots()->generate_llms_txt();

		$this->assertStringContainsString( "- [Public post](https://example.com/?p=1): Anyone can read this.\n", $out );
		$this->assertStringContainsString( "- [Self canonical](https://example.com/?p=7): Points at itself.\n", $out );
		$this->assertStringContainsString( "- [About](https://example.com/?p=6): About us.\n", $out );
		$this->assertStringContainsString( "- [Guides](https://example.com/?cat=11)\n", $out );
		$this->assertStringNotContainsString( 'Noindexed notes', $out );
		$this->assertStringNotContainsString( 'Syndicated copy', $out );
		$this->assertStringNotContainsString( 'Sitemap excluded', $out );
		$this->assertStringNotContainsString( 'Thank you page', $out );
		$this->assertStringNotContainsString( 'Hidden category', $out );
	}

	public function test_llms_txt_still_lists_indexable_protected_posts_by_title(): void {
		$out = $this->bots()->generate_llms_txt();

		$this->assertStringContainsString( "- [Members only](https://example.com/?p=8)\n", $out );
		$this->assertStringNotContainsString( 'Noindexed members', $out );
	}

	public function test_llms_txt_drops_the_categories_heading_when_none_are_indexable(): void {
		$GLOBALS['swps_llms']['term_meta'][11] = array( '_swps_sitemap_exclude' => '1' );

		$out = $this->bots()->generate_llms_txt();

		$this->assertStringNotContainsString( '## Categories', $out );
	}

	public function test_llms_full_txt_leaves_out_non_indexable_bodies(): void {
		$out  = $this->bots()->generate_llms_full_txt();
		$full = substr( $out, (int) strpos( $out, '# Full content' ) );

		$this->assertStringContainsString( "## Public post\nhttps://example.com/?p=1\n\nAnyone can read this.", $full );
		$this->assertStringContainsString( "## About\nhttps://example.com/?p=6\n\nAbout us.", $full );
		$this->assertStringNotContainsString( 'Internal pricing notes', $out );
		$this->assertStringNotContainsString( 'Copy of another URL', $out );
		$this->assertStringNotContainsString( 'Left out of the sitemap', $out );
		$this->assertStringNotContainsString( 'Thanks for your order', $out );
		$this->assertStringNotContainsString( 'Home body', $out );
	}
}
