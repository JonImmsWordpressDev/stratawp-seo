<?php
// tests/unit/SearchAppearanceCanonicalTest.php
use PHPUnit\Framework\TestCase;

// Stubs mirroring core under a '/%postname%/' permalink structure.
if ( ! function_exists( 'trailingslashit' ) ) {
	function trailingslashit( $value ) {
		return rtrim( (string) $value, '/\\' ) . '/';
	}
}
if ( ! function_exists( 'user_trailingslashit' ) ) {
	function user_trailingslashit( $url, $type = '' ) {
		return trailingslashit( $url );
	}
}
if ( ! function_exists( 'add_query_arg' ) ) {
	function add_query_arg( $key, $value, $url ) {
		$parts = explode( '#', (string) $url, 2 );
		$base  = $parts[0];
		$query = array();
		if ( false !== strpos( $base, '?' ) ) {
			list( $base, $qs ) = explode( '?', $base, 2 );
			parse_str( $qs, $query );
		}
		$query[ $key ] = $value;
		return $base . '?' . http_build_query( $query ) . ( isset( $parts[1] ) ? '#' . $parts[1] : '' );
	}
}

require_once __DIR__ . '/../../includes/class-search-appearance.php';

/**
 * Issue #176: page 2+ canonicals under plain permalinks appended /page/N to a
 * query-string URL, giving ?cat=3/page/2 and a 404 /page/2.
 */
final class SearchAppearanceCanonicalTest extends TestCase {

	public function test_first_page_is_unchanged(): void {
		$this->assertSame( 'https://example.com/?cat=3', SWPS_Search_Appearance::paginate_url( 'https://example.com/?cat=3', 1, false ) );
		$this->assertSame( 'https://example.com/category/news/', SWPS_Search_Appearance::paginate_url( 'https://example.com/category/news/', 0, true ) );
	}

	public function test_plain_permalinks_use_paged_query_arg(): void {
		$this->assertSame( 'https://example.com/?cat=3&paged=2', SWPS_Search_Appearance::paginate_url( 'https://example.com/?cat=3', 2, false ) );
		$this->assertSame( 'https://example.com/?paged=2', SWPS_Search_Appearance::paginate_url( 'https://example.com/', 2, false ) );
	}

	public function test_pretty_permalinks_keep_page_segment(): void {
		$this->assertSame( 'https://example.com/category/news/page/2/', SWPS_Search_Appearance::paginate_url( 'https://example.com/category/news/', 2, true ) );
		$this->assertSame( 'https://example.com/blog/page/3/', SWPS_Search_Appearance::paginate_url( 'https://example.com/blog', 3, true ) );
	}

	public function test_query_string_archive_uses_paged_even_with_pretty_permalinks(): void {
		$this->assertSame( 'https://example.com/?genre=jazz&paged=2', SWPS_Search_Appearance::paginate_url( 'https://example.com/?genre=jazz', 2, true ) );
	}

	/**
	 * Issue #205: og:url and rel=canonical share archive_canonical(), so a
	 * term override and page 2+ resolve the same way for both tags.
	 */
	public function test_term_canonical_override_wins_on_every_page(): void {
		$this->assertSame( 'https://example.com/guides/news/', SWPS_Search_Appearance::archive_canonical( 'https://example.com/guides/news/', 'https://example.com/category/news/', 1, true ) );
		$this->assertSame( 'https://example.com/guides/news/', SWPS_Search_Appearance::archive_canonical( 'https://example.com/guides/news/', 'https://example.com/category/news/', 2, true ) );
	}

	public function test_archive_canonical_points_page_two_at_itself(): void {
		$this->assertSame( 'https://example.com/category/news/page/2/', SWPS_Search_Appearance::archive_canonical( '', 'https://example.com/category/news/', 2, true ) );
		$this->assertSame( 'https://example.com/?cat=3&paged=2', SWPS_Search_Appearance::archive_canonical( '', 'https://example.com/?cat=3', 2, false ) );
		$this->assertSame( 'https://example.com/category/news/', SWPS_Search_Appearance::archive_canonical( '', 'https://example.com/category/news/', 1, true ) );
	}

	public function test_archive_canonical_is_empty_without_a_context_url(): void {
		$this->assertSame( '', SWPS_Search_Appearance::archive_canonical( '', '', 2, true ) );
	}
}
