<?php
/**
 * Crawler blocking reads the allowed-bots option as a flat list of bot keys,
 * the shape the settings sanitizer saves (#271).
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
class CrawlerEnforcementAllowedBotsTest extends TestCase {

	protected function setUp(): void {
		require_once __DIR__ . '/../fixtures/crawler-enforcement/stubs.php';
		require_once __DIR__ . '/../../includes/class-ai-bots.php';
		require_once __DIR__ . '/../../includes/class-crawler-enforcement.php';
		$GLOBALS['swps_crawler_enforcement_options'] = array();
	}

	private function is_user_blocked( string $bot_key ): bool {
		$enforcement = ( new ReflectionClass( SWPS_Crawler_Enforcement::class ) )->newInstanceWithoutConstructor();
		$method      = new ReflectionMethod( SWPS_Crawler_Enforcement::class, 'is_user_blocked' );
		$method->setAccessible( true );
		return $method->invoke( $enforcement, $bot_key );
	}

	public function test_allowed_bot_in_saved_list_is_not_blocked(): void {
		$GLOBALS['swps_crawler_enforcement_options']['swps_ai_bots_allowed'] = array( 'gptbot', 'claudebot' );

		$this->assertFalse( $this->is_user_blocked( 'gptbot' ) );
		$this->assertFalse( $this->is_user_blocked( 'claudebot' ) );
	}

	public function test_known_bot_missing_from_saved_list_is_blocked(): void {
		$GLOBALS['swps_crawler_enforcement_options']['swps_ai_bots_allowed'] = array( 'gptbot' );

		$this->assertTrue( $this->is_user_blocked( 'claudebot' ) );
	}

	public function test_empty_saved_list_blocks_every_known_bot(): void {
		$GLOBALS['swps_crawler_enforcement_options']['swps_ai_bots_allowed'] = array();

		$this->assertTrue( $this->is_user_blocked( 'gptbot' ) );
	}

	public function test_unsaved_option_blocks_nothing(): void {
		$this->assertFalse( $this->is_user_blocked( 'gptbot' ) );
	}

	public function test_bot_outside_the_ai_list_is_never_user_blocked(): void {
		$GLOBALS['swps_crawler_enforcement_options']['swps_ai_bots_allowed'] = array();

		$this->assertFalse( $this->is_user_blocked( 'googlebot' ) );
	}
}
