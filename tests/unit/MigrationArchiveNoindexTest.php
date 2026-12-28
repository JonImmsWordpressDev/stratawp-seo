<?php
/**
 * Tests for mapping Yoast / Rank Math author and date archive noindex settings
 * onto swps_noindex_author and swps_noindex_date.
 *
 * Pure-PHP, no WordPress. Regression context: the settings migration skipped
 * both, so archives hidden in Yoast or Rank Math became indexable (and author
 * archives entered the sitemap) once the old plugin was switched off.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-search-appearance.php';
require_once __DIR__ . '/../../includes/class-migration.php';

/**
 * @covers SWPS_Migration::archive_noindex_values
 */
final class MigrationArchiveNoindexTest extends TestCase {

	/**
	 * @dataProvider yoast_cases
	 */
	public function test_yoast_archive_noindex( array $titles, array $expected ): void {
		$this->assertSame( $expected, SWPS_Migration::archive_noindex_values( $titles, 'yoast' ) );
	}

	public static function yoast_cases(): array {
		return array(
			'both noindexed' => array(
				array(
					'noindex-author-wpseo'  => true,
					'noindex-archive-wpseo' => true,
				),
				array(
					'swps_noindex_author' => 1,
					'swps_noindex_date'   => 1,
				),
			),
			'both indexed'   => array(
				array(
					'noindex-author-wpseo'  => false,
					'noindex-archive-wpseo' => false,
				),
				array(
					'swps_noindex_author' => 0,
					'swps_noindex_date'   => 0,
				),
			),
			'only date set'  => array(
				array( 'noindex-archive-wpseo' => true ),
				array( 'swps_noindex_date' => 1 ),
			),
			'neither set'    => array(
				array( 'noindex-post' => true ),
				array(),
			),
		);
	}

	/**
	 * @dataProvider rank_math_cases
	 */
	public function test_rank_math_archive_noindex( array $titles, array $expected ): void {
		$this->assertSame( $expected, SWPS_Migration::archive_noindex_values( $titles, 'rank_math' ) );
	}

	public static function rank_math_cases(): array {
		return array(
			'defaults'                 => array(
				array(
					'author_custom_robots'  => 'on',
					'author_robots'         => array( 'noindex' ),
					'disable_date_archives' => 'on',
					'date_archive_robots'   => array( 'noindex' ),
				),
				array(
					'swps_noindex_author' => 1,
					'swps_noindex_date'   => 1,
				),
			),
			'author robots not custom' => array(
				array(
					'author_custom_robots' => 'off',
					'author_robots'        => array( 'noindex' ),
				),
				array( 'swps_noindex_author' => 0 ),
			),
			'indexed archives'         => array(
				array(
					'author_custom_robots'  => 'on',
					'author_robots'         => array( 'index' ),
					'disable_date_archives' => 'off',
					'date_archive_robots'   => array( 'index', 'follow' ),
				),
				array(
					'swps_noindex_author' => 0,
					'swps_noindex_date'   => 0,
				),
			),
			'disabled date archives'   => array(
				array(
					'disable_date_archives' => 'on',
					'date_archive_robots'   => array( 'index' ),
				),
				array( 'swps_noindex_date' => 1 ),
			),
			'date robots not an array' => array(
				array( 'date_archive_robots' => 'noindex' ),
				array( 'swps_noindex_date' => 0 ),
			),
			'neither set'              => array(
				array( 'pt_post_robots' => array( 'noindex' ) ),
				array(),
			),
		);
	}

	public function test_source_keys_are_not_mixed_up(): void {
		$this->assertSame(
			array(),
			SWPS_Migration::archive_noindex_values(
				array(
					'author_custom_robots' => 'on',
					'author_robots'        => array( 'noindex' ),
				),
				'yoast'
			)
		);
		$this->assertSame( array(), SWPS_Migration::archive_noindex_values( array( 'noindex-author-wpseo' => true ), 'rank_math' ) );
	}
}
