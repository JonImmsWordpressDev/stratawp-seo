<?php
/**
 * Date archives get rel=canonical and og:url like every other archive.
 *
 * @package StrataWP_SEO
 */

class DateArchiveCanonicalTest extends WP_UnitTestCase {

	public function set_up(): void {
		parent::set_up();
		$this->set_permalink_structure( '/%year%/%monthnum%/%postname%/' );
		self::factory()->post->create_many(
			3,
			array(
				'post_date' => '2026-11-05 10:00:00',
			)
		);
		update_option( 'posts_per_page', 1 );
	}

	private function head(): string {
		return get_echo( 'wp_head' );
	}

	private function assert_canonical( string $url, string $head ): void {
		$this->assertStringContainsString( '<link rel="canonical" href="' . $url . '" />', $head );
		$this->assertStringContainsString( '<meta property="og:url" content="' . $url . '" />', $head );
	}

	public function test_year_archive(): void {
		$this->go_to( home_url( '/2026/' ) );
		$this->assertTrue( is_year() );
		$this->assert_canonical( home_url( '/2026/' ), $this->head() );
	}

	public function test_month_archive(): void {
		$this->go_to( home_url( '/2026/11/' ) );
		$this->assertTrue( is_month() );
		$this->assert_canonical( home_url( '/2026/11/' ), $this->head() );
	}

	public function test_day_archive(): void {
		$this->go_to( home_url( '/2026/11/05/' ) );
		$this->assertTrue( is_day() );
		$this->assert_canonical( home_url( '/2026/11/05/' ), $this->head() );
	}

	public function test_paged_month_archive_points_at_itself(): void {
		$this->go_to( home_url( '/2026/11/page/2/' ) );
		$this->assertTrue( is_month() );
		$this->assert_canonical( home_url( '/2026/11/page/2/' ), $this->head() );
	}

	public function test_m_query_var_canonicalizes_to_the_month_link(): void {
		$this->go_to( home_url( '/?m=202611' ) );
		$this->assertTrue( is_month() );
		$this->assert_canonical( home_url( '/2026/11/' ), $this->head() );
	}

	public function test_plain_permalinks(): void {
		$this->set_permalink_structure( '' );
		$this->go_to( home_url( '/?m=202611&paged=2' ) );
		$this->assertTrue( is_month() );
		$head = $this->head();
		$this->assertStringContainsString( '<link rel="canonical" href="' . esc_url( home_url( '/?m=202611&paged=2' ) ) . '" />', $head );
	}

	public function test_time_archive_gets_no_canonical(): void {
		$this->go_to( home_url( '/?m=2026110510' ) );
		$this->assertTrue( is_time() );
		$this->assertStringNotContainsString( 'rel="canonical"', $this->head() );
	}
}
