<?php
/**
 * JSON-LD BreadcrumbList on term archives includes the parent terms, like
 * the visible trail (#261).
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
class SchemaBreadcrumbTermTest extends TestCase {

	protected function setUp(): void {
		require_once __DIR__ . '/../fixtures/schema-breadcrumbs/stubs.php';
		require_once __DIR__ . '/../fixtures/terms/stubs.php';
		require_once __DIR__ . '/../../includes/class-schema-graph.php';
		require_once __DIR__ . '/../../includes/class-hooks.php';
		require_once __DIR__ . '/../../includes/class-schema.php';
		$GLOBALS['swps_bc']    = array();
		$GLOBALS['swps_terms'] = array(
			'hierarchical' => array(
				'category' => true,
				'topic'    => true,
			),
		);
	}

	private function archive( object $term ): void {
		$GLOBALS['swps_bc']['archive'] = $term->taxonomy;
		$GLOBALS['swps_bc']['queried'] = $term;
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

	public function test_subcategory_archive_includes_parent_categories(): void {
		swps_terms_add( 3, 'category', 'Drinks' );
		swps_terms_add( 4, 'category', 'Coffee', 3 );
		$this->archive( swps_terms_add( 5, 'category', 'Espresso', 4 ) );

		$this->assertSame(
			array(
				array( 'Example', 'https://example.com/' ),
				array( 'Drinks', 'https://example.com/category/3/' ),
				array( 'Coffee', 'https://example.com/category/4/' ),
				array( 'Espresso', 'https://example.com/category/5/' ),
			),
			$this->trail()
		);
	}

	public function test_top_level_category_archive_is_unchanged(): void {
		$this->archive( swps_terms_add( 4, 'category', 'Coffee' ) );

		$this->assertSame(
			array(
				array( 'Example', 'https://example.com/' ),
				array( 'Coffee', 'https://example.com/category/4/' ),
			),
			$this->trail()
		);
	}

	public function test_hierarchical_custom_taxonomy_includes_parent_terms(): void {
		swps_terms_add( 10, 'topic', 'WordPress' );
		$this->archive( swps_terms_add( 11, 'topic', 'Blocks', 10 ) );

		$this->assertSame(
			array(
				array( 'Example', 'https://example.com/' ),
				array( 'WordPress', 'https://example.com/topic/10/' ),
				array( 'Blocks', 'https://example.com/topic/11/' ),
			),
			$this->trail()
		);
	}

	public function test_tag_archive_is_unchanged(): void {
		$this->archive( swps_terms_add( 20, 'post_tag', 'Beans' ) );

		$this->assertSame(
			array(
				array( 'Example', 'https://example.com/' ),
				array( 'Beans', 'https://example.com/post_tag/20/' ),
			),
			$this->trail()
		);
	}
}
