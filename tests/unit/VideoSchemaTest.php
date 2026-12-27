<?php
/**
 * Issue #340: finding embedded YouTube and Vimeo videos for VideoObject schema.
 *
 * Pure PHP; no WordPress loaded.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-video-schema.php';

class VideoSchemaTest extends TestCase {

	/**
	 * @dataProvider youtube_urls
	 */
	public function test_youtube_urls( string $url ): void {
		$video = SWPS_Video_Schema::parse_url( $url );

		$this->assertSame( 'youtube', $video['provider'] ?? null, $url );
		$this->assertSame( 'dQw4w9WgXcQ', $video['id'] );
	}

	public static function youtube_urls(): array {
		return array(
			'watch'          => array( 'https://www.youtube.com/watch?v=dQw4w9WgXcQ' ),
			'watch params'   => array( 'https://youtube.com/watch?feature=share&v=dQw4w9WgXcQ&t=42s' ),
			'watch entities' => array( 'https://www.youtube.com/watch?list=PL1&amp;v=dQw4w9WgXcQ' ),
			'mobile'         => array( 'https://m.youtube.com/watch?v=dQw4w9WgXcQ' ),
			'short link'     => array( 'https://youtu.be/dQw4w9WgXcQ?si=abc' ),
			'shorts'         => array( 'https://www.youtube.com/shorts/dQw4w9WgXcQ' ),
			'live'           => array( 'https://www.youtube.com/live/dQw4w9WgXcQ' ),
			'embed'          => array( 'https://www.youtube.com/embed/dQw4w9WgXcQ?rel=0' ),
			'nocookie'       => array( 'https://www.youtube-nocookie.com/embed/dQw4w9WgXcQ' ),
			'http'           => array( 'http://youtube.com/watch?v=dQw4w9WgXcQ' ),
		);
	}

	/**
	 * @dataProvider vimeo_urls
	 */
	public function test_vimeo_urls( string $url, string $hash ): void {
		$video = SWPS_Video_Schema::parse_url( $url );

		$this->assertSame( 'vimeo', $video['provider'] ?? null, $url );
		$this->assertSame( '76979871', $video['id'] );
		$this->assertSame( $hash, $video['hash'] );
	}

	public static function vimeo_urls(): array {
		return array(
			'plain'         => array( 'https://vimeo.com/76979871', '' ),
			'www'           => array( 'https://www.vimeo.com/76979871/', '' ),
			'channel'       => array( 'https://vimeo.com/channels/staffpicks/76979871', '' ),
			'group'         => array( 'https://vimeo.com/groups/shortfilms/videos/76979871', '' ),
			'unlisted'      => array( 'https://vimeo.com/76979871/8272103f6e', '8272103f6e' ),
			'showcase'      => array( 'https://vimeo.com/showcase/11290000/video/76979871', '' ),
			'album'         => array( 'https://vimeo.com/album/2222/video/76979871', '' ),
			'showcase hash' => array( 'https://vimeo.com/showcase/11290000/video/76979871/8272103f6e', '8272103f6e' ),
			'player'        => array( 'https://player.vimeo.com/video/76979871', '' ),
			'player h'      => array( 'https://player.vimeo.com/video/76979871?h=8272103f6e&badge=0', '8272103f6e' ),
		);
	}

	/**
	 * @dataProvider not_videos
	 */
	public function test_not_videos( string $url ): void {
		$this->assertNull( SWPS_Video_Schema::parse_url( $url ), $url );
	}

	public static function not_videos(): array {
		return array(
			'other site'        => array( 'https://example.com/watch?v=dQw4w9WgXcQ' ),
			'lookalike host'    => array( 'https://notyoutube.com/watch?v=dQw4w9WgXcQ' ),
			'channel page'      => array( 'https://www.youtube.com/@somechannel' ),
			'short id'          => array( 'https://youtu.be/abc' ),
			'no id'             => array( 'https://www.youtube.com/watch' ),
			'vimeo profile'     => array( 'https://vimeo.com/someone' ),
			'vimeo showcase'    => array( 'https://vimeo.com/showcase/11290000' ),
			'vimeo album'       => array( 'https://vimeo.com/album/2222' ),
			'vimeo event'       => array( 'https://vimeo.com/event/4455667' ),
			'vimeo event embed' => array( 'https://vimeo.com/event/4455667/embed' ),
			'not a url'         => array( 'youtube.com/watch?v=dQw4w9WgXcQ' ),
			'javascript'        => array( 'javascript:alert(1)' ),
		);
	}

	public function test_embed_and_thumbnail_urls(): void {
		$youtube = SWPS_Video_Schema::parse_url( 'https://youtu.be/dQw4w9WgXcQ' );
		$this->assertSame( 'https://www.youtube.com/embed/dQw4w9WgXcQ', SWPS_Video_Schema::embed_url( $youtube ) );
		$this->assertSame( 'https://i.ytimg.com/vi/dQw4w9WgXcQ/hqdefault.jpg', SWPS_Video_Schema::thumbnail_url( $youtube ) );

		$vimeo = SWPS_Video_Schema::parse_url( 'https://vimeo.com/76979871' );
		$this->assertSame( 'https://player.vimeo.com/video/76979871', SWPS_Video_Schema::embed_url( $vimeo ) );
		$this->assertSame( '', SWPS_Video_Schema::thumbnail_url( $vimeo ) );

		$unlisted = SWPS_Video_Schema::parse_url( 'https://vimeo.com/76979871/8272103f6e' );
		$this->assertSame( 'https://player.vimeo.com/video/76979871?h=8272103f6e', SWPS_Video_Schema::embed_url( $unlisted ) );
	}

	private function embed( string $url, string $slug, string $caption = '' ): array {
		$figcaption = '' !== $caption ? '<figcaption class="wp-element-caption">' . $caption . '</figcaption>' : '';
		return array(
			'blockName'   => 'core/embed',
			'attrs'       => array(
				'url'              => $url,
				'providerNameSlug' => $slug,
			),
			'innerBlocks' => array(),
			'innerHTML'   => '<figure class="wp-block-embed"><div class="wp-block-embed__wrapper">' . $url . '</div>' . $figcaption . '</figure>',
		);
	}

	public function test_finds_embed_blocks_in_order_with_captions(): void {
		$blocks = array(
			$this->embed( 'https://vimeo.com/76979871', 'vimeo' ),
			array(
				'blockName'   => 'core/paragraph',
				'attrs'       => array(),
				'innerBlocks' => array(),
				'innerHTML'   => '<p>Text</p>',
			),
			$this->embed( 'https://youtu.be/dQw4w9WgXcQ', 'youtube', 'How to <strong>tune</strong> &amp; test' ),
		);

		$videos = SWPS_Video_Schema::find_videos( $blocks );

		$this->assertCount( 2, $videos );
		$this->assertSame( 'vimeo', $videos[0]['provider'] );
		$this->assertSame( '', $videos[0]['caption'] );
		$this->assertSame( 'dQw4w9WgXcQ', $videos[1]['id'] );
		$this->assertSame( 'How to tune & test', $videos[1]['caption'] );
	}

	public function test_finds_nested_embeds_and_old_block_names(): void {
		$blocks = array(
			array(
				'blockName'   => 'core/group',
				'attrs'       => array(),
				'innerHTML'   => '<div></div>',
				'innerBlocks' => array(
					array(
						'blockName'   => 'core/column',
						'attrs'       => array(),
						'innerHTML'   => '',
						'innerBlocks' => array( $this->embed( 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'youtube' ) ),
					),
				),
			),
			array(
				'blockName'   => 'core-embed/vimeo',
				'attrs'       => array(),
				'innerBlocks' => array(),
				'innerHTML'   => '<figure><div class="wp-block-embed__wrapper">https://vimeo.com/76979871</div></figure>',
			),
		);

		$videos = SWPS_Video_Schema::find_videos( $blocks );

		$this->assertSame( array( 'youtube', 'vimeo' ), array_column( $videos, 'provider' ) );
	}

	public function test_ignores_other_embeds_and_repeats(): void {
		$blocks = array(
			$this->embed( 'https://twitter.com/x/status/1', 'twitter' ),
			$this->embed( 'https://youtu.be/dQw4w9WgXcQ', 'youtube' ),
			$this->embed( 'https://www.youtube.com/watch?v=dQw4w9WgXcQ', 'youtube' ),
		);

		$this->assertCount( 1, SWPS_Video_Schema::find_videos( $blocks ) );
	}

	public function test_stops_at_the_limit(): void {
		$blocks = array();
		foreach ( array( 'aaaaaaaaaaa', 'bbbbbbbbbbb', 'ccccccccccc', 'ddddddddddd' ) as $id ) {
			$blocks[] = $this->embed( 'https://youtu.be/' . $id, 'youtube' );
		}

		$videos = SWPS_Video_Schema::find_videos( $blocks );

		$this->assertCount( SWPS_Video_Schema::MAX_VIDEOS, $videos );
		$this->assertSame( 'aaaaaaaaaaa', $videos[0]['id'] );
	}

	public function test_classic_content_standalone_urls_only(): void {
		$html = "Intro text https://youtu.be/aaaaaaaaaaa inline is not embedded.\n\n"
			. "https://www.youtube.com/watch?v=bbbbbbbbbbb\n\n"
			. "<p>https://vimeo.com/76979871</p>\n"
			. '<p>See <a href="https://youtu.be/ccccccccccc">this</a></p>';
		$blocks = array(
			array(
				'blockName'   => null,
				'attrs'       => array(),
				'innerBlocks' => array(),
				'innerHTML'   => $html,
			),
		);

		$videos = SWPS_Video_Schema::find_videos( $blocks );

		$this->assertSame( array( 'bbbbbbbbbbb', '76979871' ), array_column( $videos, 'id' ) );
	}
}
