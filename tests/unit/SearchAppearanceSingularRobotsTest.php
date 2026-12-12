<?php
/**
 * Post-type noindex against a post's own Robots Meta (#198).
 *
 * Runs core's robots array through Search Appearance and then the Meta
 * Editor, the same order WordPress applies them on a singular view. Each test
 * runs in a separate process because the stubs replace WordPress functions
 * that other suite files stub differently.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class SearchAppearanceSingularRobotsTest extends TestCase {

	protected function setUp(): void {
		require_once __DIR__ . '/../fixtures/singular-robots/stubs.php';
		require_once __DIR__ . '/../../includes/class-hooks.php';
		require_once __DIR__ . '/../../includes/class-search-appearance.php';
		require_once __DIR__ . '/../../includes/class-meta-editor.php';
		$GLOBALS['swps_singular_robots'] = array(
			'post_meta' => array(),
			'options'   => array( 'swps_noindex_post' => 1 ),
		);
	}

	private function robots( string $post_robots ): array {
		$GLOBALS['swps_singular_robots']['post_meta']['_swps_robots'] = $post_robots;

		$sa = ( new ReflectionClass( SWPS_Search_Appearance::class ) )->newInstanceWithoutConstructor();
		$me = ( new ReflectionClass( SWPS_Meta_Editor::class ) )->newInstanceWithoutConstructor();

		$robots = $me->filter_robots( $sa->filter_robots( array( 'max-image-preview' => 'large' ) ) );
		ksort( $robots );

		return $robots;
	}

	public function test_default_post_gets_post_type_noindex(): void {
		$this->assertSame(
			array( 'follow' => true, 'max-image-preview' => 'large', 'noindex' => true ),
			$this->robots( '' )
		);
	}

	public function test_index_nofollow_keeps_post_type_noindex(): void {
		$this->assertSame(
			array( 'max-image-preview' => 'large', 'nofollow' => true, 'noindex' => true ),
			$this->robots( 'index, nofollow' ),
			'a per-post nofollow must not drop the post-type noindex, and must not be paired with follow'
		);
	}

	public function test_post_noindex_nofollow_is_kept(): void {
		$this->assertSame(
			array( 'max-image-preview' => 'large', 'nofollow' => true, 'noindex' => true ),
			$this->robots( 'noindex, nofollow' )
		);
	}

	public function test_post_type_not_noindexed_leaves_post_value_alone(): void {
		$GLOBALS['swps_singular_robots']['options'] = array();

		$this->assertSame(
			array( 'max-image-preview' => 'large', 'nofollow' => true ),
			$this->robots( 'index, nofollow' )
		);
	}
}
