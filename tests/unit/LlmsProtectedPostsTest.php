<?php
/**
 * Password-protected posts must not leak their body into /llms.txt or
 * /llms-full.txt (#224).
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
class LlmsProtectedPostsTest extends TestCase {

	protected function setUp(): void {
		require_once __DIR__ . '/../fixtures/llms-txt/stubs.php';

		$GLOBALS['swps_llms'] = array(
			'posts'   => array(
				1 => new WP_Post( array(
					'ID'           => 1,
					'post_title'   => 'Public post',
					'post_content' => '<p>Anyone can read this.</p>',
				) ),
				2 => new WP_Post( array(
					'ID'            => 2,
					'post_title'    => 'Members only',
					'post_password' => 'secret',
					'post_excerpt'  => 'Hand written members excerpt.',
					'post_content'  => '<p>The launch date is March 3, do not share this.</p>',
				) ),
				3 => new WP_Post( array(
					'ID'            => 3,
					'post_title'    => 'Protected page',
					'post_type'     => 'page',
					'post_password' => 'secret',
					'post_content'  => '<p>Hidden page text.</p>',
				) ),
				4 => new WP_Post( array(
					'ID'            => 4,
					'post_title'    => 'Protected home',
					'post_type'     => 'page',
					'post_password' => 'secret',
					'post_content'  => '<p>Hidden home text.</p>',
				) ),
			),
			'meta'    => array(),
			'options' => array( 'page_on_front' => 4 ),
		);

		require_once __DIR__ . '/../../includes/class-hooks.php';
		require_once __DIR__ . '/../../includes/class-sitemap-manager.php';
		require_once __DIR__ . '/../../includes/class-ai-bots.php';
	}

	private function bots(): SWPS_AI_Bots {
		return ( new ReflectionClass( SWPS_AI_Bots::class ) )->newInstanceWithoutConstructor();
	}

	public function test_llms_txt_lists_protected_posts_without_their_excerpt_or_body(): void {
		$out = $this->bots()->generate_llms_txt();

		$this->assertStringContainsString( "- [Public post](https://example.com/?p=1): Anyone can read this.\n", $out );
		$this->assertStringContainsString( "- [Members only](https://example.com/?p=2)\n", $out );
		$this->assertStringContainsString( "- [Protected page](https://example.com/?p=3)\n", $out );
		$this->assertStringNotContainsString( 'launch date', $out );
		$this->assertStringNotContainsString( 'members excerpt', $out );
		$this->assertStringNotContainsString( 'Hidden page text', $out );
	}

	public function test_llms_txt_keeps_a_stored_description_for_protected_posts(): void {
		$GLOBALS['swps_llms']['meta'][2]['_swps_meta_description'] = 'Members-only launch guide.';

		$out = $this->bots()->generate_llms_txt();

		$this->assertStringContainsString( "- [Members only](https://example.com/?p=2): Members-only launch guide.\n", $out );
	}

	public function test_llms_full_txt_leaves_out_protected_posts_pages_and_front_page(): void {
		$out  = $this->bots()->generate_llms_full_txt();
		$full = substr( $out, (int) strpos( $out, '# Full content' ) );

		$this->assertStringContainsString( "## Public post\nhttps://example.com/?p=1\n\nAnyone can read this.", $full );
		$this->assertStringNotContainsString( 'Members only', $full );
		$this->assertStringNotContainsString( 'Protected page', $full );
		$this->assertStringNotContainsString( 'Protected home', $full );
		$this->assertStringNotContainsString( 'launch date', $out );
		$this->assertStringNotContainsString( 'Hidden', $out );
	}
}
