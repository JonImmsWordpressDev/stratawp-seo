<?php
/**
 * Custom robots.txt and llms.txt are capped at 64 KB on a character
 * boundary, so a multibyte character at the cap is never split (#309).
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'wp_check_invalid_utf8' ) ) {
	function wp_check_invalid_utf8( $text, $strip = false ) {
		return mb_check_encoding( (string) $text, 'UTF-8' ) ? (string) $text : '';
	}
}

require_once __DIR__ . '/../../includes/class-crawl-files.php';

class CrawlFilesSanitizeTextfileTest extends TestCase {

	private function sanitizer(): SWPS_Crawl_Files {
		return ( new ReflectionClass( SWPS_Crawl_Files::class ) )->newInstanceWithoutConstructor();
	}

	public function test_multibyte_character_at_the_cap_is_not_split(): void {
		$in  = str_repeat( 'a', 65535 ) . "\u{00E9}";
		$out = $this->sanitizer()->sanitize_textfile( $in );

		$this->assertTrue( mb_check_encoding( $out, 'UTF-8' ) );
		$this->assertLessThanOrEqual( 65536, strlen( $out ) );
		$this->assertSame( str_repeat( 'a', 65535 ), $out );
	}

	public function test_four_byte_characters_stay_whole(): void {
		$in  = 'a' . str_repeat( "\u{1F600}", 16384 );
		$out = $this->sanitizer()->sanitize_textfile( $in );

		$this->assertTrue( mb_check_encoding( $out, 'UTF-8' ) );
		$this->assertSame( 'a' . str_repeat( "\u{1F600}", 16383 ), $out );
	}

	public function test_ascii_over_the_cap_is_cut_to_exactly_64_kb(): void {
		$out = $this->sanitizer()->sanitize_textfile( str_repeat( 'a', 70000 ) );

		$this->assertSame( 65536, strlen( $out ) );
	}

	public function test_control_characters_are_stripped_and_line_endings_normalized(): void {
		$in = "User-agent: *\x00\x01\r\nDisallow: /a\x7F\rAllow: /b\t# x\n";

		$this->assertSame( "User-agent: *\nDisallow: /a\nAllow: /b\t# x\n", $this->sanitizer()->sanitize_textfile( $in ) );
	}

	public function test_text_under_the_cap_is_unchanged(): void {
		$in = "User-agent: *\nDisallow: /wp-admin/\n# Café\n";

		$this->assertSame( $in, $this->sanitizer()->sanitize_textfile( $in ) );
	}
}
