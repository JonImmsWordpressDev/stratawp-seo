<?php
/**
 * A category's Canonical URL keeps its percent-encoded (non-Latin) letters when saved,
 * and the term stays in the sitemap (issue #423).
 *
 * @package StrataWP_SEO
 */

class TermCanonicalUrlTest extends WP_UnitTestCase {

	private int $term;

	public function set_up(): void {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );
		create_initial_taxonomies();
		$this->term = self::factory()->category->create(
			array(
				'slug' => 'меню',
				'name' => 'Меню',
			)
		);
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	public function tear_down(): void {
		$_POST = array();
		parent::tear_down();
	}

	private function save( string $canonical ): void {
		$_POST = array(
			'swps_taxonomy_meta_nonce' => wp_create_nonce( 'swps_taxonomy_meta' ),
			'_swps_canonical_url'      => wp_slash( $canonical ),
		);
		( new SWPS_Taxonomy_Meta() )->save_fields( $this->term );
	}

	public function test_percent_encoded_canonical_is_saved_unchanged(): void {
		$link = get_term_link( $this->term, 'category' );
		$this->assertStringContainsString( '/category/%d0%bc%d0%b5%d0%bd%d1%8e/', strtolower( $link ) );

		$this->save( $link );

		$this->assertSame( $link, get_term_meta( $this->term, '_swps_canonical_url', true ) );
		$this->assertTrue( SWPS_Sitemap_Manager::is_term_indexable( $this->term, 'category' ) );
	}

	public function test_javascript_canonical_is_dropped(): void {
		update_term_meta( $this->term, '_swps_canonical_url', 'https://example.com/old/' );

		$this->save( 'javascript:alert(1)' );

		$this->assertSame( '', get_term_meta( $this->term, '_swps_canonical_url', true ) );
	}

	public function test_empty_canonical_deletes_the_meta(): void {
		update_term_meta( $this->term, '_swps_canonical_url', 'https://example.com/old/' );

		$this->save( '' );

		$this->assertSame( '', get_term_meta( $this->term, '_swps_canonical_url', true ) );
	}
}
