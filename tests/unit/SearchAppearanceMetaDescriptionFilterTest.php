<?php
/**
 * swps_meta_description gets ( $description, $post_id ) from Search
 * Appearance too, as it does from the Meta Editor, so a two-argument callback
 * works on every view (#238). A stale page_for_posts is ignored on a
 * latest-posts homepage (#336).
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
class SearchAppearanceMetaDescriptionFilterTest extends TestCase {

	protected function setUp(): void {
		require_once __DIR__ . '/../fixtures/meta-description-filter/stubs.php';
		require_once __DIR__ . '/../../includes/class-hooks.php';
		require_once __DIR__ . '/../../includes/class-search-appearance.php';
		$GLOBALS['swps_meta_desc_filter'] = array(
			'view'  => 'singular',
			'post'  => (object) array(
				'ID'            => 7,
				'post_title'    => 'Hello world',
				'post_excerpt'  => 'A short excerpt.',
				'post_content'  => '<p>Body.</p>',
				'post_author'   => 1,
				'post_password' => '',
			),
			'term'  => (object) array(
				'term_id'     => 3,
				'name'        => 'News',
				'description' => 'All the news.',
			),
			'calls' => array(),
		);
	}

	/**
	 * Print the meta description and return the swps_meta_description calls.
	 *
	 * @return array<int, array<int, mixed>>
	 */
	private function filter_calls(): array {
		$sa = ( new ReflectionClass( SWPS_Search_Appearance::class ) )->newInstanceWithoutConstructor();
		ob_start();
		$sa->output_meta_description();
		ob_end_clean();
		return $GLOBALS['swps_meta_desc_filter']['calls']['swps_meta_description'] ?? array();
	}

	public function test_singular_post_without_seo_description_passes_its_id(): void {
		$this->assertSame( array( array( 'A short excerpt.', 7 ) ), $this->filter_calls() );
	}

	public function test_archive_passes_zero(): void {
		$GLOBALS['swps_meta_desc_filter']['view'] = 'category';

		$this->assertSame( array( array( 'All the news.', 0 ) ), $this->filter_calls() );
	}

	/**
	 * Homepage showing the latest posts, with page 42 left in page_for_posts
	 * from an earlier "A static page" setting.
	 */
	private function stale_posts_page( string $show_on_front ): void {
		$GLOBALS['swps_meta_desc_filter']['view']    = 'home';
		$GLOBALS['swps_meta_desc_filter']['options'] = array(
			'show_on_front'               => $show_on_front,
			'page_for_posts'              => 42,
			'swps_desc_template_homepage' => '%%sitename%% homepage description',
		);
		$GLOBALS['swps_meta_desc_filter']['meta']    = array(
			42 => array( '_swps_meta_description' => 'Old Blog page description' ),
		);
	}

	public function test_latest_posts_homepage_ignores_stale_posts_page(): void {
		$this->stale_posts_page( 'posts' );

		$this->assertSame( array( array( 'Example Site homepage description', 0 ) ), $this->filter_calls() );
	}

	public function test_posts_page_uses_its_own_description(): void {
		$this->stale_posts_page( 'page' );

		$this->assertSame( array( array( 'Old Blog page description', 0 ) ), $this->filter_calls() );
	}
}
