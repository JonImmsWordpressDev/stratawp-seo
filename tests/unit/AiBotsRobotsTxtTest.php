<?php
/**
 * Allowed AI bots keep the User-agent: * rules in robots.txt; only blocked
 * bots get a group of their own (#254).
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'add_action' ) ) {
	function add_action( ...$args ) {}
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( ...$args ) {}
}
if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value, ...$args ) {
		return $value;
	}
}
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $option, $default_value = false ) {
		return $GLOBALS['swps_test_options'][ $option ] ?? $default_value;
	}
}

require_once __DIR__ . '/../../includes/class-ai-bots.php';

class AiBotsRobotsTxtTest extends TestCase {

	private const CORE = "User-agent: *\nDisallow: /wp-admin/\nAllow: /wp-admin/admin-ajax.php\n";

	protected function setUp(): void {
		$GLOBALS['swps_test_options'] = array();
	}

	/**
	 * User-agent tokens that have a group of their own.
	 *
	 * @return string[]
	 */
	private function group_agents( string $robots ): array {
		preg_match_all( '/^User-agent:\s*(\S+)/mi', $robots, $m );
		return $m[1];
	}

	public function test_default_writes_no_group_for_allowed_bots(): void {
		$out = ( new SWPS_AI_Bots() )->filter_robots_txt( self::CORE, 1 );

		$this->assertStringStartsWith( self::CORE, $out );
		$this->assertSame( array( '*' ), $this->group_agents( $out ) );
		$this->assertStringNotContainsString( "Allow: /\n", str_replace( 'Allow: /wp-admin/admin-ajax.php', '', $out ) );
		$this->assertStringContainsString( 'GPTBot', $out );
		$this->assertStringContainsString( 'ClaudeBot', $out );
	}

	public function test_saved_mix_blocks_only_unchecked_bots(): void {
		$GLOBALS['swps_test_options']['swps_ai_bots_allowed'] = array( 'gptbot', 'claudebot' );

		$out = ( new SWPS_AI_Bots() )->filter_robots_txt( self::CORE, 1 );

		$agents = $this->group_agents( $out );
		$this->assertNotContains( 'GPTBot', $agents );
		$this->assertNotContains( 'ClaudeBot', $agents );
		$this->assertContains( 'CCBot', $agents );
		$this->assertContains( 'Bytespider', $agents );
		$this->assertCount( count( SWPS_AI_Bots::KNOWN_BOTS ) - 2 + 1, $agents );
		$this->assertStringContainsString( "User-agent: CCBot\nDisallow: /\n", $out );
		$this->assertMatchesRegularExpression( '/^# Allowed.*GPTBot, ClaudeBot$/m', $out );
	}

	public function test_custom_disallow_lines_still_apply_to_allowed_bots(): void {
		$robots = self::CORE . "Disallow: /private/\nDisallow: /checkout/\n";

		$out = ( new SWPS_AI_Bots() )->filter_robots_txt( $robots, 1 );

		// The only group an allowed bot can match is *, which keeps every Disallow.
		$this->assertSame( array( '*' ), $this->group_agents( $out ) );
		$this->assertStringContainsString( "Disallow: /private/\nDisallow: /checkout/\n", $out );
	}

	public function test_all_unchecked_blocks_every_known_bot(): void {
		$GLOBALS['swps_test_options']['swps_ai_bots_allowed'] = array();

		$out = ( new SWPS_AI_Bots() )->filter_robots_txt( self::CORE, 1 );

		$this->assertCount( count( SWPS_AI_Bots::KNOWN_BOTS ) + 1, $this->group_agents( $out ) );
		$this->assertStringNotContainsString( '# Allowed', $out );
	}

	public function test_private_site_is_left_alone(): void {
		$this->assertSame( self::CORE, ( new SWPS_AI_Bots() )->filter_robots_txt( self::CORE, 0 ) );
	}
}
