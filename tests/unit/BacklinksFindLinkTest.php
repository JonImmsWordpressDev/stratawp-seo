<?php
/**
 * Tests for SWPS_Backlinks::find_link(): which link on a fetched source page
 * counts as the backlink, and what href is stored for it.
 *
 * Pure-PHP, no WordPress. The constructor is skipped and the private method
 * is called through reflection.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'home_url' ) ) {
	function home_url( $path = '' ) {
		return 'https://example.com' . $path;
	}
}
if ( ! function_exists( 'esc_url_raw' ) ) {
	function esc_url_raw( $url, $protocols = null ) {
		return (string) $url;
	}
}

require_once __DIR__ . '/../../includes/class-backlinks.php';

/**
 * @covers SWPS_Backlinks
 */
class BacklinksFindLinkTest extends TestCase {

	/**
	 * The site's host. "mysite.com" in the fixtures stands for it, since
	 * another test file may have defined home_url() first.
	 */
	private function host(): string {
		return (string) parse_url( home_url(), PHP_URL_HOST );
	}

	/**
	 * @return array{href:string, anchor:string}|null
	 */
	private function find( string $html ): ?array {
		$html      = str_replace( 'mysite.com', $this->host(), $html );
		$backlinks = ( new ReflectionClass( 'SWPS_Backlinks' ) )->newInstanceWithoutConstructor();
		$method    = new ReflectionMethod( 'SWPS_Backlinks', 'find_link' );
		$method->setAccessible( true );
		return $method->invoke( $backlinks, $html );
	}

	public function test_finds_a_link_to_the_site(): void {
		$found = $this->find( '<p>See <a href="https://www.mysite.com/post/">this post</a></p>' );
		$this->assertSame( 'https://www.' . $this->host() . '/post/', $found['href'] );
		$this->assertSame( 'this post', $found['anchor'] );
	}

	public function test_javascript_href_with_the_site_host_is_ignored(): void {
		$this->assertNull( $this->find( '<a href="javascript://mysite.com/%0Aalert(document.domain)">mysite</a>' ) );
	}

	public function test_other_schemes_are_ignored(): void {
		$this->assertNull( $this->find( '<a href="data://mysite.com/x">a</a> <a href="ftp://mysite.com/x">b</a>' ) );
	}

	public function test_a_real_link_after_a_javascript_one_is_found(): void {
		$found = $this->find(
			'<a href="javascript://mysite.com/%0Aalert(1)">bad</a> <a href="https://mysite.com/good">good</a>'
		);
		$this->assertSame( 'https://' . $this->host() . '/good', $found['href'] );
	}

	public function test_html_entities_in_the_href_are_decoded(): void {
		$found = $this->find( '<a href="https://mysite.com/?a=1&amp;b=2">x</a>' );
		$this->assertSame( 'https://' . $this->host() . '/?a=1&b=2', $found['href'] );
	}

	public function test_protocol_relative_link_is_stored_as_https(): void {
		$found = $this->find( '<a href="//mysite.com/page">x</a>' );
		$this->assertSame( 'https://' . $this->host() . '/page', $found['href'] );
	}

	public function test_links_to_other_sites_are_ignored(): void {
		$this->assertNull( $this->find( '<a href="https://other.com/?u=mysite.com">x</a>' ) );
	}
}
