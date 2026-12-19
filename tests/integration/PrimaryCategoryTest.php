<?php
/**
 * Breadcrumbs and %%primary_category%% in titles name the same category,
 * whether the primary was set in Yoast or Rank Math (#233).
 *
 * @package StrataWP_SEO
 */

class PrimaryCategoryTest extends WP_UnitTestCase {

	/**
	 * A post in "Guides" and "WordPress" with WordPress as primary under $meta_key.
	 */
	private function post_with_primary( string $meta_key ): int {
		$guides    = self::factory()->category->create( array( 'name' => 'Guides' ) );
		$wordpress = self::factory()->category->create( array( 'name' => 'WordPress' ) );
		$post_id   = self::factory()->post->create( array( 'post_category' => array( $guides, $wordpress ) ) );
		update_post_meta( $post_id, $meta_key, (string) $wordpress );
		return $post_id;
	}

	private function breadcrumbs_html(): string {
		ob_start();
		( new SWPS_Breadcrumbs() )->render();
		return (string) ob_get_clean();
	}

	public function test_yoast_primary_category_in_breadcrumbs_and_title(): void {
		$post_id = $this->post_with_primary( '_yoast_wpseo_primary_category' );
		$this->go_to( get_permalink( $post_id ) );

		$this->assertSame( 'WordPress', SWPS_Hooks::primary_category( get_post( $post_id ) )->name );
		$this->assertSame( 'WordPress', SWPS_Search_Appearance::resolve_variables( '%%primary_category%%' ) );
		$this->assertStringContainsString( 'WordPress', $this->breadcrumbs_html() );
		$this->assertStringNotContainsString( 'Guides', $this->breadcrumbs_html() );
	}

	public function test_rank_math_primary_category_in_breadcrumbs_and_title(): void {
		$post_id = $this->post_with_primary( 'rank_math_primary_category' );
		$this->go_to( get_permalink( $post_id ) );

		$this->assertSame( 'WordPress', SWPS_Search_Appearance::resolve_variables( '%%category%%' ) );
		$this->assertStringContainsString( 'WordPress', $this->breadcrumbs_html() );
		$this->assertStringNotContainsString( 'Guides', $this->breadcrumbs_html() );
	}

	public function test_primary_category_the_post_left_falls_back(): void {
		$guides  = self::factory()->category->create( array( 'name' => 'Guides' ) );
		$other   = self::factory()->category->create( array( 'name' => 'Elsewhere' ) );
		$post_id = self::factory()->post->create( array( 'post_category' => array( $guides ) ) );
		update_post_meta( $post_id, '_yoast_wpseo_primary_category', (string) $other );

		$this->assertSame( 'Guides', SWPS_Hooks::primary_category( get_post( $post_id ) )->name );
	}
}
