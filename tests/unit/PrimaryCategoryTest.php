<?php
/**
 * Primary category resolution shared by breadcrumbs, schema and %%category%% (#233).
 *
 * Pure-PHP, no WordPress: covers SWPS_Hooks::pick_primary_category().
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-hooks.php';

/**
 * @covers SWPS_Hooks::pick_primary_category
 */
final class PrimaryCategoryTest extends TestCase {

	private function categories(): array {
		return array(
			(object) array( 'term_id' => 3, 'name' => 'Guides' ),
			(object) array( 'term_id' => 7, 'name' => 'WordPress' ),
		);
	}

	private function pick( array $candidates ): ?string {
		$category = SWPS_Hooks::pick_primary_category( $this->categories(), $candidates );
		return $category ? $category->name : null;
	}

	public function test_no_primary_falls_back_to_the_first_category(): void {
		$this->assertSame( 'Guides', $this->pick( array( '', '' ) ) );
	}

	public function test_yoast_primary_is_used(): void {
		$this->assertSame( 'WordPress', $this->pick( array( '7', '' ) ) );
	}

	public function test_rank_math_primary_is_used(): void {
		$this->assertSame( 'WordPress', $this->pick( array( '', '7' ) ) );
	}

	public function test_yoast_wins_over_rank_math(): void {
		$this->assertSame( 'Guides', $this->pick( array( '3', '7' ) ) );
	}

	public function test_a_category_the_post_left_is_ignored(): void {
		$this->assertSame( 'Guides', $this->pick( array( '99', '' ) ) );
		$this->assertSame( 'WordPress', $this->pick( array( '99', '7' ) ) );
	}

	public function test_non_numeric_values_are_ignored(): void {
		$this->assertSame( 'Guides', $this->pick( array( 'abc', array( 7 ) ) ) );
	}

	public function test_no_categories_gives_null(): void {
		$this->assertNull( SWPS_Hooks::pick_primary_category( array(), array( '7' ) ) );
	}
}
