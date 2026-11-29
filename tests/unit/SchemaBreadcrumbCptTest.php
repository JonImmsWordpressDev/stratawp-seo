<?php
/**
 * JSON-LD BreadcrumbList on single custom post type pages (#174).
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
class SchemaBreadcrumbCptTest extends TestCase {

	protected function setUp(): void {
		require_once __DIR__ . '/../fixtures/schema-breadcrumbs/stubs.php';
		require_once __DIR__ . '/../../includes/class-schema-graph.php';
		require_once __DIR__ . '/../../includes/class-hooks.php';
		require_once __DIR__ . '/../../includes/class-schema.php';
		$GLOBALS['swps_bc'] = array();
	}

	private function post_type( string $name, string $label, bool $has_archive, bool $hierarchical = false ): void {
		$GLOBALS['swps_bc']['post_type'][ $name ] = (object) array(
			'has_archive'  => $has_archive,
			'hierarchical' => $hierarchical,
			'labels'       => (object) array( 'name' => $label ),
		);
	}

	/** @return array<int, array{0:string,1:string}>|null name/url pairs, or null when no node. */
	private function trail(): ?array {
		$schema = ( new ReflectionClass( 'SWPS_Schema' ) )->newInstanceWithoutConstructor();
		$method = new ReflectionMethod( 'SWPS_Schema', 'add_breadcrumb_node' );
		$method->setAccessible( true );
		$graph = new SWPS_Schema_Graph();
		$method->invoke( $schema, $graph );

		foreach ( $graph->get_nodes() as $node ) {
			if ( 'BreadcrumbList' === ( $node['@type'] ?? '' ) ) {
				return array_map(
					static fn( $item ) => array( $item['name'], $item['item'] ),
					$node['itemListElement']
				);
			}
		}
		return null;
	}

	public function test_cpt_with_archive_gets_archive_crumb(): void {
		$this->post_type( 'project', 'Projects', true );
		$GLOBALS['swps_bc']['post'] = swps_bc_post( 7, 'project', 'Widget' );

		$this->assertSame(
			array(
				array( 'Example', 'https://example.com/' ),
				array( 'Projects', 'https://example.com/project/' ),
				array( 'Widget', 'https://example.com/project/7/' ),
			),
			$this->trail()
		);
	}

	public function test_cpt_without_archive_skips_archive_crumb(): void {
		$this->post_type( 'project', 'Projects', false );
		$GLOBALS['swps_bc']['post'] = swps_bc_post( 7, 'project', 'Widget' );

		$this->assertSame(
			array(
				array( 'Example', 'https://example.com/' ),
				array( 'Widget', 'https://example.com/project/7/' ),
			),
			$this->trail()
		);
	}

	public function test_hierarchical_cpt_includes_parent_chain(): void {
		$this->post_type( 'doc', 'Docs', true, true );
		swps_bc_post( 1, 'doc', 'Guide' );
		swps_bc_post( 2, 'doc', 'Install', 1 );
		$GLOBALS['swps_bc']['post'] = swps_bc_post( 3, 'doc', 'Requirements', 2 );

		$this->assertSame(
			array(
				array( 'Example', 'https://example.com/' ),
				array( 'Docs', 'https://example.com/doc/' ),
				array( 'Guide', 'https://example.com/doc/1/' ),
				array( 'Install', 'https://example.com/doc/2/' ),
				array( 'Requirements', 'https://example.com/doc/3/' ),
			),
			$this->trail()
		);
	}

	public function test_cpt_uses_breadcrumb_title_override(): void {
		$this->post_type( 'project', 'Projects', false );
		$GLOBALS['swps_bc']['post']                                   = swps_bc_post( 7, 'project', 'Widget: the long title' );
		$GLOBALS['swps_bc']['meta'][7]['_swps_breadcrumb_title'] = 'Widget';

		$this->assertSame( 'Widget', $this->trail()[1][0] );
	}

	public function test_page_trail_is_unchanged(): void {
		$this->post_type( 'page', 'Pages', false, true );
		swps_bc_post( 1, 'page', 'About' );
		$GLOBALS['swps_bc']['post'] = swps_bc_post( 2, 'page', 'Team', 1 );

		$this->assertSame(
			array(
				array( 'Example', 'https://example.com/' ),
				array( 'About', 'https://example.com/page/1/' ),
				array( 'Team', 'https://example.com/page/2/' ),
			),
			$this->trail()
		);
	}
}
