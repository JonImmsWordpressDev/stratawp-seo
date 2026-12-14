<?php
/**
 * Password-protected posts must not leak their body into descriptions (#196).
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
class ProtectedPostDescriptionTest extends TestCase {

	protected function setUp(): void {
		require_once __DIR__ . '/../fixtures/protected-post/stubs.php';

		$GLOBALS['swps_protected'] = array(
			'posts' => array(
				1 => new WP_Post( array(
					'ID'            => 1,
					'post_password' => '',
					'post_excerpt'  => '',
					'post_content'  => 'Public body text.',
				) ),
				2 => new WP_Post( array(
					'ID'            => 2,
					'post_password' => 'secret',
					'post_excerpt'  => 'Hand written excerpt.',
					'post_content'  => 'Hidden body text.',
				) ),
			),
			'meta'  => array(),
		);

		require_once __DIR__ . '/../../includes/class-hooks.php';
		require_once __DIR__ . '/../../includes/class-meta-editor.php';
		require_once __DIR__ . '/../../includes/class-audit-module.php';
		require_once __DIR__ . '/../../includes/audit/class-opengraph-module.php';
	}

	private function og_description( int $id ): string {
		$method = new ReflectionMethod( SWPS_OpenGraph_Module::class, 'get_description' );
		$method->setAccessible( true );
		return $method->invoke( null, $GLOBALS['swps_protected']['posts'][ $id ] );
	}

	public function test_is_protected_accepts_objects_and_ids(): void {
		$this->assertFalse( SWPS_Hooks::is_protected( 1 ) );
		$this->assertTrue( SWPS_Hooks::is_protected( 2 ) );
		$this->assertTrue( SWPS_Hooks::is_protected( $GLOBALS['swps_protected']['posts'][2] ) );
		$this->assertFalse( SWPS_Hooks::is_protected( null ) );
		$this->assertFalse( SWPS_Hooks::is_protected( 99 ) );
	}

	public function test_meta_editor_excerpt_fallback_is_empty_for_protected_posts(): void {
		$this->assertSame( 'Public body text.', SWPS_Meta_Editor::excerpt_fallback( 1 ) );
		$this->assertSame( '', SWPS_Meta_Editor::excerpt_fallback( 2 ) );
	}

	public function test_audit_og_description_never_uses_protected_body_or_excerpt(): void {
		$this->assertSame( 'Public body text.', $this->og_description( 1 ) );
		$this->assertSame( '', $this->og_description( 2 ) );
	}

	public function test_audit_og_description_keeps_a_stored_description_for_protected_posts(): void {
		$GLOBALS['swps_protected']['meta'][2]['_swps_social_description'] = 'Members-only guide.';

		$this->assertSame( 'Members-only guide.', $this->og_description( 2 ) );
	}
}
