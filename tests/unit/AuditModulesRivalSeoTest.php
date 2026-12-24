<?php
/**
 * The audit canonical and Open Graph modules stand down when another SEO
 * plugin prints those tags, All in One SEO included (#272).
 *
 * Each test runs in a separate process because the rival plugins are detected
 * by constants, and the stubs replace WordPress functions that other suite
 * files stub differently.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class AuditModulesRivalSeoTest extends TestCase {

	protected function setUp(): void {
		require_once __DIR__ . '/../fixtures/audit-rival-seo/stubs.php';
		require_once __DIR__ . '/../../includes/audit/class-canonical-module.php';
		require_once __DIR__ . '/../../includes/audit/class-opengraph-module.php';
	}

	private function output( callable $callback ): string {
		ob_start();
		$callback();
		return (string) ob_get_clean();
	}

	public function test_canonical_is_printed_without_a_rival_plugin(): void {
		$this->assertStringContainsString(
			'<link rel="canonical" href="https://example.com/hello-world/" />',
			$this->output( array( SWPS_Canonical_Module::class, 'output_canonical' ) )
		);
	}

	public function test_canonical_stands_down_for_aioseo(): void {
		define( 'AIOSEO_VERSION', '4.0.0' );

		$this->assertSame( '', $this->output( array( SWPS_Canonical_Module::class, 'output_canonical' ) ) );
	}

	public function test_canonical_stands_down_for_rank_math_constant(): void {
		define( 'RANK_MATH_VERSION', '1.0.0' );

		$this->assertSame( '', $this->output( array( SWPS_Canonical_Module::class, 'output_canonical' ) ) );
	}

	public function test_opengraph_stands_down_for_aioseo(): void {
		define( 'AIOSEO_VERSION', '4.0.0' );

		$this->assertSame( '', $this->output( array( SWPS_OpenGraph_Module::class, 'output_meta_tags' ) ) );
	}

	public function test_opengraph_stands_down_for_rank_math_constant(): void {
		define( 'RANK_MATH_VERSION', '1.0.0' );

		$this->assertSame( '', $this->output( array( SWPS_OpenGraph_Module::class, 'output_meta_tags' ) ) );
	}
}
