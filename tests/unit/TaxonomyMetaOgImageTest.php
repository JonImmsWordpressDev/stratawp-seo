<?php
// tests/unit/TaxonomyMetaOgImageTest.php
use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'esc_url_raw' ) ) {
	function esc_url_raw( $url, $protocols = null ) {
		return trim( (string) $url );
	}
}

require_once __DIR__ . '/../../includes/class-taxonomy-meta.php';

/**
 * The term edit screen's OG Image field keeps only absolute http(s) URLs, so a
 * pasted javascript: or data: value can never reach og:image.
 */
final class TaxonomyMetaOgImageTest extends TestCase {

	public function test_https_url_is_kept(): void {
		$this->assertSame(
			'https://example.com/og-category.png',
			SWPS_Taxonomy_Meta::sanitize_og_image( 'https://example.com/og-category.png' )
		);
	}

	public function test_http_url_is_kept_and_trimmed(): void {
		$this->assertSame(
			'http://example.com/og.png',
			SWPS_Taxonomy_Meta::sanitize_og_image( "  http://example.com/og.png \n" )
		);
	}

	public function test_empty_value_yields_empty(): void {
		$this->assertSame( '', SWPS_Taxonomy_Meta::sanitize_og_image( '' ) );
		$this->assertSame( '', SWPS_Taxonomy_Meta::sanitize_og_image( "  \t " ) );
		$this->assertSame( '', SWPS_Taxonomy_Meta::sanitize_og_image( null ) );
	}

	public function test_javascript_url_is_rejected(): void {
		$this->assertSame( '', SWPS_Taxonomy_Meta::sanitize_og_image( 'javascript:alert(1)' ) );
		$this->assertSame( '', SWPS_Taxonomy_Meta::sanitize_og_image( 'JavaScript://example.com/%0Aalert(1)' ) );
	}

	public function test_data_and_relative_urls_are_rejected(): void {
		$this->assertSame( '', SWPS_Taxonomy_Meta::sanitize_og_image( 'data:image/png;base64,AAAA' ) );
		$this->assertSame( '', SWPS_Taxonomy_Meta::sanitize_og_image( '/wp-content/uploads/og.png' ) );
		$this->assertSame( '', SWPS_Taxonomy_Meta::sanitize_og_image( '//example.com/og.png' ) );
	}
}
