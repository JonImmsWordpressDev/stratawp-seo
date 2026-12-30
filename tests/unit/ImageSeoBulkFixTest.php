<?php
/**
 * Tests for SWPS_Image_SEO::fix_batch() (issue #400).
 *
 * Drives the bulk fix the way admin/js/image-seo.js does, against a small
 * in-memory $wpdb, and checks that images which get no alt text are passed
 * over instead of being fetched again forever.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-image-seo.php';

if ( ! function_exists( 'update_post_meta' ) ) {
	function update_post_meta( $id, $key, $value ) {
		$GLOBALS['swps_test_postmeta'][ $id ][ $key ] = $value;
		return true;
	}
}

/**
 * @covers SWPS_Image_SEO::fix_batch
 * @covers SWPS_Image_SEO::get_missing_alt_ids
 */
class ImageSeoBulkFixTest extends TestCase {

	protected function setUp(): void {
		$GLOBALS['swps_test_postmeta'] = array();
		$GLOBALS['wpdb']               = new class() {
			public string $posts    = 'wp_posts';
			public string $postmeta = 'wp_postmeta';

			/** @var int[] Image attachment IDs in the library. */
			public array $images = array();

			public function prepare( string $query, ...$args ): string {
				return vsprintf( str_replace( '%%', '%%%%', $query ), $args );
			}

			public function get_col( string $sql ): array {
				preg_match( '/\( (\d+) = 0 OR p\.ID < (\d+) \)/', $sql, $before );
				preg_match( '/LIMIT (\d+)/', $sql, $limit );
				$below = $before ? (int) $before[2] : 0;
				$ids   = array_filter(
					$this->images,
					function ( $id ) use ( $below ) {
						return '' === ( $GLOBALS['swps_test_postmeta'][ $id ]['_wp_attachment_image_alt'] ?? '' ) && ( 0 === $below || $id < $below );
					}
				);
				rsort( $ids );
				return array_slice( $ids, 0, (int) $limit[1] );
			}
		};
	}

	/**
	 * An Image SEO instance whose alt generator fails for the given IDs.
	 *
	 * @param int[] $unfixable IDs that get no alt text.
	 */
	private function subject( array $unfixable ): SWPS_Image_SEO {
		$ref = new ReflectionClass(
			new class( $unfixable ) extends SWPS_Image_SEO {
				public function __construct( array $unfixable = array() ) {
					$this->unfixable = $unfixable;
				}
				/** @var int[] */
				public array $unfixable;
				public function generate_alt_for( int $attachment_id ): string {
					return in_array( $attachment_id, $this->unfixable, true ) ? '' : 'Alt ' . $attachment_id;
				}
			}
		);
		return $ref->newInstance( $unfixable );
	}

	/**
	 * IDs that got alt text, ascending.
	 *
	 * @return int[]
	 */
	private function ids_with_alt(): array {
		$ids = array_keys(
			array_filter(
				$GLOBALS['swps_test_postmeta'],
				function ( $meta ) {
					return '' !== ( $meta['_wp_attachment_image_alt'] ?? '' );
				}
			)
		);
		sort( $ids );
		return $ids;
	}

	/**
	 * Run batches with the stop rule from image-seo.js.
	 *
	 * @return array{fixed:int, skipped:int, requests:int}
	 */
	private function run_bulk_fix( SWPS_Image_SEO $seo, int $batch ): array {
		$totals = array(
			'fixed'    => 0,
			'skipped'  => 0,
			'requests' => 0,
		);
		$before = 0;
		while ( $totals['requests'] < 50 ) {
			$data = $seo->fix_batch( $batch, $before );
			++$totals['requests'];
			$totals['fixed']   += $data['fixed'];
			$totals['skipped'] += $data['skipped'];
			if ( 0 === $data['attempted'] || 0 === $data['next'] ) {
				break;
			}
			$before = $data['next'];
		}
		return $totals;
	}

	/**
	 * The reproduction from the issue: IMG_1234.jpg (103) gets no alt text.
	 */
	public function test_unfixable_image_does_not_loop(): void {
		$GLOBALS['wpdb']->images = array( 101, 102, 103 );

		$totals = $this->run_bulk_fix( $this->subject( array( 103 ) ), 20 );

		$this->assertSame( 2, $totals['fixed'] );
		$this->assertSame( 1, $totals['skipped'] );
		$this->assertSame( 2, $totals['requests'] );
		$this->assertSame( array( 101, 102 ), $this->ids_with_alt() );
	}

	/**
	 * A full batch of unfixable newest images no longer hides the older ones.
	 */
	public function test_older_images_are_reached_past_a_full_unfixable_batch(): void {
		$GLOBALS['wpdb']->images = range( 1, 30 );

		$totals = $this->run_bulk_fix( $this->subject( range( 11, 30 ) ), 20 );

		$this->assertSame( 10, $totals['fixed'] );
		$this->assertSame( 20, $totals['skipped'] );
		$this->assertSame( range( 1, 10 ), $this->ids_with_alt() );
	}

	public function test_batch_reports_the_lowest_id_as_next(): void {
		$GLOBALS['wpdb']->images = array( 5, 9, 12 );

		$data = $this->subject( array() )->fix_batch( 2, 0 );

		$this->assertSame( 2, $data['attempted'] );
		$this->assertSame( 9, $data['next'] );

		$data = $this->subject( array() )->fix_batch( 2, 9 );
		$this->assertSame( array( 'fixed' => 1, 'skipped' => 0, 'attempted' => 1, 'next' => 5 ), $data );
	}

	public function test_empty_library_returns_zero_next(): void {
		$data = $this->subject( array() )->fix_batch( 20, 0 );

		$this->assertSame( array( 'fixed' => 0, 'skipped' => 0, 'attempted' => 0, 'next' => 0 ), $data );
	}
}
