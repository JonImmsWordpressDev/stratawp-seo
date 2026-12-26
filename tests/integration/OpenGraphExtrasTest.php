<?php
/**
 * Issue #321: og:locale, article dates and image alt text in the social tags.
 *
 * @package StrataWP_SEO
 */

class OpenGraphExtrasTest extends WP_UnitTestCase {

	private int $post_id;
	private int $image_id;

	public function set_up(): void {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );

		$this->post_id  = self::factory()->post->create(
			array(
				'post_status'   => 'publish',
				'post_date'     => '2026-03-04 05:06:07',
				'post_date_gmt' => '2026-03-04 05:06:07',
			)
		);
		$this->image_id = self::factory()->attachment->create_object(
			array(
				'file'           => 'share.jpg',
				'post_parent'    => $this->post_id,
				'post_mime_type' => 'image/jpeg',
			)
		);
		wp_update_attachment_metadata(
			$this->image_id,
			array(
				'width'  => 1200,
				'height' => 630,
				'file'   => 'share.jpg',
				'sizes'  => array(),
			)
		);
		set_post_thumbnail( $this->post_id, $this->image_id );
		update_post_meta( $this->image_id, '_wp_attachment_image_alt', 'A <b>red</b> bicycle' );

		global $wpdb;
		$wpdb->update(
			$wpdb->posts,
			array(
				'post_modified'     => '2026-05-06 07:08:09',
				'post_modified_gmt' => '2026-05-06 07:08:09',
			),
			array( 'ID' => $this->post_id )
		);
		clean_post_cache( $this->post_id );
	}

	public function tear_down(): void {
		remove_all_filters( 'swps_og_locale' );
		parent::tear_down();
	}

	private function singular_head(): string {
		$this->go_to( get_permalink( $this->post_id ) );
		ob_start();
		StrataWP_SEO::instance()->meta_editor->output_meta_tags();
		return (string) ob_get_clean();
	}

	private function audit_head(): string {
		$this->go_to( get_permalink( $this->post_id ) );
		ob_start();
		SWPS_OpenGraph_Module::output_meta_tags();
		return (string) ob_get_clean();
	}

	public function test_singular_post_gets_locale_dates_and_alt(): void {
		$html = $this->singular_head();

		$this->assertStringContainsString( '<meta property="og:locale" content="en_US" />', $html );
		$this->assertStringContainsString( '<meta property="article:published_time" content="2026-03-04T05:06:07+00:00" />', $html );
		$this->assertStringContainsString( '<meta property="article:modified_time" content="2026-05-06T07:08:09+00:00" />', $html );
		$this->assertStringContainsString( '<meta property="og:image:alt" content="A red bicycle" />', $html );
		$this->assertStringContainsString( '<meta name="twitter:image:alt" content="A red bicycle" />', $html );
	}

	public function test_page_gets_locale_but_no_article_dates(): void {
		$page = self::factory()->post->create( array( 'post_type' => 'page' ) );
		$this->go_to( get_permalink( $page ) );
		ob_start();
		StrataWP_SEO::instance()->meta_editor->output_meta_tags();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( 'og:locale', $html );
		$this->assertStringNotContainsString( 'article:published_time', $html );
	}

	public function test_manual_social_image_has_no_alt(): void {
		update_post_meta( $this->post_id, '_swps_social_image', 'https://cdn.example.org/card.png' );
		$html = $this->singular_head();

		$this->assertStringContainsString( 'https://cdn.example.org/card.png', $html );
		$this->assertStringNotContainsString( 'image:alt', $html );
	}

	public function test_empty_alt_is_left_out(): void {
		delete_post_meta( $this->image_id, '_wp_attachment_image_alt' );
		$this->assertStringNotContainsString( 'image:alt', $this->singular_head() );
	}

	public function test_locale_filter_can_change_or_remove_the_tag(): void {
		add_filter( 'swps_og_locale', fn() => 'fr_CA' );
		$this->assertStringContainsString( '<meta property="og:locale" content="fr_CA" />', $this->singular_head() );

		remove_all_filters( 'swps_og_locale' );
		add_filter( 'swps_og_locale', '__return_empty_string' );
		$this->assertStringNotContainsString( 'og:locale', $this->singular_head() );
	}

	public function test_archive_gets_locale(): void {
		$cat = self::factory()->category->create();
		wp_set_post_categories( $this->post_id, array( $cat ) );
		$this->go_to( get_category_link( $cat ) );
		ob_start();
		StrataWP_SEO::instance()->search_appearance->output_og_tags();
		$html = (string) ob_get_clean();

		$this->assertStringContainsString( '<meta property="og:locale" content="en_US" />', $html );
	}

	public function test_audit_module_gets_the_same_tags(): void {
		$html = $this->audit_head();

		$this->assertStringContainsString( '<meta property="og:locale" content="en_US" />', $html );
		$this->assertStringContainsString( '<meta property="article:published_time" content="2026-03-04T05:06:07+00:00" />', $html );
		$this->assertStringContainsString( '<meta property="article:modified_time" content="2026-05-06T07:08:09+00:00" />', $html );
		$this->assertStringContainsString( '<meta property="og:image:alt" content="A red bicycle" />', $html );
		$this->assertStringContainsString( '<meta name="twitter:image:alt" content="A red bicycle" />', $html );
	}
}
