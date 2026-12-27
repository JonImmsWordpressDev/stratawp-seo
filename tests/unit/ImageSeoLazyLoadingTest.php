<?php
/**
 * Tests for SWPS_Image_SEO::enforce_lazy_loading().
 *
 * Pure string transformation, no WordPress.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-image-seo.php';

/**
 * @covers SWPS_Image_SEO::enforce_lazy_loading
 */
class ImageSeoLazyLoadingTest extends TestCase {

	private function subject(): SWPS_Image_SEO {
		$ref = new ReflectionClass( SWPS_Image_SEO::class );
		return $ref->newInstanceWithoutConstructor();
	}

	// -------------------------------------------------------------------------
	// The regression: core omits loading on the LCP candidate on purpose
	// -------------------------------------------------------------------------

	public function test_leaves_the_lcp_candidate_alone(): void {
		$html = '<img fetchpriority="high" decoding="async" src="hero.png" width="1456" height="837">';
		$this->assertSame( $html, $this->subject()->enforce_lazy_loading( $html ) );
	}

	public function test_leaves_the_lcp_candidate_alone_with_unquoted_attribute(): void {
		$html = '<img fetchpriority=high src="hero.png">';
		$this->assertSame( $html, $this->subject()->enforce_lazy_loading( $html ) );
	}

	public function test_leaves_the_lcp_candidate_alone_with_single_quotes(): void {
		$html = "<img fetchpriority='high' src='hero.png'>";
		$this->assertSame( $html, $this->subject()->enforce_lazy_loading( $html ) );
	}

	public function test_still_lazies_a_low_priority_image(): void {
		$html = '<img fetchpriority="low" src="footer.png">';
		$this->assertStringContainsString( 'loading="lazy"', $this->subject()->enforce_lazy_loading( $html ) );
	}

	// -------------------------------------------------------------------------
	// Core decides for images with dimensions (#342)
	// -------------------------------------------------------------------------

	/**
	 * Core keeps the first content images eager by leaving loading off; this pass must not undo that.
	 */
	public function test_leaves_an_image_core_kept_eager_alone(): void {
		$html = '<img src="a.jpg" width="1200" height="800" fetchpriority="high" decoding="async"><img src="b.jpg" width="1200" height="800" decoding="async">';
		$this->assertSame( $html, $this->subject()->enforce_lazy_loading( $html ) );
	}

	/**
	 * Unquoted and upper-case width and height count as dimensions.
	 */
	public function test_leaves_an_image_with_unquoted_dimensions_alone(): void {
		$html = '<img src=b.jpg WIDTH=300 height=200 />';
		$this->assertSame( $html, $this->subject()->enforce_lazy_loading( $html ) );
	}

	/**
	 * Core skips an image with only one dimension, so this pass still lazy-loads it.
	 */
	public function test_still_lazies_an_image_with_only_one_dimension(): void {
		$out = $this->subject()->enforce_lazy_loading( '<img src="b.jpg" width="300">' );
		$this->assertSame( '<img src="b.jpg" width="300" loading="lazy" decoding="async">', $out );
	}

	/**
	 * Data attributes named like width and height are not dimensions.
	 */
	public function test_data_dimensions_are_not_dimensions(): void {
		$out = $this->subject()->enforce_lazy_loading( '<img data-width="300" data-height="200" src="b.jpg">' );
		$this->assertSame( '<img data-width="300" data-height="200" src="b.jpg" loading="lazy" decoding="async">', $out );
	}

	// -------------------------------------------------------------------------
	// Existing behaviour must survive
	// -------------------------------------------------------------------------

	public function test_adds_lazy_to_an_image_with_no_hints(): void {
		$out = $this->subject()->enforce_lazy_loading( '<img src="body.png" alt="x">' );
		$this->assertStringContainsString( 'loading="lazy"', $out );
		$this->assertStringContainsString( 'decoding="async"', $out );
	}

	public function test_respects_an_explicit_loading_attribute(): void {
		$html = '<img src="a.png" loading="eager">';
		$this->assertSame( $html, $this->subject()->enforce_lazy_loading( $html ) );
	}

	public function test_only_the_lcp_image_is_skipped_in_a_mixed_run(): void {
		$html = '<img fetchpriority="high" src="hero.png"><p>x</p><img src="second.png">';
		$out  = $this->subject()->enforce_lazy_loading( $html );
		$this->assertStringContainsString( '<img fetchpriority="high" src="hero.png">', $out );
		$this->assertStringContainsString( '<img src="second.png" loading="lazy"', $out );
		$this->assertSame( 1, substr_count( $out, 'loading="lazy"' ) );
	}

	// -------------------------------------------------------------------------
	// Valid markup: one decoding attribute, self-closing slash at the end
	// -------------------------------------------------------------------------

	public function test_does_not_add_a_second_decoding_attribute(): void {
		$out = $this->subject()->enforce_lazy_loading( '<img decoding="async" src="b.jpg">' );
		$this->assertSame( '<img decoding="async" src="b.jpg" loading="lazy">', $out );
	}

	public function test_keeps_an_existing_decoding_value(): void {
		$out = $this->subject()->enforce_lazy_loading( '<img src="b.jpg" decoding="sync">' );
		$this->assertSame( '<img src="b.jpg" decoding="sync" loading="lazy">', $out );
	}

	public function test_keeps_the_self_closing_slash_at_the_end(): void {
		$out = $this->subject()->enforce_lazy_loading( '<p><img decoding="async" src="b.jpg" /></p>' );
		$this->assertSame( '<p><img decoding="async" src="b.jpg" loading="lazy" /></p>', $out );
	}

	public function test_self_closing_tag_without_space_or_decoding(): void {
		$out = $this->subject()->enforce_lazy_loading( '<img src="b.jpg"/>' );
		$this->assertSame( '<img src="b.jpg" loading="lazy" decoding="async" />', $out );
	}

	public function test_a_data_decoding_attribute_is_not_decoding(): void {
		$out = $this->subject()->enforce_lazy_loading( '<img data-decoding="x" src="b.jpg">' );
		$this->assertSame( '<img data-decoding="x" src="b.jpg" loading="lazy" decoding="async">', $out );
	}

	public function test_passes_through_content_with_no_images(): void {
		$this->assertSame( '<p>none</p>', $this->subject()->enforce_lazy_loading( '<p>none</p>' ) );
	}

	public function test_passes_through_empty_content(): void {
		$this->assertSame( '', $this->subject()->enforce_lazy_loading( '' ) );
	}
}
