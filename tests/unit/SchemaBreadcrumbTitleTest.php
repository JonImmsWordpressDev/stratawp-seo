<?php
/**
 * JSON-LD BreadcrumbList honors the Breadcrumb Title on posts and pages (#256).
 *
 * Each test runs in a separate process because the stubs replace WordPress
 * conditionals that other suite files stub differently.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class SchemaBreadcrumbTitleTest extends TestCase {

	protected function setUp(): void {
		require_once __DIR__ . '/../fixtures/schema-breadcrumbs/stubs.php';
		require_once __DIR__ . '/../../includes/class-schema-graph.php';
		require_once __DIR__ . '/../../includes/class-hooks.php';
		require_once __DIR__ . '/../../includes/class-schema.php';
		$GLOBALS['swps_bc'] = array();
	}

	/** @return string[]|null crumb names, or null when no node. */
	private function names(): ?array {
		$schema = ( new ReflectionClass( 'SWPS_Schema' ) )->newInstanceWithoutConstructor();
		$method = new ReflectionMethod( 'SWPS_Schema', 'add_breadcrumb_node' );
		$method->setAccessible( true );
		$graph = new SWPS_Schema_Graph();
		$method->invoke( $schema, $graph );

		foreach ( $graph->get_nodes() as $node ) {
			if ( 'BreadcrumbList' === ( $node['@type'] ?? '' ) ) {
				return array_map( static fn( $item ) => $item['name'], $node['itemListElement'] );
			}
		}
		return null;
	}

	public function test_page_uses_breadcrumb_title(): void {
		$GLOBALS['swps_bc']['post']                              = swps_bc_post( 9, 'page', 'Our Full Pricing and Plans Page' );
		$GLOBALS['swps_bc']['meta'][9]['_swps_breadcrumb_title'] = 'Pricing';

		$this->assertSame( array( 'Example', 'Pricing' ), $this->names() );
	}

	public function test_page_without_breadcrumb_title_uses_title(): void {
		$GLOBALS['swps_bc']['post'] = swps_bc_post( 9, 'page', 'Our Full Pricing and Plans Page' );

		$this->assertSame( array( 'Example', 'Our Full Pricing and Plans Page' ), $this->names() );
	}

	public function test_page_whitespace_breadcrumb_title_falls_back_to_title(): void {
		$GLOBALS['swps_bc']['post']                              = swps_bc_post( 9, 'page', 'Pricing and Plans' );
		$GLOBALS['swps_bc']['meta'][9]['_swps_breadcrumb_title'] = '   ';

		$this->assertSame( array( 'Example', 'Pricing and Plans' ), $this->names() );
	}

	public function test_post_uses_breadcrumb_title(): void {
		$GLOBALS['swps_bc']['post']                              = swps_bc_post( 5, 'post', 'How we cut our page weight in half' );
		$GLOBALS['swps_bc']['meta'][5]['_swps_breadcrumb_title'] = 'Page weight';

		$this->assertSame( array( 'Example', 'Page weight' ), $this->names() );
	}

	public function test_post_without_breadcrumb_title_uses_title(): void {
		$GLOBALS['swps_bc']['post'] = swps_bc_post( 5, 'post', 'How we cut our page weight in half' );

		$this->assertSame( array( 'Example', 'How we cut our page weight in half' ), $this->names() );
	}

	public function test_page_ancestors_keep_their_titles(): void {
		swps_bc_post( 1, 'page', 'About' );
		$GLOBALS['swps_bc']['meta'][1]['_swps_breadcrumb_title'] = 'Us';
		$GLOBALS['swps_bc']['post']                              = swps_bc_post( 2, 'page', 'Our Team', 1 );
		$GLOBALS['swps_bc']['meta'][2]['_swps_breadcrumb_title'] = 'Team';

		$this->assertSame( array( 'Example', 'About', 'Team' ), $this->names() );
	}
}
