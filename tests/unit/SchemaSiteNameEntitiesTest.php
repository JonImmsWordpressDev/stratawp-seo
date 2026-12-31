<?php
/**
 * The schema WebSite, Organization and Person names are decoded like every
 * other JSON-LD text field, so "Tom & Jerry's" is not emitted as
 * "Tom &amp; Jerry&#039;s" (#424).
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
class SchemaSiteNameEntitiesTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['swps_names'] = array( 'options' => array() );

		require_once __DIR__ . '/../fixtures/schema-site-name/stubs.php';
		require_once __DIR__ . '/../../includes/class-schema-graph.php';
		require_once __DIR__ . '/../../includes/class-hooks.php';
		require_once __DIR__ . '/../../includes/class-author-profile.php';
		require_once __DIR__ . '/../../includes/class-schema.php';
	}

	/** @return array<string,array> nodes keyed by @type. */
	private function nodes( string ...$methods ): array {
		$schema = ( new ReflectionClass( 'SWPS_Schema' ) )->newInstanceWithoutConstructor();
		$graph  = new SWPS_Schema_Graph();
		foreach ( $methods as $name ) {
			$method = new ReflectionMethod( 'SWPS_Schema', $name );
			$method->setAccessible( true );
			$method->invoke( $schema, $graph );
		}
		$out = array();
		foreach ( $graph->get_nodes() as $node ) {
			$out[ $node['@type'] ] = $node;
		}
		return $out;
	}

	public function test_website_and_organization_names_are_decoded(): void {
		$nodes = $this->nodes( 'add_organization_node', 'add_website_node' );

		$this->assertSame( "Tom & Jerry's Garage", $nodes['WebSite']['name'] );
		$this->assertSame( "Tom & Jerry's Garage", $nodes['Organization']['name'] );
	}

	public function test_schema_name_setting_is_decoded_too(): void {
		$GLOBALS['swps_names']['options']['swps_schema_name'] = 'Smith &amp; Sons';

		$nodes = $this->nodes( 'add_organization_node', 'add_website_node' );

		$this->assertSame( 'Smith & Sons', $nodes['WebSite']['name'] );
		$this->assertSame( 'Smith & Sons', $nodes['Organization']['name'] );
	}

	public function test_person_display_name_is_decoded(): void {
		$author               = new WP_User();
		$author->ID           = 3;
		$author->display_name = 'Se&#241;or O&#039;Brien';

		$schema = ( new ReflectionClass( 'SWPS_Schema' ) )->newInstanceWithoutConstructor();
		$method = new ReflectionMethod( 'SWPS_Schema', 'build_person_node' );
		$method->setAccessible( true );
		$node = $method->invoke( $schema, $author );

		$this->assertSame( "Se\u{f1}or O'Brien", $node['name'] );
	}
}
