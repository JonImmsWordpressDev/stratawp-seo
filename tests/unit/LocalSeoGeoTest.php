<?php
/**
 * Tests for SWPS_Local_SEO::sanitize_geo(): the latitude / longitude fields.
 *
 * No WordPress dependency: runs in the stub bootstrap environment.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-local-seo.php';

final class LocalSeoGeoTest extends TestCase {

	public function test_plain_numbers_are_kept(): void {
		$this->assertSame(
			array( 'latitude' => '41.2565', 'longitude' => '-95.9345', 'rejected' => array() ),
			SWPS_Local_SEO::sanitize_geo( ' 41.25650 ', '-95.93450' )
		);
	}

	public function test_empty_fields_stay_empty_without_a_notice(): void {
		$this->assertSame(
			array( 'latitude' => '', 'longitude' => '', 'rejected' => array() ),
			SWPS_Local_SEO::sanitize_geo( '', '' )
		);
		$this->assertSame(
			array( 'latitude' => '', 'longitude' => '', 'rejected' => array() ),
			SWPS_Local_SEO::sanitize_geo( null, array() )
		);
	}

	public function test_google_maps_pair_in_latitude_fills_both(): void {
		$this->assertSame(
			array( 'latitude' => '41.2565', 'longitude' => '-95.9345', 'rejected' => array() ),
			SWPS_Local_SEO::sanitize_geo( '41.25650, -95.93450', '' )
		);
	}

	public function test_google_maps_pair_in_longitude_fills_both_in_order(): void {
		$this->assertSame(
			array( 'latitude' => '-37.8136', 'longitude' => '144.9631', 'rejected' => array() ),
			SWPS_Local_SEO::sanitize_geo( '', '-37.8136,144.9631' )
		);
	}

	public function test_pair_separated_by_a_space_fills_both(): void {
		$this->assertSame(
			array( 'latitude' => '41.2565', 'longitude' => '-95.9345', 'rejected' => array() ),
			SWPS_Local_SEO::sanitize_geo( '41.2565 -95.9345', '' )
		);
	}

	public function test_pair_is_not_split_when_the_other_field_is_set(): void {
		$this->assertSame(
			array( 'latitude' => '', 'longitude' => '-95.9345', 'rejected' => array( 'latitude' ) ),
			SWPS_Local_SEO::sanitize_geo( '41.2565, -95.9345', '-95.9345' )
		);
	}

	public function test_out_of_range_values_are_rejected(): void {
		$this->assertSame(
			array( 'latitude' => '', 'longitude' => '', 'rejected' => array( 'latitude', 'longitude' ) ),
			SWPS_Local_SEO::sanitize_geo( '141.2565', '-295.9345' )
		);
		$this->assertSame(
			array( 'latitude' => '41.2565', 'longitude' => '', 'rejected' => array( 'longitude' ) ),
			SWPS_Local_SEO::sanitize_geo( '41.25650, -195.93450', '' )
		);
	}

	public function test_range_limits_are_allowed(): void {
		$this->assertSame(
			array( 'latitude' => '-90', 'longitude' => '180', 'rejected' => array() ),
			SWPS_Local_SEO::sanitize_geo( '-90', '180' )
		);
	}

	public function test_text_is_rejected(): void {
		$this->assertSame(
			array( 'latitude' => '', 'longitude' => '144.9631', 'rejected' => array( 'latitude' ) ),
			SWPS_Local_SEO::sanitize_geo( '41°15\'23"N', '144.9631' )
		);
	}
}
