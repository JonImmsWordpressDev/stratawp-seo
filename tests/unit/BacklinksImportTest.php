<?php
/**
 * Tests for SWPS_Backlinks::import_csv() with storage stubbed out.
 *
 * Pure-PHP, no WordPress: a subclass skips the constructor and records the
 * rows instead of writing them to the database.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'esc_url_raw' ) ) {
	function esc_url_raw( $url, $protocols = null ) {
		return (string) $url;
	}
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $str ) {
		return trim( strip_tags( (string) $str ) );
	}
}
if ( ! function_exists( 'current_time' ) ) {
	function current_time( $type ) {
		return '2027-01-02 00:00:00';
	}
}

require_once __DIR__ . '/../../includes/class-backlinks.php';

/**
 * Backlinks with the database replaced by an array.
 */
class BacklinksImportFake extends SWPS_Backlinks {
	/** @var array<int, array<string, mixed>> */
	public array $rows = array();
	/** @var string[] */
	public array $existing = array();

	public function __construct() {}

	public function get_all_source_urls(): array {
		return $this->existing;
	}

	public function insert_row( array $data ): int {
		$this->rows[] = $data;
		return count( $this->rows );
	}

	/** @return string[] */
	public function sources(): array {
		return array_column( $this->rows, 'source_url' );
	}
}

/**
 * @covers SWPS_Backlinks::import_csv
 */
class BacklinksImportTest extends TestCase {

	public function test_headerless_domain_list_imports_every_domain(): void {
		$b = new BacklinksImportFake();
		$this->assertSame( 3, $b->import_csv( "example.com\nfoo.org\nbar.net" ) );
		$this->assertSame( array( 'https://example.com', 'https://foo.org', 'https://bar.net' ), $b->sources() );
	}

	public function test_gsc_header_row_is_skipped(): void {
		$b = new BacklinksImportFake();
		$this->assertSame( 2, $b->import_csv( "Linking site,Linking pages\nexample.com,3\nfoo.org,1" ) );
		$this->assertSame( array( 'https://example.com', 'https://foo.org' ), $b->sources() );
	}

	public function test_generic_csv_header_row_is_skipped(): void {
		$b = new BacklinksImportFake();
		$this->assertSame( 1, $b->import_csv( "source_url,target_url,anchor_text\nhttps://example.com/a,https://mysite.com/,My site" ) );
		$this->assertSame( 'https://example.com/a', $b->rows[0]['source_url'] );
		$this->assertSame( 'https://mysite.com/', $b->rows[0]['target_url'] );
		$this->assertSame( 'My site', $b->rows[0]['anchor_text'] );
	}

	public function test_leading_blank_lines_do_not_drop_a_domain(): void {
		$b = new BacklinksImportFake();
		$this->assertSame( 2, $b->import_csv( "\n\nexample.com\r\nfoo.org" ) );
	}

	public function test_already_tracked_sources_are_skipped(): void {
		$b           = new BacklinksImportFake();
		$b->existing = array( 'https://www.example.com/' );
		$this->assertSame( 1, $b->import_csv( "example.com\nfoo.org" ) );
		$this->assertSame( array( 'https://foo.org' ), $b->sources() );
	}
}
