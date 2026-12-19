<?php
/**
 * Tests for mapping Yoast / Rank Math per-post robots meta onto _swps_robots.
 *
 * Pure-PHP, no WordPress. Regression context: the migration never read the
 * per-post robots keys, so every post noindexed in Yoast or Rank Math became
 * indexable (and entered the sitemap) once the old plugin was switched off.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-search-appearance.php';
require_once __DIR__ . '/../../includes/class-migration.php';

/**
 * @covers SWPS_Migration::robots_value
 */
final class MigrationRobotsTest extends TestCase {

	/**
	 * @dataProvider yoast_cases
	 */
	public function test_yoast_robots_map_to_swps_robots( string $noindex, string $nofollow, string $expected ): void {
		$row = array();
		if ( '' !== $noindex ) {
			$row['_yoast_wpseo_meta-robots-noindex'] = $noindex;
		}
		if ( '' !== $nofollow ) {
			$row['_yoast_wpseo_meta-robots-nofollow'] = $nofollow;
		}
		$this->assertSame( $expected, SWPS_Migration::robots_value( $row, 'yoast' ) );
	}

	public static function yoast_cases(): array {
		return array(
			'nothing set'             => array( '', '', '' ),
			'default noindex'         => array( '0', '', '' ),
			'explicit index'          => array( '2', '', '' ),
			'noindex'                 => array( '1', '', 'noindex, follow' ),
			'noindex, follow'         => array( '1', '0', 'noindex, follow' ),
			'nofollow'                => array( '', '1', 'index, nofollow' ),
			'explicit index nofollow' => array( '2', '1', 'index, nofollow' ),
			'noindex nofollow'        => array( '1', '1', 'noindex, nofollow' ),
		);
	}

	/**
	 * @dataProvider rank_math_cases
	 */
	public function test_rank_math_robots_map_to_swps_robots( string $raw, string $expected ): void {
		$row = '' === $raw ? array() : array( 'rank_math_robots' => $raw );
		$this->assertSame( $expected, SWPS_Migration::robots_value( $row, 'rank_math' ) );
	}

	public static function rank_math_cases(): array {
		return array(
			'nothing set'      => array( '', '' ),
			'index'            => array( serialize( array( 'index' ) ), '' ),
			'index follow'     => array( serialize( array( 'index', 'follow' ) ), '' ),
			'noindex'          => array( serialize( array( 'noindex' ) ), 'noindex, follow' ),
			'nofollow'         => array( serialize( array( 'index', 'nofollow' ) ), 'index, nofollow' ),
			'noindex nofollow' => array( serialize( array( 'noindex', 'nofollow', 'noarchive' ) ), 'noindex, nofollow' ),
			'not serialized'   => array( 'noindex', '' ),
			'object refused'   => array( 'O:8:"stdClass":0:{}', '' ),
		);
	}

	public function test_source_keys_are_not_mixed_up(): void {
		$this->assertSame( '', SWPS_Migration::robots_value( array( 'rank_math_robots' => serialize( array( 'noindex' ) ) ), 'yoast' ) );
		$this->assertSame( '', SWPS_Migration::robots_value( array( '_yoast_wpseo_meta-robots-noindex' => '1' ), 'rank_math' ) );
	}
}
