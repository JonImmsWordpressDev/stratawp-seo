<?php
/**
 * Password-protected posts must not print their stored AEO schema (#226).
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
class ProtectedPostAeoSchemaTest extends TestCase {

	protected function setUp(): void {
		require_once __DIR__ . '/../fixtures/protected-post/stubs.php';
		require_once __DIR__ . '/../fixtures/protected-post/aeo-stubs.php';

		$content = '<h2>When does the course start?</h2><p>The course starts March 3.</p>';
		$faq     = json_encode(
			array(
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
			)
		);

		$GLOBALS['swps_protected'] = array(
			'posts' => array(
				1 => new WP_Post( array(
					'ID'            => 1,
					'post_password' => '',
					'post_content'  => $content,
				) ),
				2 => new WP_Post( array(
					'ID'            => 2,
					'post_password' => 'secret',
					'post_content'  => $content,
				) ),
			),
			'meta'  => array(
				1 => array(
					'_swps_aeo_schema_type' => 'faqpage',
					'_swps_aeo_schema_json' => $faq,
				),
				2 => array(
					'_swps_aeo_schema_type' => 'faqpage',
					'_swps_aeo_schema_json' => $faq,
				),
			),
		);

		require_once __DIR__ . '/../../includes/class-hooks.php';
		require_once __DIR__ . '/../../includes/class-schema-graph.php';
		require_once __DIR__ . '/../../includes/class-schema.php';
	}

	private function render_aeo( int $id ): string {
		$GLOBALS['swps_protected']['queried'] = $id;
		$schema = ( new ReflectionClass( SWPS_Schema::class ) )->newInstanceWithoutConstructor();

		ob_start();
		$schema->maybe_render_aeo_schema();
		return (string) ob_get_clean();
	}

	public function test_public_post_prints_its_aeo_schema(): void {
		$out = $this->render_aeo( 1 );

		$this->assertStringContainsString( 'application/ld+json', $out );
		$this->assertStringContainsString( 'The course starts March 3.', $out );
	}

	public function test_protected_post_prints_no_aeo_schema(): void {
		$this->assertSame( '', $this->render_aeo( 2 ) );
	}
}
