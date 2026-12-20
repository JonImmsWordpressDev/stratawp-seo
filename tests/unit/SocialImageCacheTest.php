<?php
/**
 * Converted social JPEGs follow the attachment's current file and are
 * removed with the attachment (#246).
 *
 * Each test runs in a separate process because the stubs replace WordPress
 * functions that other suite files stub differently.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class SocialImageCacheTest extends TestCase {

	private string $dir;

	protected function setUp(): void {
		require_once __DIR__ . '/../fixtures/social-image/stubs.php';
		require_once __DIR__ . '/../../includes/class-social-image.php';

		$this->dir = sys_get_temp_dir() . '/swps-social-' . bin2hex( random_bytes( 4 ) );
		mkdir( $this->dir . '/2026/12', 0777, true );
		file_put_contents( $this->dir . '/2026/12/photo.webp', 'original' );

		$GLOBALS['swps_si_basedir']     = $this->dir;
		$GLOBALS['swps_si_meta']        = array();
		$GLOBALS['swps_si_conversions'] = array();
		$GLOBALS['swps_si_sizes']       = array(
			'photo.webp'             => array( 1200, 800 ),
			'photo-e1766200000.webp' => array( 1200, 600 ),
		);
		$this->set_attachment_file( 'photo.webp', 1200, 800 );
	}

	protected function tearDown(): void {
		foreach ( glob( $this->dir . '/2026/12/*' ) as $file ) {
			unlink( $file );
		}
		rmdir( $this->dir . '/2026/12' );
		rmdir( $this->dir . '/2026' );
		rmdir( $this->dir );
	}

	private function set_attachment_file( string $name, int $width, int $height ): void {
		$GLOBALS['swps_si_attachments'][7] = array(
			'url'  => 'https://ex.test/wp-content/uploads/2026/12/' . $name,
			'meta' => array(
				'file'   => '2026/12/' . $name,
				'width'  => $width,
				'height' => $height,
				'sizes'  => array(),
			),
		);
	}

	public function test_converts_once_while_the_source_is_unchanged(): void {
		$first  = SWPS_Social_Image::get( 7 );
		$second = SWPS_Social_Image::get( 7 );

		$this->assertSame( 'https://ex.test/wp-content/uploads/2026/12/photo-social.jpg', $first['url'] );
		$this->assertSame( $first, $second );
		$this->assertCount( 1, $GLOBALS['swps_si_conversions'] );
	}

	public function test_rebuilds_from_the_edited_file_and_removes_the_old_copy(): void {
		SWPS_Social_Image::get( 7 );

		// Media > Edit Image > Crop > Save: the attachment now points at a new file.
		file_put_contents( $this->dir . '/2026/12/photo-e1766200000.webp', 'cropped' );
		$this->set_attachment_file( 'photo-e1766200000.webp', 1200, 600 );

		$image = SWPS_Social_Image::get( 7 );

		$this->assertSame( 'https://ex.test/wp-content/uploads/2026/12/photo-e1766200000-social.jpg', $image['url'] );
		$this->assertSame( 600, $image['height'] );
		$this->assertSame( 'cropped', file_get_contents( $this->dir . '/2026/12/photo-e1766200000-social.jpg' ) );
		$this->assertFileDoesNotExist( $this->dir . '/2026/12/photo-social.jpg' );
	}

	public function test_rebuilds_when_the_file_is_replaced_in_place(): void {
		SWPS_Social_Image::get( 7 );

		file_put_contents( $this->dir . '/2026/12/photo.webp', 'replaced' );
		touch( $this->dir . '/2026/12/photo.webp', time() + 60 );
		clearstatcache();

		SWPS_Social_Image::get( 7 );

		$this->assertCount( 2, $GLOBALS['swps_si_conversions'] );
		$this->assertSame( 'replaced', file_get_contents( $this->dir . '/2026/12/photo-social.jpg' ) );
	}

	public function test_rebuilds_a_cache_written_before_the_source_was_recorded(): void {
		file_put_contents( $this->dir . '/2026/12/photo-social.jpg', 'pre-crop' );
		$GLOBALS['swps_si_meta'][7]['_swps_social_jpeg'] = array(
			'file'   => '2026/12/photo-social.jpg',
			'width'  => 1200,
			'height' => 800,
		);

		SWPS_Social_Image::get( 7 );

		$this->assertCount( 1, $GLOBALS['swps_si_conversions'] );
		$this->assertSame( 'original', file_get_contents( $this->dir . '/2026/12/photo-social.jpg' ) );
		$this->assertSame( '2026/12/photo.webp', $GLOBALS['swps_si_meta'][7]['_swps_social_jpeg']['source'] );
	}

	public function test_keeps_the_cache_when_the_source_is_not_a_local_file(): void {
		file_put_contents( $this->dir . '/2026/12/photo-social.jpg', 'cached' );
		$GLOBALS['swps_si_meta'][7]['_swps_social_jpeg'] = array(
			'file'   => '2026/12/photo-social.jpg',
			'width'  => 1200,
			'height' => 800,
		);
		// An offload or CDN plugin rewrote the attachment URL.
		$GLOBALS['swps_si_attachments'][7]['url'] = 'https://cdn.example/2026/12/photo.webp';

		$image = SWPS_Social_Image::get( 7 );

		$this->assertSame( 'https://ex.test/wp-content/uploads/2026/12/photo-social.jpg', $image['url'] );
		$this->assertFileExists( $this->dir . '/2026/12/photo-social.jpg' );
	}

	public function test_deleting_the_attachment_removes_the_copy_and_meta(): void {
		SWPS_Social_Image::register_hooks();
		SWPS_Social_Image::get( 7 );
		$this->assertFileExists( $this->dir . '/2026/12/photo-social.jpg' );

		foreach ( $GLOBALS['swps_si_actions']['delete_attachment'] as $callback ) {
			call_user_func( $callback, 7 );
		}

		$this->assertFileDoesNotExist( $this->dir . '/2026/12/photo-social.jpg' );
		$this->assertFileExists( $this->dir . '/2026/12/photo.webp' );
		$this->assertArrayNotHasKey( '_swps_social_jpeg', $GLOBALS['swps_si_meta'][7] );
	}

	public function test_delete_never_removes_a_file_outside_uploads_or_not_a_social_copy(): void {
		$outside = $this->dir . '-outside-social.jpg';
		file_put_contents( $outside, 'keep' );
		$GLOBALS['swps_si_meta'][7]['_swps_social_jpeg'] = array( 'file' => '../' . basename( $outside ) );
		SWPS_Social_Image::delete_converted( 7 );

		$GLOBALS['swps_si_meta'][8]['_swps_social_jpeg'] = array( 'file' => '2026/12/photo.webp' );
		SWPS_Social_Image::delete_converted( 8 );

		$this->assertFileExists( $outside );
		$this->assertFileExists( $this->dir . '/2026/12/photo.webp' );
		unlink( $outside );
	}
}
