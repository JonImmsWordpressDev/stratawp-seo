<?php
/**
 * The attachment pages setting (#332): the option sanitizer and the mapping
 * of the Yoast / Rank Math attachment redirect settings onto it.
 *
 * Pure-PHP, no WordPress.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-search-appearance.php';
require_once __DIR__ . '/../../includes/class-migration.php';

/**
 * @covers SWPS_Search_Appearance::sanitize_attachment_pages
 * @covers SWPS_Migration::attachment_pages_value
 */
final class AttachmentPagesSettingTest extends TestCase {

	/**
	 * @dataProvider sanitize_cases
	 *
	 * @param mixed $value Raw value.
	 */
	public function test_sanitize_returns_one_of_the_three_modes( $value, string $expected ): void {
		$this->assertSame( $expected, SWPS_Search_Appearance::sanitize_attachment_pages( $value ) );
	}

	public static function sanitize_cases(): array {
		return array(
			'file'           => array( 'file', 'file' ),
			'parent'         => array( 'parent', 'parent' ),
			'none'           => array( 'none', 'none' ),
			'empty string'   => array( '', 'file' ),
			'unknown string' => array( 'redirect', 'file' ),
			'wrong case'     => array( 'Parent', 'file' ),
			'unset option'   => array( false, 'file' ),
			'null'           => array( null, 'file' ),
			'zero'           => array( 0, 'file' ),
			'true'           => array( true, 'file' ),
			'array'          => array( array( 'none' ), 'file' ),
		);
	}

	/**
	 * @dataProvider migration_cases
	 */
	public function test_source_setting_maps_to_a_mode( array $options, string $source, string $expected ): void {
		$this->assertSame( $expected, SWPS_Migration::attachment_pages_value( $options, $source ) );
	}

	public static function migration_cases(): array {
		return array(
			'yoast on'                => array( array( 'disable-attachment' => true ), 'yoast', 'file' ),
			'yoast on, stored as 1'   => array( array( 'disable-attachment' => '1' ), 'yoast', 'file' ),
			'yoast off'               => array( array( 'disable-attachment' => false ), 'yoast', 'none' ),
			'yoast off, stored as 0'  => array( array( 'disable-attachment' => '0' ), 'yoast', 'none' ),
			'yoast key missing'       => array( array( 'separator' => 'sc-dash' ), 'yoast', '' ),
			'yoast no options'        => array( array(), 'yoast', '' ),
			'rank math on'            => array( array( 'attachment_redirect_urls' => 'on' ), 'rank_math', 'parent' ),
			'rank math off'           => array( array( 'attachment_redirect_urls' => 'off' ), 'rank_math', 'none' ),
			'rank math key missing'   => array( array( 'strip_category_base' => 'on' ), 'rank_math', '' ),
			'rank math unknown value' => array( array( 'attachment_redirect_urls' => '' ), 'rank_math', '' ),
			'rank math no options'    => array( array(), 'rank_math', '' ),
		);
	}

	public function test_source_keys_are_not_mixed_up(): void {
		$this->assertSame( '', SWPS_Migration::attachment_pages_value( array( 'attachment_redirect_urls' => 'on' ), 'yoast' ) );
		$this->assertSame( '', SWPS_Migration::attachment_pages_value( array( 'disable-attachment' => true ), 'rank_math' ) );
	}
}
