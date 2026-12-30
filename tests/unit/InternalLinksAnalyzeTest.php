<?php
/**
 * Unit tests for SWPS_Internal_Links::analyze_post() and upsert_link():
 * a keyword suggestion must not overwrite a link the post already has.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

if ( ! function_exists( 'add_action' ) ) {
	function add_action( ...$args ) {}
}
if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( ...$args ) {}
}
if ( ! function_exists( 'get_option' ) ) {
	function get_option( $option, $default_value = false ) {
		return $GLOBALS['swps_test_options'][ $option ] ?? $default_value;
	}
}
if ( ! function_exists( 'home_url' ) ) {
	function home_url( $path = '' ) {
		return 'https://example.com' . $path;
	}
}
if ( ! function_exists( 'url_to_postid' ) ) {
	function url_to_postid( $url ) {
		return $GLOBALS['swps_test_url_map'][ $url ] ?? 0;
	}
}
if ( ! function_exists( 'current_time' ) ) {
	function current_time( $type ) {
		return '2026-07-25 00:00:00';
	}
}
if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $str ) {
		return trim( strip_tags( (string) $str ) );
	}
}
if ( ! function_exists( 'get_post_meta' ) ) {
	function get_post_meta( $id, $key = '', $single = false ) {
		return $GLOBALS['swps_test_postmeta'][ $id ][ $key ] ?? '';
	}
}
if ( ! function_exists( 'update_post_meta' ) ) {
	function update_post_meta( $id, $key, $value ) {
		$GLOBALS['swps_test_postmeta'][ $id ][ $key ] = $value;
		return true;
	}
}
if ( ! function_exists( 'delete_post_meta' ) ) {
	function delete_post_meta( $id, $key ) {
		unset( $GLOBALS['swps_test_postmeta'][ $id ][ $key ] );
		return true;
	}
}
if ( ! function_exists( 'get_post' ) ) {
	function get_post( $id ) {
		return $GLOBALS['swps_test_post_objects'][ $id ] ?? null;
	}
}

require_once __DIR__ . '/../../includes/class-link-keyword-engine.php';
require_once __DIR__ . '/../../includes/class-link-ai-engine.php';
require_once __DIR__ . '/../../includes/class-cross-site-links.php';
require_once __DIR__ . '/../../includes/class-internal-links.php';

/**
 * wpdb double that keeps graph rows keyed by source and target, so an
 * upsert sees what an earlier write stored.
 */
class SWPS_Test_Graph_WPDB {
	public $prefix = 'wp_';
	public $rows   = array();

	public function prepare( $query, ...$args ) {
		return array(
			'query' => $query,
			'args'  => $args,
		);
	}

	public function get_row( $prepared, ...$rest ) {
		list( $source, $target ) = $prepared['args'];
		$key                     = $source . ':' . $target;
		if ( ! isset( $this->rows[ $key ] ) ) {
			return null;
		}
		return array(
			'id'     => $key,
			'status' => $this->rows[ $key ]['status'],
		);
	}

	public function get_results( ...$args ) {
		return array();
	}

	public function insert( $table, $data, $format = null ) {
		$this->rows[ $data['source_post_id'] . ':' . $data['target_post_id'] ] = $data;
		return 1;
	}

	public function update( $table, $data, $where, ...$rest ) {
		$this->rows[ $where['id'] ] = array_merge( $this->rows[ $where['id'] ], $data );
		return 1;
	}

	public function delete( ...$args ) {
		return 1;
	}

	public function query( ...$args ) {
		return 1;
	}
}

class InternalLinksAnalyzeTest extends TestCase {

	private SWPS_Test_Graph_WPDB $wpdb;

	protected function setUp(): void {
		parent::setUp();
		$GLOBALS['swps_test_options']      = array();
		$GLOBALS['swps_test_postmeta']     = array();
		$GLOBALS['swps_test_url_map']      = array();
		$GLOBALS['swps_test_post_objects'] = array();
		$this->wpdb                        = new SWPS_Test_Graph_WPDB();
		$GLOBALS['wpdb']                   = $this->wpdb;
	}

	/**
	 * @param array $related What the keyword engine's find_related() returns.
	 */
	private function make_engine( array $related ): SWPS_Internal_Links {
		$api  = $this->getMockBuilder( SWPS_AI_Provider::class )
			->disableOriginalConstructor()
			->getMockForAbstractClass();
		$cost = $this->getMockBuilder( SWPS_Cost_Tracker::class )
			->disableOriginalConstructor()
			->getMock();

		$keywords = $this->getMockBuilder( SWPS_Link_Keyword_Engine::class )
			->onlyMethods( array( 'index_post', 'find_related' ) )
			->getMock();
		$keywords->method( 'find_related' )->willReturn( $related );

		return new SWPS_Internal_Links( $keywords, new SWPS_Link_AI_Engine( $api, $cost ) );
	}

	private function publish_post( int $id, string $content ): void {
		$GLOBALS['swps_test_post_objects'][ $id ] = (object) array(
			'ID'           => $id,
			'post_status'  => 'publish',
			'post_content' => $content,
		);
	}

	public function test_already_linked_candidate_stays_existing(): void {
		$GLOBALS['swps_test_url_map']['https://example.com/post-b/'] = 20;
		$this->publish_post( 10, '<p>Read <a href="https://example.com/post-b/">post B</a>.</p>' );

		$this->make_engine(
			array(
				array(
					'post_id' => 20,
					'score'   => 0.8,
				),
			)
		)->analyze_post( 10 );

		$this->assertSame( 'existing', $this->wpdb->rows['10:20']['status'] );
		$this->assertSame( 'manual', $this->wpdb->rows['10:20']['match_type'] );
	}

	public function test_unlinked_candidate_is_suggested(): void {
		$this->publish_post( 10, '<p>No links.</p>' );

		$this->make_engine(
			array(
				array(
					'post_id' => 30,
					'score'   => 0.6,
				),
			)
		)->analyze_post( 10 );

		$this->assertSame( 'suggested', $this->wpdb->rows['10:30']['status'] );
		$this->assertSame( 'keyword', $this->wpdb->rows['10:30']['match_type'] );
	}

	public function test_suggestion_does_not_replace_inserted_or_dismissed(): void {
		$engine = $this->make_engine( array() );

		foreach ( array( 'inserted' => 21, 'dismissed' => 22 ) as $status => $target ) {
			$engine->upsert_link(
				array(
					'source_post_id' => 10,
					'target_post_id' => $target,
					'status'         => $status,
				)
			);
			$engine->upsert_link(
				array(
					'source_post_id' => 10,
					'target_post_id' => $target,
					'status'         => 'suggested',
				)
			);

			$this->assertSame( $status, $this->wpdb->rows[ '10:' . $target ]['status'] );
		}
	}

	public function test_existing_link_still_replaces_suggestion(): void {
		$engine = $this->make_engine( array() );

		$engine->upsert_link(
			array(
				'source_post_id' => 10,
				'target_post_id' => 20,
				'status'         => 'suggested',
			)
		);
		$engine->upsert_link(
			array(
				'source_post_id' => 10,
				'target_post_id' => 20,
				'status'         => 'existing',
			)
		);

		$this->assertSame( 'existing', $this->wpdb->rows['10:20']['status'] );
	}
}
