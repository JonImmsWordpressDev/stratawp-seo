<?php
/**
 * Issue #331: twitter:site and twitter:creator from the X profiles the
 * site and its authors already list.
 *
 * @package StrataWP_SEO
 */

class TwitterAttributionTest extends WP_UnitTestCase {

	private int $author_id;
	private int $post_id;

	public function set_up(): void {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );

		update_option( 'swps_schema_social_profiles', "https://www.facebook.com/acme\nhttps://twitter.com/AcmeSite/\nhttps://x.com/other" );

		$this->author_id = self::factory()->user->create( array( 'role' => 'author' ) );
		update_user_meta( $this->author_id, SWPS_Author_Profile::META_SAMEAS, "https://github.com/writer\nhttps://x.com/the_writer" );

		$this->post_id = self::factory()->post->create(
			array(
				'post_status' => 'publish',
				'post_author' => $this->author_id,
			)
		);
	}

	public function tear_down(): void {
		remove_all_filters( 'swps_twitter_site' );
		remove_all_filters( 'swps_twitter_creator' );
		parent::tear_down();
	}

	private function singular_head( int $post_id ): string {
		$this->go_to( get_permalink( $post_id ) );
		ob_start();
		StrataWP_SEO::instance()->meta_editor->output_meta_tags();
		return (string) ob_get_clean();
	}

	public function test_singular_post_gets_site_and_creator(): void {
		$html = $this->singular_head( $this->post_id );

		$this->assertStringContainsString( '<meta name="twitter:site" content="@AcmeSite" />', $html );
		$this->assertStringContainsString( '<meta name="twitter:creator" content="@the_writer" />', $html );
	}

	public function test_author_without_an_x_profile_gets_no_creator(): void {
		delete_user_meta( $this->author_id, SWPS_Author_Profile::META_SAMEAS );
		$html = $this->singular_head( $this->post_id );

		$this->assertStringContainsString( 'twitter:site', $html );
		$this->assertStringNotContainsString( 'twitter:creator', $html );
	}

	public function test_site_without_an_x_profile_gets_no_site(): void {
		update_option( 'swps_schema_social_profiles', 'https://www.facebook.com/acme' );
		$html = $this->singular_head( $this->post_id );

		$this->assertStringNotContainsString( 'twitter:site', $html );
		$this->assertStringContainsString( 'twitter:creator', $html );
	}

	public function test_filters_can_change_or_remove_the_tags(): void {
		add_filter( 'swps_twitter_site', fn() => '@Changed' );
		add_filter( 'swps_twitter_creator', '__return_empty_string' );
		$html = $this->singular_head( $this->post_id );

		$this->assertStringContainsString( '<meta name="twitter:site" content="@Changed" />', $html );
		$this->assertStringNotContainsString( 'twitter:creator', $html );
	}

	public function test_creator_filter_gets_the_post_id(): void {
		$seen = 0;
		add_filter(
			'swps_twitter_creator',
			function ( $handle, $post_id ) use ( &$seen ) {
				$seen = $post_id;
				return $handle;
			},
			10,
			2
		);
		$this->singular_head( $this->post_id );

		$this->assertSame( $this->post_id, $seen );
	}

	public function test_archive_gets_site_but_no_creator(): void {
		$cat = self::factory()->category->create();
		wp_set_post_categories( $this->post_id, array( $cat ) );
		$this->go_to( get_category_link( $cat ) );
		ob_start();
		StrataWP_SEO::instance()->search_appearance->output_og_tags();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '<meta name="twitter:site" content="@AcmeSite" />', $html );
		$this->assertStringNotContainsString( 'twitter:creator', $html );
	}

	public function test_audit_module_gets_site_and_creator(): void {
		$this->go_to( get_permalink( $this->post_id ) );
		ob_start();
		SWPS_OpenGraph_Module::output_meta_tags();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '<meta name="twitter:site" content="@AcmeSite" />', $html );
		$this->assertStringContainsString( '<meta name="twitter:creator" content="@the_writer" />', $html );
	}
}
