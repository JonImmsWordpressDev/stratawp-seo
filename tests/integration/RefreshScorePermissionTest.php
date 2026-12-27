<?php
/**
 * The posts-list "Refresh" SEO score action (wp_ajax_swps_refresh_seo_score)
 * only scores posts the current user can edit.
 *
 * @package StrataWP_SEO
 */

class RefreshScorePermissionTest extends WP_Ajax_UnitTestCase {

	private int $admin_post;

	public function set_up(): void {
		parent::set_up();
		// The plugin builds the posts-list column only when is_admin() at load time.
		if ( ! has_action( 'wp_ajax_swps_refresh_seo_score' ) ) {
			new SWPS_Post_List_SEO( new SWPS_Content_Scorer() );
		}
		$admin           = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->admin_post = self::factory()->post->create(
			array(
				'post_author'  => $admin,
				'post_status'  => 'private',
				'post_title'   => 'Private admin post',
				'post_content' => 'Private draft text the contributor should not see scored.',
			)
		);
	}

	private function refresh( int $post_id ): array {
		$_POST = array(
			'action'  => 'swps_refresh_seo_score',
			'nonce'   => wp_create_nonce( 'swps_nonce' ),
			'post_id' => $post_id,
		);
		try {
			$this->_handleAjax( 'swps_refresh_seo_score' );
		} catch ( WPAjaxDieContinueException $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- wp_send_json ends the handler.
		}
		$response             = json_decode( $this->_last_response, true );
		$this->_last_response = '';
		return is_array( $response ) ? $response : array();
	}

	public function test_contributor_cannot_score_a_post_they_cannot_edit(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );

		$response = $this->refresh( $this->admin_post );

		$this->assertFalse( $response['success'] ?? null );
		$this->assertArrayNotHasKey( 'html', $response['data'] ?? array() );
		$this->assertSame( '', get_post_meta( $this->admin_post, '_swps_seo_score_value', true ) );
		$this->assertSame( '', get_post_meta( $this->admin_post, '_swps_seo_score', true ) );
	}

	public function test_contributor_can_score_their_own_draft(): void {
		$contributor = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$own         = self::factory()->post->create(
			array(
				'post_author' => $contributor,
				'post_status' => 'draft',
			)
		);
		wp_set_current_user( $contributor );

		$response = $this->refresh( $own );

		$this->assertTrue( $response['success'] ?? null );
		$this->assertArrayHasKey( 'score', $response['data'] ?? array() );
	}

	public function test_editor_can_score_another_authors_post(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$response = $this->refresh( $this->admin_post );

		$this->assertTrue( $response['success'] ?? null );
	}
}
