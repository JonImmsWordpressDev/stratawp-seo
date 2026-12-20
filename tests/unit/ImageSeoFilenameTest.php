<?php
/**
 * Tests for SWPS_Image_SEO::filter_filename().
 *
 * Pure string transformation, no WordPress. remove_accents() is core's; the
 * stub below maps only the letters these tests use.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-image-seo.php';

if ( ! function_exists( 'remove_accents' ) ) {
	function remove_accents( $text, $locale = '' ) {
		return strtr(
			(string) $text,
			array(
				'é' => 'e',
				'É' => 'E',
				'ü' => 'u',
				'Ü' => 'U',
				'ñ' => 'n',
				'Ñ' => 'N',
			)
		);
	}
}

/**
 * @covers SWPS_Image_SEO::filter_filename
 */
class ImageSeoFilenameTest extends TestCase {

	private function subject(): SWPS_Image_SEO {
		$ref = new ReflectionClass( SWPS_Image_SEO::class );
		return $ref->newInstanceWithoutConstructor();
	}

	/**
	 * @dataProvider accented_names
	 */
	public function test_transliterates_accented_latin_letters( string $in, string $expected ): void {
		$this->assertSame( $expected, $this->subject()->filter_filename( $in ) );
	}

	public function accented_names(): array {
		return array(
			'cafe menu'   => array( 'Café-Menü.jpg', 'cafe-menu.jpg' ),
			'uber uns'    => array( 'Über-uns-team.png', 'uber-uns-team.png' ),
			'senorita'    => array( 'señorita-ñ.webp', 'senorita-n.webp' ),
			'mixed words' => array( 'IMG_Café-2024.JPG', 'cafe-2024.jpg' ),
		);
	}

	/**
	 * @dataProvider non_latin_names
	 */
	public function test_keeps_the_wordpress_name_when_no_ascii_is_left( string $in ): void {
		$this->assertSame( $in, $this->subject()->filter_filename( $in ) );
	}

	public function non_latin_names(): array {
		return array(
			'japanese' => array( '写真.jpg' ),
			'cyrillic' => array( 'Фото-москва.jpg' ),
			'greek'    => array( 'φωτογραφία.png' ),
		);
	}

	// -------------------------------------------------------------------------
	// Existing behaviour must survive
	// -------------------------------------------------------------------------

	public function test_lowercases_and_dashes_plain_names(): void {
		$this->assertSame( 'my-great-photo.jpg', $this->subject()->filter_filename( 'My Great_Photo.JPG' ) );
	}

	public function test_strips_camera_prefixes(): void {
		$this->assertSame( '1234.jpg', $this->subject()->filter_filename( 'IMG_1234.JPG' ) );
		$this->assertSame( 'beach.jpg', $this->subject()->filter_filename( 'DSC_beach.jpg' ) );
	}

	public function test_ascii_name_with_nothing_left_still_becomes_image(): void {
		$this->assertSame( 'image.png', $this->subject()->filter_filename( '---.png' ) );
	}
}
