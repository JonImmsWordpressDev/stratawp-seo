<?php
/**
 * Issue #340: posts with an embedded YouTube or Vimeo video get a
 * VideoObject node in the schema @graph.
 *
 * @package StrataWP_SEO
 */

class VideoSchemaIntegrationTest extends WP_UnitTestCase {

	private const YOUTUBE = '<!-- wp:embed {"url":"https://www.youtube.com/watch?v=dQw4w9WgXcQ","type":"video","providerNameSlug":"youtube"} -->
<figure class="wp-block-embed is-type-video is-provider-youtube wp-block-embed-youtube"><div class="wp-block-embed__wrapper">
https://www.youtube.com/watch?v=dQw4w9WgXcQ
</div><figcaption class="wp-element-caption">Tuning the plugin</figcaption></figure>
<!-- /wp:embed -->';

	private const VIMEO = '<!-- wp:embed {"url":"https://vimeo.com/76979871","type":"video","providerNameSlug":"vimeo"} -->
<figure class="wp-block-embed is-type-video is-provider-vimeo wp-block-embed-vimeo"><div class="wp-block-embed__wrapper">
https://vimeo.com/76979871
</div></figure>
<!-- /wp:embed -->';

	public function set_up(): void {
		parent::set_up();
		$this->set_permalink_structure( '/%postname%/' );
		update_option( 'blog_public', 1 );
	}

	public function tear_down(): void {
		remove_all_filters( 'swps_video_schema' );
		parent::tear_down();
	}

	private function post( string $content, array $args = array() ): int {
		return self::factory()->post->create(
			array_merge(
				array(
					'post_status'  => 'publish',
					'post_title'   => 'Video post',
					'post_content' => $content,
					'post_date'    => '2026-11-02 09:30:00',
				),
				$args
			)
		);
	}

	/**
	 * The @graph printed for a URL, keyed by @id.
	 */
	private function graph( string $url ): array {
		$this->go_to( $url );
		ob_start();
		( new SWPS_Schema() )->output_schema();
		$html = (string) ob_get_clean();

		$this->assertMatchesRegularExpression( '#<script type="application/ld\+json">(.*)</script>#s', $html );
		preg_match( '#<script type="application/ld\+json">(.*)</script>#s', $html, $m );
		$doc = json_decode( $m[1], true );

		$nodes = array();
		foreach ( $doc['@graph'] as $node ) {
			$nodes[ $node['@id'] ?? $node['@type'] ] = $node;
		}
		return $nodes;
	}

	private function videos( array $graph ): array {
		return array_values( array_filter( $graph, fn( $n ) => 'VideoObject' === $n['@type'] ) );
	}

	public function test_youtube_embed_gets_a_video_object_linked_from_the_article(): void {
		$id        = $this->post( self::YOUTUBE );
		$permalink = get_permalink( $id );
		$graph     = $this->graph( $permalink );

		$video_id = trailingslashit( $permalink ) . '#video-1';
		$this->assertArrayHasKey( $video_id, $graph );
		$video = $graph[ $video_id ];

		$this->assertSame( 'Tuning the plugin', $video['name'] );
		$this->assertSame( 'Tuning the plugin', $video['description'] );
		$this->assertSame( 'https://www.youtube.com/embed/dQw4w9WgXcQ', $video['embedUrl'] );
		$this->assertSame( 'https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg', $video['thumbnailUrl'] );
		$this->assertSame( get_the_date( 'c', $id ), $video['uploadDate'] );

		$article = $graph[ SWPS_Schema_Graph::article_id( $permalink ) ];
		$this->assertSame( array( array( '@id' => $video_id ) ), $article['video'] );
		$this->assertArrayNotHasKey( 'video', $graph[ SWPS_Schema_Graph::webpage_id( $permalink ) ] );
	}

