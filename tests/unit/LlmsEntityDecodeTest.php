<?php
/**
 * llms.txt and llms-full.txt are plain text, so the entity-encoded site name,
 * tagline, titles and category names WordPress returns must be decoded (#424).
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
class LlmsEntityDecodeTest extends TestCase {

	protected function setUp(): void {
		require_once __DIR__ . '/../fixtures/llms-txt/stubs.php';

		$GLOBALS['swps_llms'] = array(
			'posts'      => array(
				1 => new WP_Post( array(
					'ID'           => 1,
					'post_title'   => 'Jon&#8217;s Guide to SEO &#038; AEO',
					'post_content' => '<p>Body text.</p>',
				) ),
			),
			'meta'       => array(),
			'options'    => array(),
			'bloginfo'   => array(
				'name'        => 'Tom &amp; Jerry&#039;s Garage',
				'description' => 'Fast &amp; friendly repairs',
			),
			'categories' => array(
				(object) array( 'term_id' => 7, 'name' => 'Tips &amp; Tricks' ),
			),
		);

		require_once __DIR__ . '/../../includes/class-hooks.php';
		require_once __DIR__ . '/../../includes/class-sitemap-manager.php';
		require_once __DIR__ . '/../../includes/class-ai-bots.php';
	}

	private function bots(): SWPS_AI_Bots {
		return ( new ReflectionClass( SWPS_AI_Bots::class ) )->newInstanceWithoutConstructor();
	}

	public function test_llms_txt_decodes_site_name_tagline_titles_and_categories(): void {
		$out = $this->bots()->generate_llms_txt();

		$this->assertStringStartsWith( "# Tom & Jerry's Garage\n\n> Fast & friendly repairs\n", $out );
		$this->assertStringContainsString( "- [Jon\u{2019}s Guide to SEO & AEO](https://example.com/?p=1): Body text.\n", $out );
		$this->assertStringContainsString( "- [Tips & Tricks](https://example.com/?cat=7)\n", $out );
		$this->assertStringNotContainsString( '&amp;', $out );
		$this->assertStringNotContainsString( '&#', $out );
	}

	public function test_llms_full_txt_decodes_post_headings(): void {
		$out = $this->bots()->generate_llms_full_txt();

		$this->assertStringContainsString( "## Jon\u{2019}s Guide to SEO & AEO\nhttps://example.com/?p=1\n", $out );
		$this->assertStringNotContainsString( '&#', $out );
	}

	public function test_encoded_angle_brackets_stay_as_text(): void {
		$GLOBALS['swps_llms']['bloginfo']['name'] = 'A &lt;b&gt; site';

		$out = $this->bots()->generate_llms_txt();

		$this->assertStringStartsWith( "# A <b> site\n", $out );
	}
}
