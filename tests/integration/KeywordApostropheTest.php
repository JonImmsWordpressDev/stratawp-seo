<?php
/**
 * Keywords page (#437): a tracked keyword with an apostrophe is stored
 * without the backslash WordPress adds to $_POST, can be untracked, and
 * keywords stored with that backslash before the fix are cleaned once.
 *
 * @package StrataWP_SEO
 */

class KeywordApostropheTest extends WP_Ajax_UnitTestCase {

	private string $table;

	public function set_up(): void {
		parent::set_up();
		if ( ! has_action( 'wp_ajax_swps_track_keyword' ) ) {
			new SWPS_Keywords_Page( new SWPS_Keyword_Tracker( new SWPS_Search_Console() ) );
		}

		global $wpdb;
		$this->table = $wpdb->prefix . 'swps_keyword_tracking';
		$wpdb->query( "DELETE FROM {$this->table}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery

		wp_set_current_user( self::factory()->user->create( array( 'role' => 'administrator' ) ) );
	}

	/**
	 * Run an AJAX action with $_POST slashed the way wp_magic_quotes() leaves it.
	 */
	private function ajax( string $action, array $args ): array {
		$_POST = wp_slash(
			array_merge(
				array(
					'action' => $action,
					'nonce'  => wp_create_nonce( 'swps_nonce' ),
				),
				$args
			)
		);
		try {
			$this->_handleAjax( $action );
		} catch ( WPAjaxDieContinueException $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch -- wp_send_json ends the handler.
		}
		$response             = json_decode( $this->_last_response, true );
		$this->_last_response = '';
		return is_array( $response ) ? $response : array();
	}

	private function stored(): array {
		global $wpdb;
		return $wpdb->get_col( "SELECT keyword FROM {$this->table} ORDER BY date, keyword" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
	}

	public function test_track_stores_an_apostrophe_without_a_backslash(): void {
		$response = $this->ajax( 'swps_track_keyword', array( 'keyword' => "Men's running shoes" ) );

		$this->assertTrue( $response['success'] ?? false );
		$this->assertSame( array( "men's running shoes" ), $this->stored() );
	}

	public function test_untrack_removes_a_listed_keyword_with_an_apostrophe(): void {
		$this->ajax( 'swps_track_keyword', array( 'keyword' => "beginner's guide" ) );
		// The page sends back the keyword the list returned.
		$listed   = $this->ajax( 'swps_get_keywords', array() );
		$keyword  = $listed['data'][0]['keyword'] ?? '';
		$response = $this->ajax( 'swps_untrack_keyword', array( 'keyword' => $keyword ) );

		$this->assertTrue( $response['success'] ?? false );
		$this->assertSame( array(), $this->stored() );
	}

	public function test_cleanup_unslashes_stored_keywords_once_and_keeps_clean_rows(): void {
		global $wpdb;
		$rows = array(
			array( "men\\'s running shoes", '2026-12-01', 3 ),
			array( "men\\'s running shoes", '2026-12-08', 4 ),
			array( "men's running shoes", '2026-12-08', 9 ),
			array( 'plain keyword', '2026-12-08', 1 ),
		);
		foreach ( $rows as $row ) {
			$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
				$this->table,
				array(
					'keyword' => $row[0],
					'date'    => $row[1],
					'clicks'  => $row[2],
				)
			);
		}
		delete_option( SWPS_Keyword_Tracker::OPT_UNSLASHED );

		SWPS_Keyword_Tracker::maybe_unslash_stored_keywords();

		$this->assertSame( array( "men's running shoes", "men's running shoes", 'plain keyword' ), $this->stored() );
		$clicks = $wpdb->get_var( $wpdb->prepare( "SELECT clicks FROM {$this->table} WHERE keyword = %s AND date = %s", "men's running shoes", '2026-12-08' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery
		$this->assertSame( '9', $clicks, 'The clean row for a date wins over the slashed copy.' );
		$this->assertSame( 1, (int) get_option( SWPS_Keyword_Tracker::OPT_UNSLASHED ) );

		// Runs once: a later slashed row (not possible after the fix) is left alone.
		$wpdb->insert( $this->table, array( 'keyword' => "it\\'s", 'date' => '2026-12-09' ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		SWPS_Keyword_Tracker::maybe_unslash_stored_keywords();
		$this->assertContains( "it\\'s", $this->stored() );
	}
}
