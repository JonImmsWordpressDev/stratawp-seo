<?php
/**
 * "Generate meta" (wp_ajax_swps_generate_meta) and the Internal Links AJAX
 * actions only act on posts the current user can edit.
 *
 * @package StrataWP_SEO
 */

class PostScopedAjaxPermissionTest extends WP_Ajax_UnitTestCase {

	private int $admin_post;

	private int $target_post;

	public function set_up(): void {
		parent::set_up();
		// Both classes add their AJAX actions only when built in wp-admin.
		if ( ! has_action( 'wp_ajax_swps_generate_meta' ) ) {
			new SWPS_Meta_Editor();
		}
		if ( ! has_action( 'wp_ajax_swps_link_dismiss' ) ) {
			$api = SWPS_Provider_Factory::create_ai_provider();
			new SWPS_Internal_Links(
				new SWPS_Link_Keyword_Engine(),
				new SWPS_Link_AI_Engine( $api, new SWPS_Cost_Tracker() ),
				new SWPS_Cross_Site_Links()
			);
		}

		$admin             = self::factory()->user->create( array( 'role' => 'administrator' ) );
		$this->admin_post  = self::factory()->post->create(
			array(
				'post_author'  => $admin,
				'post_status'  => 'private',
				'post_title'   => 'Private admin post',
				'post_content' => 'Private text a contributor must not send to the AI.',
			)
		);
		$this->target_post = self::factory()->post->create( array( 'post_author' => $admin ) );

		global $wpdb;
		$now = current_time( 'mysql' );
		$wpdb->replace( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prefix . 'swps_link_graph',
			array(
				'source_post_id' => $this->admin_post,
				'target_post_id' => $this->target_post,
				'status'         => 'suggested',
				'created_at'     => $now,
				'updated_at'     => $now,
			)
		);
	}

	private function ajax( string $action, string $nonce_action, array $args ): array {
		$_POST = array_merge(
			array(
				'action' => $action,
				'nonce'  => wp_create_nonce( $nonce_action ),
			),
			$args
		);
		try {
			$this->_handleAjax( $action );
		} catch ( WPAjaxDieContinueException $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- wp_send_json ends the handler.
		}
		$response             = json_decode( $this->_last_response, true );
		$this->_last_response = '';
		return is_array( $response ) ? $response : array();
	}

	private function link_status( int $source, int $target ): ?string {
		global $wpdb;
		$table = $wpdb->prefix . 'swps_link_graph';
		return $wpdb->get_var( $wpdb->prepare( "SELECT status FROM {$table} WHERE source_post_id = %d AND target_post_id = %d", $source, $target ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	public function test_contributor_cannot_generate_meta_for_a_post_they_cannot_edit(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );

		$response = $this->ajax(
			'swps_generate_meta',
			'swps_nonce',
			array( 'post_id' => $this->admin_post )
		);

		$this->assertFalse( $response['success'] ?? null );
		$this->assertSame( 'Insufficient permissions.', $response['data']['message'] ?? null );
		$this->assertSame( '', get_post_meta( $this->admin_post, '_swps_focus_keyword', true ) );
		$this->assertSame( '', get_post_meta( $this->admin_post, 'rank_math_focus_keyword', true ) );
	}

	public function test_contributor_cannot_change_links_on_a_post_they_cannot_edit(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'contributor' ) ) );

		$suggestions = $this->ajax( 'swps_link_suggestions', 'swps_internal_links', array( 'post_id' => $this->admin_post ) );
		$dismiss     = $this->ajax(
			'swps_link_dismiss',
			'swps_internal_links',
			array(
				'post_id'   => $this->admin_post,
				'target_id' => $this->target_post,
			)
		);
		$insert      = $this->ajax(
			'swps_link_insert',
			'swps_internal_links',
			array(
				'post_id'   => $this->admin_post,
				'target_id' => $this->target_post,
			)
		);

		$this->assertFalse( $suggestions['success'] ?? null );
		$this->assertFalse( $dismiss['success'] ?? null );
		$this->assertFalse( $insert['success'] ?? null );
		$this->assertSame( 'suggested', $this->link_status( $this->admin_post, $this->target_post ) );
	}

	public function test_contributor_can_change_links_on_their_own_draft(): void {
		$contributor = self::factory()->user->create( array( 'role' => 'contributor' ) );
		$own         = self::factory()->post->create(
			array(
				'post_author' => $contributor,
				'post_status' => 'draft',
			)
		);
		wp_set_current_user( $contributor );

		$response = $this->ajax(
			'swps_link_insert',
			'swps_internal_links',
			array(
				'post_id'   => $own,
				'target_id' => $this->target_post,
			)
		);

		$this->assertTrue( $response['success'] ?? null );
		$this->assertSame( 'inserted', $this->link_status( $own, $this->target_post ) );
	}

	public function test_editor_can_change_links_on_another_authors_post(): void {
		wp_set_current_user( self::factory()->user->create( array( 'role' => 'editor' ) ) );

		$response = $this->ajax(
			'swps_link_dismiss',
			'swps_internal_links',
			array(
				'post_id'   => $this->admin_post,
				'target_id' => $this->target_post,
			)
		);

		$this->assertTrue( $response['success'] ?? null );
		$this->assertSame( 'dismissed', $this->link_status( $this->admin_post, $this->target_post ) );
	}
}
