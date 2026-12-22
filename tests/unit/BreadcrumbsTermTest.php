<?php
/**
 * The visible breadcrumb trail on term archives: parent categories, and
 * parent terms of hierarchical custom taxonomies (#261).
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
class BreadcrumbsTermTest extends TestCase {

	protected function setUp(): void {
		require_once __DIR__ . '/../fixtures/breadcrumbs/stubs.php';
		require_once __DIR__ . '/../fixtures/terms/stubs.php';
		require_once __DIR__ . '/../../includes/class-hooks.php';
		require_once __DIR__ . '/../../includes/class-breadcrumbs.php';
		$GLOBALS['swps_crumbs'] = array( 'options' => array() );
		$GLOBALS['swps_terms']  = array(
			'hierarchical' => array(
				'category' => true,
				'topic'    => true,
			),
		);
	}

	/** @return array<int, array{0:string,1:string}> label/url pairs. */
	private function crumbs( object $term ): array {
		$GLOBALS['swps_crumbs']['term'] = $term;
		$crumbs                         = ( new ReflectionClass( 'SWPS_Breadcrumbs' ) )->newInstanceWithoutConstructor();
		$method                         = new ReflectionMethod( 'SWPS_Breadcrumbs', 'build_crumbs' );
		$method->setAccessible( true );
		return array_map(
			static fn( $crumb ) => array( $crumb['label'], $crumb['url'] ),
			$method->invoke( $crumbs )
		);
	}

	public function test_subcategory_archive_lists_parent_categories(): void {
		swps_terms_add( 3, 'category', 'Drinks' );
		swps_terms_add( 4, 'category', 'Coffee', 3 );

		$this->assertSame(
			array(
				array( 'Home', 'https://example.test/' ),
				array( 'Drinks', 'https://example.com/category/3/' ),
				array( 'Coffee', 'https://example.com/category/4/' ),
				array( 'Espresso', '' ),
			),
			$this->crumbs( swps_terms_add( 5, 'category', 'Espresso', 4 ) )
		);
	}

	public function test_hierarchical_custom_taxonomy_lists_parent_terms(): void {
		swps_terms_add( 10, 'topic', 'WordPress' );

		$this->assertSame(
			array(
				array( 'Home', 'https://example.test/' ),
				array( 'WordPress', 'https://example.com/topic/10/' ),
				array( 'Blocks', '' ),
			),
			$this->crumbs( swps_terms_add( 11, 'topic', 'Blocks', 10 ) )
		);
	}

	public function test_flat_custom_taxonomy_has_no_parent_crumbs(): void {
		$GLOBALS['swps_terms']['hierarchical']['topic'] = false;
		swps_terms_add( 10, 'topic', 'WordPress' );

		$this->assertSame(
			array(
				array( 'Home', 'https://example.test/' ),
				array( 'Blocks', '' ),
			),
			$this->crumbs( swps_terms_add( 11, 'topic', 'Blocks', 10 ) )
		);
	}
}
