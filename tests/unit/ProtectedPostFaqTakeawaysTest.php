<?php
/**
 * Password-protected posts must not print their generated FAQ or Key
 * Takeaways in the schema @graph (#384).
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
class ProtectedPostFaqTakeawaysTest extends TestCase {

	protected function setUp(): void {
		require_once __DIR__ . '/../fixtures/protected-post/stubs.php';
		require_once __DIR__ . '/../fixtures/protected-post/aeo-stubs.php';
		require_once __DIR__ . '/../fixtures/protected-post/graph-stubs.php';

		$faq = array(
			'@context'   => 'https://schema.org',
			'@type'      => 'FAQPage',
			'mainEntity' => array(
				array(
					'@type'          => 'Question',
					'name'           => 'When does the course start?',
					'acceptedAnswer' => array(
						'@type' => 'Answer',
						'text'  => 'The course starts March 3.',
					),
				),
			),
		);
		$meta = array(
			'_swps_faq_schema'    => $faq,
			'_swps_key_takeaways' => array( 'Enrolment closes on February 20.' ),
		);

		$GLOBALS['swps_protected'] = array(
			'posts' => array(
				1 => new WP_Post( array( 'ID' => 1 ) ),
				2 => new WP_Post( array(
					'ID'            => 2,
					'post_password' => 'secret',
				) ),
			),
			'meta'  => array(
				1 => $meta,
				2 => $meta,
			),
		);

		require_once __DIR__ . '/../../includes/class-hooks.php';
		require_once __DIR__ . '/../../includes/class-schema-graph.php';
		require_once __DIR__ . '/../../includes/class-schema.php';
	}

	/**
	 * Run the FAQ and takeaways node builders for one post.
	 *
	 * @param int $id Post ID.
	 * @return array Graph nodes.
	 */
	private function nodes_for( int $id ): array {
		$GLOBALS['swps_protected']['queried'] = $id;

		$ref    = new ReflectionClass( SWPS_Schema::class );
		$schema = $ref->newInstanceWithoutConstructor();
		$graph  = new SWPS_Schema_Graph();

		foreach ( array( 'add_faq_node', 'add_takeaways_node' ) as $method ) {
			$m = $ref->getMethod( $method );
			$m->setAccessible( true );
			$m->invoke( $schema, $graph );
		}

		return $graph->get_nodes();
	}

	public function test_public_post_gets_faq_and_takeaways_nodes(): void {
		$nodes = $this->nodes_for( 1 );
		$json  = (string) json_encode( $nodes );

		$this->assertSame( array( 'FAQPage', 'ItemList' ), array_column( $nodes, '@type' ) );
		$this->assertStringContainsString( 'The course starts March 3.', $json );
		$this->assertStringContainsString( 'Enrolment closes on February 20.', $json );
	}

	public function test_protected_post_gets_neither_node(): void {
		$this->assertSame( array(), $this->nodes_for( 2 ) );
	}
}
