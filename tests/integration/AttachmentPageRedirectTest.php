<?php
/**
 * Issue #332: attachment pages redirect to the file or the parent post, and
 * the Yoast / Rank Math setting is carried over by the migration.
 *
 * @package StrataWP_SEO
 */

class AttachmentPageRedirectTest extends WP_UnitTestCase {

	private int $parent_id;
	private int $attachment_id;
	private int $orphan_id;

	public function set_up(): void {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );

		// Sites created before WordPress 6.4 keep attachment pages on.
		update_option( 'wp_attachment_pages_enabled', 1 );
		delete_option( 'swps_attachment_pages' );

		$this->parent_id     = self::factory()->post->create( array( 'post_status' => 'publish' ) );
		$this->attachment_id = self::factory()->attachment->create_object(
			array(
				'file'           => 'attached.jpg',
				'post_parent'    => $this->parent_id,
				'post_mime_type' => 'image/jpeg',
			)
		);
		$this->orphan_id     = self::factory()->attachment->create_object(
			array(
				'file'           => 'orphan.jpg',
				'post_parent'    => 0,
				'post_mime_type' => 'image/jpeg',
			)
		);
	}

	private function visit( int $attachment_id ): string {
		$this->go_to( home_url( '?attachment_id=' . $attachment_id ) );
		$this->assertTrue( is_attachment() );

		return SWPS_Search_Appearance::attachment_redirect_url();
	}

	public function test_unset_option_redirects_to_the_file(): void {
		$file_url = wp_get_attachment_url( $this->attachment_id );

		$this->assertNotEmpty( $file_url );
		$this->assertSame( $file_url, $this->visit( $this->attachment_id ) );
	}

	public function test_file_mode_redirects_to_the_file(): void {
		update_option( 'swps_attachment_pages', 'file' );

		$this->assertSame( wp_get_attachment_url( $this->attachment_id ), $this->visit( $this->attachment_id ) );
	}

	public function test_parent_mode_redirects_to_the_parent_post(): void {
		update_option( 'swps_attachment_pages', 'parent' );

		$this->assertSame( get_permalink( $this->parent_id ), $this->visit( $this->attachment_id ) );
	}

	public function test_parent_mode_without_a_parent_redirects_to_the_file(): void {
		update_option( 'swps_attachment_pages', 'parent' );

		$this->assertSame( wp_get_attachment_url( $this->orphan_id ), $this->visit( $this->orphan_id ) );
	}

	public function test_parent_mode_with_an_unpublished_parent_redirects_to_the_file(): void {
		wp_update_post(
			array(
				'ID'          => $this->parent_id,
				'post_status' => 'draft',
			)
		);

		// Called on the post: visitors get a 404 for an attachment whose
		// parent is a draft, so the request never reaches the redirect.
		$this->assertSame(
			wp_get_attachment_url( $this->attachment_id ),
			SWPS_Search_Appearance::attachment_target( get_post( $this->attachment_id ), 'parent' )
		);
	}

	public function test_none_mode_leaves_the_attachment_page(): void {
		update_option( 'swps_attachment_pages', 'none' );

		$this->assertSame( '', $this->visit( $this->attachment_id ) );
		$this->assertSame( '', $this->visit( $this->orphan_id ) );
	}

	public function test_unknown_stored_value_redirects_to_the_file(): void {
		update_option( 'swps_attachment_pages', 'something-else' );

		$this->assertSame( wp_get_attachment_url( $this->attachment_id ), $this->visit( $this->attachment_id ) );
	}

	public function test_no_redirect_when_core_attachment_pages_are_off(): void {
		update_option( 'wp_attachment_pages_enabled', 0 );
		update_option( 'swps_attachment_pages', 'parent' );

		$this->assertSame( '', $this->visit( $this->attachment_id ) );
	}

	public function test_no_redirect_when_the_core_option_is_missing(): void {
		delete_option( 'wp_attachment_pages_enabled' );

		$this->assertSame( '', $this->visit( $this->attachment_id ) );
	}

	public function test_no_redirect_outside_attachment_pages(): void {
		$this->go_to( get_permalink( $this->parent_id ) );

		$this->assertFalse( is_attachment() );
		$this->assertSame( '', SWPS_Search_Appearance::attachment_redirect_url() );
	}

	public function test_yoast_redirect_on_migrates_to_file(): void {
		update_option( 'wpseo_titles', array( 'disable-attachment' => true ) );

		( new SWPS_Migration() )->run( 'yoast', 'skip', array( 'settings' ) );

		$this->assertSame( 'file', get_option( 'swps_attachment_pages' ) );
	}

	public function test_yoast_redirect_off_migrates_to_none(): void {
		update_option( 'wpseo_titles', array( 'disable-attachment' => false ) );

		( new SWPS_Migration() )->run( 'yoast', 'skip', array( 'settings' ) );

		$this->assertSame( 'none', get_option( 'swps_attachment_pages' ) );
		$this->assertSame( '', $this->visit( $this->attachment_id ) );
	}

	public function test_yoast_without_the_setting_leaves_the_option_unset(): void {
		update_option( 'wpseo_titles', array( 'separator' => 'sc-dash' ) );

		( new SWPS_Migration() )->run( 'yoast', 'skip', array( 'settings' ) );

		$this->assertFalse( get_option( 'swps_attachment_pages' ) );
	}

	public function test_rank_math_redirect_on_migrates_to_parent(): void {
		update_option( 'rank-math-options-general', array( 'attachment_redirect_urls' => 'on' ) );

		( new SWPS_Migration() )->run( 'rank_math', 'skip', array( 'settings' ) );

		$this->assertSame( 'parent', get_option( 'swps_attachment_pages' ) );
		$this->assertSame( get_permalink( $this->parent_id ), $this->visit( $this->attachment_id ) );
	}

	public function test_rank_math_redirect_off_migrates_to_none(): void {
		update_option( 'rank-math-options-general', array( 'attachment_redirect_urls' => 'off' ) );

		( new SWPS_Migration() )->run( 'rank_math', 'skip', array( 'settings' ) );

		$this->assertSame( 'none', get_option( 'swps_attachment_pages' ) );
	}

	public function test_rank_math_without_the_setting_leaves_the_option_unset(): void {
		update_option( 'rank-math-options-general', array( 'strip_category_base' => 'on' ) );

		( new SWPS_Migration() )->run( 'rank_math', 'skip', array( 'settings' ) );

		$this->assertFalse( get_option( 'swps_attachment_pages' ) );
	}

	public function test_migration_undo_removes_the_option(): void {
		update_option( 'rank-math-options-general', array( 'attachment_redirect_urls' => 'on' ) );

		$migration = new SWPS_Migration();
		$migration->run( 'rank_math', 'skip', array( 'settings' ) );
		$migration->undo();

		$this->assertFalse( get_option( 'swps_attachment_pages' ) );
	}
}
