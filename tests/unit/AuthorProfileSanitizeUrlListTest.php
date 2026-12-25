<?php
/**
 * SameAs URL lists keep percent-encoded letters (#318).
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'esc_url_raw' ) ) {
	/**
	 * Stand-in for WordPress' esc_url_raw(): empty string when a protocol list
	 * is given and the URL's scheme is not on it, otherwise the URL trimmed.
	 * Other tests share this global, so it stays a pass-through for them.
	 */
	function esc_url_raw( $url, $protocols = null ) {
		$url    = trim( (string) $url );
		$scheme = strtolower( (string) parse_url( $url, PHP_URL_SCHEME ) );
		if ( is_array( $protocols ) && '' !== $scheme && ! in_array( $scheme, $protocols, true ) ) {
			return '';
		}
		return $url;
	}
}

require_once __DIR__ . '/../../includes/class-author-profile.php';

class AuthorProfileSanitizeUrlListTest extends TestCase {

	public function test_percent_encoded_letters_are_kept(): void {
		$in = "https://de.wikipedia.org/wiki/J%C3%BCrgen_M%C3%BCller\nhttps://www.linkedin.com/in/jos%C3%A9-garc%C3%ADa";

		$this->assertSame( $in, SWPS_Author_Profile::sanitize_url_list( $in ) );
	}

	public function test_plain_urls_are_unchanged(): void {
		$this->assertSame( 'https://twitter.com/example', SWPS_Author_Profile::sanitize_url_list( 'https://twitter.com/example' ) );
	}

	public function test_blank_and_non_http_lines_are_dropped(): void {
		$in = "  https://example.com/a  \r\n\r\njavascript:alert(1)\nmailto:me@example.com\nhttp://example.com/b";

		$this->assertSame( "https://example.com/a\nhttp://example.com/b", SWPS_Author_Profile::sanitize_url_list( $in ) );
	}

	public function test_non_string_and_empty_input_give_empty_string(): void {
		$this->assertSame( '', SWPS_Author_Profile::sanitize_url_list( '' ) );
		$this->assertSame( '', SWPS_Author_Profile::sanitize_url_list( null ) );
		$this->assertSame( '', SWPS_Author_Profile::sanitize_url_list( array( 'https://example.com' ) ) );
	}
}
