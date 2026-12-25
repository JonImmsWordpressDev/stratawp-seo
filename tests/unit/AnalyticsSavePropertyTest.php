<?php
/**
 * Unit tests for matching the Search Console property the picker saves.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

/**
 * SWPS_Analytics_Dashboard::match_property().
 */
class AnalyticsSavePropertyTest extends TestCase {

	private const PROPERTIES = array(
		'https://example.com/',
		'sc-domain:example.com',
	);

	/**
	 * Load the class under test.
	 */
	public static function setUpBeforeClass(): void {
		require_once dirname( __DIR__, 2 ) . '/includes/class-analytics-dashboard.php';
	}

	/**
	 * A Domain property the account lists is saved unchanged.
	 */
	public function test_domain_property_in_list_is_kept(): void {
		$this->assertSame(
			'sc-domain:example.com',
			SWPS_Analytics_Dashboard::match_property( 'sc-domain:example.com', self::PROPERTIES )
		);
	}

	/**
	 * A URL-prefix property the account lists is saved unchanged.
	 */
	public function test_url_prefix_property_in_list_is_kept(): void {
		$this->assertSame(
			'https://example.com/',
			SWPS_Analytics_Dashboard::match_property( 'https://example.com/', self::PROPERTIES )
		);
	}

	/**
	 * A property the account does not list is refused.
	 */
	public function test_property_not_in_list_is_refused(): void {
		$this->assertSame( '', SWPS_Analytics_Dashboard::match_property( 'sc-domain:other.com', self::PROPERTIES ) );
		$this->assertSame( '', SWPS_Analytics_Dashboard::match_property( 'https://example.com', self::PROPERTIES ) );
		$this->assertSame( '', SWPS_Analytics_Dashboard::match_property( 'SC-DOMAIN:example.com', self::PROPERTIES ) );
	}

	/**
	 * Nothing is saved for an empty value or an empty list.
	 */
	public function test_empty_value_or_empty_list_is_refused(): void {
		$this->assertSame( '', SWPS_Analytics_Dashboard::match_property( '', self::PROPERTIES ) );
		$this->assertSame( '', SWPS_Analytics_Dashboard::match_property( 'sc-domain:example.com', array() ) );
		$this->assertSame( '', SWPS_Analytics_Dashboard::match_property( '', array( '' ) ) );
	}
}