	public function test_without_caption_uses_title_and_meta_description(): void {
		$id = $this->post( self::YOUTUBE . "\n\n" . self::VIMEO );
		update_post_meta( $id, '_swps_meta_description', 'A walk through the settings.' );
		set_post_thumbnail( $id, self::factory()->attachment->create_upload_object( DIR_TESTDATA . '/images/canola.jpg', $id ) );

		$videos = $this->videos( $this->graph( get_permalink( $id ) ) );

		$this->assertCount( 2, $videos );
		$this->assertSame( 'Video post', $videos[1]['name'] );
		$this->assertSame( 'A walk through the settings.', $videos[1]['description'] );
		$this->assertSame( 'https://player.vimeo.com/video/76979871', $videos[1]['embedUrl'] );
		$this->assertSame( get_the_post_thumbnail_url( $id, 'full' ), $videos[1]['thumbnailUrl'] );
	}

	public function test_vimeo_without_a_featured_image_gets_no_node(): void {
		$graph = $this->graph( get_permalink( $this->post( self::VIMEO ) ) );

		$this->assertSame( array(), $this->videos( $graph ) );
		foreach ( $graph as $node ) {
			$this->assertArrayNotHasKey( 'video', $node );
		}
	}

	public function test_page_links_videos_from_the_webpage(): void {
		$id        = $this->post( self::YOUTUBE, array( 'post_type' => 'page' ) );
		$permalink = get_permalink( $id );
		$graph     = $this->graph( $permalink );

		$this->assertSame(
			array( array( '@id' => trailingslashit( $permalink ) . '#video-1' ) ),
			$graph[ SWPS_Schema_Graph::webpage_id( $permalink ) ]['video']
		);
	}

	public function test_classic_content_url_on_its_own_line(): void {
		$graph = $this->graph( get_permalink( $this->post( "Watch this:\n\nhttps://youtu.be/dQw4w9WgXcQ\n\nThanks." ) ) );

		$videos = $this->videos( $graph );
		$this->assertCount( 1, $videos );
		$this->assertSame( 'https://www.youtube.com/embed/dQw4w9WgXcQ', $videos[0]['embedUrl'] );
	}

	public function test_noindexed_post_gets_no_video(): void {
		$id = $this->post( self::YOUTUBE );
		update_post_meta( $id, '_swps_robots', 'noindex, follow' );

		$this->assertSame( array(), $this->videos( $this->graph( get_permalink( $id ) ) ) );
	}

	public function test_protected_post_gets_no_video(): void {
		$id = $this->post( self::YOUTUBE, array( 'post_password' => 'secret' ) );

		$this->assertSame( array(), $this->videos( $this->graph( get_permalink( $id ) ) ) );
	}

	public function test_filter_can_change_or_drop_the_nodes(): void {
		$id   = $this->post( self::YOUTUBE );
		$seen = 0;
		add_filter(
			'swps_video_schema',
			function ( array $nodes, int $post_id ) use ( &$seen ): array {
				$seen              = $post_id;
				$nodes[0]['duration'] = 'PT3M33S';
				return $nodes;
			},
			10,
			2
		);
		$videos = $this->videos( $this->graph( get_permalink( $id ) ) );
		$this->assertSame( $id, $seen );
		$this->assertSame( 'PT3M33S', $videos[0]['duration'] );

		add_filter( 'swps_video_schema', '__return_empty_array', 20 );
		$graph = $this->graph( get_permalink( $id ) );
		$this->assertSame( array(), $this->videos( $graph ) );
		$this->assertArrayNotHasKey( 'video', $graph[ SWPS_Schema_Graph::article_id( get_permalink( $id ) ) ] );
	}

	public function test_post_without_video_is_unchanged(): void {
		$graph = $this->graph( get_permalink( $this->post( '<!-- wp:paragraph --><p>https://youtu.be/dQw4w9WgXcQ is linked inline.</p><!-- /wp:paragraph -->' ) ) );

		$this->assertSame( array(), $this->videos( $graph ) );
	}
}
