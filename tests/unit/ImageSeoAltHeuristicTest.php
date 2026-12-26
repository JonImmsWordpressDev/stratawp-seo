<?php
/**
 * Tests for SWPS_Image_SEO::generate_alt_heuristic() (issue #341).
 *
 * Pure string logic, no WordPress.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-image-seo.php';
require_once __DIR__ . '/../../includes/crawl-checks/class-checks-image-alt.php';

/**
 * Covers the heuristic alt text strategy.
 *
 * @covers SWPS_Image_SEO::generate_alt_heuristic
 */
class ImageSeoAltHeuristicTest extends TestCase {

	/**
	 * Run the private heuristic on one attachment's context.
	 *
	 * @param string $title        Attachment title.
	 * @param string $slug         File name without extension.
	 * @param string $parent_title Parent post title.
	 */
	private function alt( string $title, string $slug, string $parent_title = 'Our Kitchen Remodel in Omaha' ): string {
		$ref     = new ReflectionClass( SWPS_Image_SEO::class );
		$subject = $ref->newInstanceWithoutConstructor();
		$method  = $ref->getMethod( 'generate_alt_heuristic' );
		$method->setAccessible( true );
		return $method->invoke(
			$subject,
			array(
				'filename'     => $slug . '.jpg',
				'slug_words'   => trim( (string) preg_replace( '/[^a-z0-9]+/i', ' ', $slug ) ),
				'parent_title' => $parent_title,
				'post_title'   => $title,
			)
		);
	}

	/**
	 * The reproduction from the issue: three files in one post.
	 */
	public function test_images_in_one_post_get_different_alts(): void {
		$alts = array(
			$this->alt( 'kitchen-before', 'kitchen-before' ),
			$this->alt( 'kitchen-after', 'kitchen-after' ),
			$this->alt( 'tile-detail', 'tile-detail' ),
		);
		$this->assertSame( array( 'Kitchen before', 'Kitchen after', 'Tile detail' ), $alts );
	}

	/**
	 * A title someone typed in the media library wins over the file name.
	 */
	public function test_prefers_the_attachment_title(): void {
		$this->assertSame( 'Walnut island with brass pendant lights', $this->alt( 'Walnut island with brass pendant lights', 'img-0042' ) );
	}

	/**
	 * A title with several hyphens or underscores is read as words.
	 */
	public function test_turns_a_slug_like_title_into_words(): void {
		$this->assertSame( 'Kitchen remodel after', $this->alt( 'kitchen-remodel-after', 'kitchen-remodel-after' ) );
		$this->assertSame( 'Hero image', $this->alt( 'hero_image', 'hero_image' ) );
	}

	/**
	 * Camera, phone and OS default names fall back to the parent title.
	 */
	public function test_camera_names_fall_back_to_the_parent_title(): void {
		$this->assertSame( 'Our Kitchen Remodel in Omaha', $this->alt( 'IMG_1234', 'IMG_1234' ) );
		$this->assertSame( 'Our Kitchen Remodel in Omaha', $this->alt( 'image-2', 'image-2' ) );
		$this->assertSame( 'Our Kitchen Remodel in Omaha', $this->alt( 'PXL_20260101_123456', 'PXL_20260101_123456' ) );
		$this->assertSame( 'Our Kitchen Remodel in Omaha', $this->alt( '20260101_123456', '20260101_123456' ) );
	}

	/**
	 * With no parent, a camera name gets no alt rather than one the alt check flags.
	 */
	public function test_camera_name_without_a_parent_gets_no_alt(): void {
		$this->assertSame( '', $this->alt( 'DSC_0042', 'DSC_0042', '' ) );
	}

	/**
	 * A camera-named title still lets descriptive file words through.
	 */
	public function test_falls_back_to_file_words_when_the_title_is_a_camera_name(): void {
		$this->assertSame( 'Blue tile backsplash', $this->alt( 'IMG_5678', 'blue-tile-backsplash' ) );
	}

	/**
	 * Long titles are still cut at a word boundary near 120 characters.
	 */
	public function test_truncates_long_text(): void {
		$alt = $this->alt( str_repeat( 'kitchen remodel ', 12 ), 'x' );
		$this->assertLessThanOrEqual( 120, mb_strlen( $alt ) );
		$this->assertMatchesRegularExpression( '/ (kitchen|remodel)$/', $alt );
	}
}
