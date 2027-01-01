<?php
/**
 * The analytics metabox stats action (wp_ajax_swps_analytics_post_stats)
 * only returns stats for posts the current user can edit.
 *
 * @package StrataWP_SEO
 */

class PostStatsPermissionTest extends WP_Ajax_UnitTestCase {

	private int $admin_post;

	public function set_up(): void {
		parent::set_up();
		// The plugin builds the analytics dashboard only in wp-admin.
		if ( ! has_action( 'wp_ajax_swps_analytics_post_stats' ) ) {
			new SWPS_Analytics_Dashboard( new SWPS_Analytics_Tracker(), new SWPS_Search_Console() );
		}
		$admin            = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->admin_post = self::factory()->post->create(
			array(
				'post_author' => $admin,
				'post_status' => 'private',
				'post_title'  => 'Private admin post',
			)
		);
	}

	private function post_stats( int $post_id ): array {
		$_POST = array(
			'action'  => 'swps_analytics_post_stats',
			'nonce'   => wp_create_nonce( 'swps_nonce' ),
			'post_id' => $post_id,
		);
		try {
			$this->_handleAjax( 'swps_analytics_post_stats' );
		} catch ( WPAjaxDieContinueException $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- wp_send_json ends the handler.
		}
		$response             = json_decode( $this->_last_response, true );
		$this->_last_response = '';
		return is_array( $response ) ? $response : array();
	}

	public function test_contributor_cannot_read_stats_of_a_post_they_cannot_edit(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );

		$response = $this->post_stats( $this->admin_post );

		$this->assertFalse( $response['success'] ?? null );
		$this->assertSame( 'Insufficient permissions.', $response['data']['message'] ?? null );
		$this->assertArrayNotHasKey( 'views_30d', $response['data'] ?? array() );
	}

	public function test_contributor_can_read_stats_of_their_own_draft(): void {
		$contributor = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$own         = self::factory()->post->create(
			array(
				'post_author' => $contributor,
				'post_status' => 'draft',
			)
		);
		wp_set_current_user( $contributor );

		$response = $this->post_stats( $own );

		$this->assertTrue( $response['success'] ?? null );
		$this->assertArrayHasKey( 'views_30d', $response['data'] ?? array() );
	}

	public function test_editor_can_read_stats_of_another_authors_post(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$response = $this->post_stats( $this->admin_post );

		$this->assertTrue( $response['success'] ?? null );
		$this->assertArrayHasKey( 'views_30d', $response['data'] ?? array() );
	}
}
