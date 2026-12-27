<?php
/**
 * VideoObject schema helpers: find the YouTube and Vimeo videos embedded in
 * a post and describe each one for the schema @graph.
 *
 * Pure PHP. find_videos() works on the array parse_blocks() returns, so the
 * unit suite can test it without WordPress. SWPS_Schema adds the nodes.
 *
 * @package StrataWP_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Detects embedded videos and builds their provider URLs.
 */
class SWPS_Video_Schema {

	/**
	 * Most videos described per page.
	 */
	public const MAX_VIDEOS = 3;

	/**
	 * Identify a YouTube or Vimeo video from a URL.
	 *
	 * Accepts youtube.com watch, shorts, live and embed URLs, youtu.be and
	 * youtube-nocookie.com, vimeo.com/<id> (with channel, group, showcase or
	 * album paths, and the hash of an unlisted video) and
	 * player.vimeo.com/video/<id>. Showcase and album pages without a video,
	 * and live events, are not videos.
	 *
	 * @param string $url Video URL.
	 * @return array{provider:string,id:string,hash:string}|null Null when the URL is not a video.
	 */
	public static function parse_url( string $url ): ?array {
		$url = trim( html_entity_decode( $url, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
		if ( ! preg_match( '#^https?://#i', $url ) ) {
			return null;
		}

		$parts = wp_parse_url( $url );
		if ( ! is_array( $parts ) || empty( $parts['host'] ) ) {
			return null;
		}

		$host = strtolower( (string) preg_replace( '/^(www|m)\./i', '', $parts['host'] ) );
		$path = (string) ( $parts['path'] ?? '' );

		$youtube_id = '';
		if ( 'youtu.be' === $host ) {
			$youtube_id = (string) strtok( ltrim( $path, '/' ), '/' );
		} elseif ( in_array( $host, array( 'youtube.com', 'youtube-nocookie.com' ), true ) ) {
			if ( preg_match( '#^/(?:embed|shorts|live|v)/([^/?]+)#', $path, $m ) ) {
				$youtube_id = $m[1];
			} elseif ( '/watch' === rtrim( $path, '/' ) ) {
				parse_str( (string) ( $parts['query'] ?? '' ), $query );
				$youtube_id = is_string( $query['v'] ?? null ) ? $query['v'] : '';
			}
		}
		if ( '' !== $youtube_id ) {
			return preg_match( '/^[A-Za-z0-9_-]{11}$/', $youtube_id )
				? array(
					'provider' => 'youtube',
					'id'       => $youtube_id,
					'hash'     => '',
				)
				: null;
		}

		if ( 'player.vimeo.com' === $host && preg_match( '#^/video/(\d+)/?$#', $path, $m ) ) {
			parse_str( (string) ( $parts['query'] ?? '' ), $query );
			$hash = is_string( $query['h'] ?? null ) ? $query['h'] : '';
			return array(
				'provider' => 'vimeo',
				'id'       => $m[1],
				'hash'     => preg_match( '/^[A-Za-z0-9]+$/', $hash ) ? $hash : '',
			);
		}

		if ( 'vimeo.com' === $host ) {
			$segments = array_values( array_filter( explode( '/', $path ), static fn( string $segment ): bool => '' !== $segment ) );

			// Showcase and album links carry their own number before the video's.
			foreach ( $segments as $i => $segment ) {
				$next = $segments[ $i + 1 ] ?? '';
				if ( in_array( strtolower( $segment ), array( 'video', 'videos' ), true ) && ctype_digit( $next ) ) {
					$after = $segments[ $i + 2 ] ?? '';
					return array(
						'provider' => 'vimeo',
						'id'       => $next,
						'hash'     => preg_match( '/^[A-Za-z0-9]{6,}$/', $after ) && ! ctype_digit( $after ) ? $after : '',
					);
				}
			}

			// A showcase or album page lists videos, and an event plays from its own player.
			if ( in_array( strtolower( $segments[0] ?? '' ), array( 'showcase', 'album', 'event' ), true ) ) {
				return null;
			}

			foreach ( $segments as $i => $segment ) {
				if ( ! ctype_digit( $segment ) ) {
					continue;
				}
				$next = $segments[ $i + 1 ] ?? '';
				return array(
					'provider' => 'vimeo',
					'id'       => $segment,
					'hash'     => preg_match( '/^[A-Za-z0-9]{6,}$/', $next ) && ! ctype_digit( $next ) ? $next : '',
				);
			}
		}

		return null;
	}

	/**
	 * The videos embedded in a post, in page order, without repeats.
	 *
	 * Reads embed blocks at any depth (core/embed and the older
	 * core-embed/youtube and core-embed/vimeo names), and in classic content
	 * a URL alone on its line or alone in a paragraph, which WordPress
	 * turns into an embed.
	 *
	 * @param array $blocks Blocks from parse_blocks().
	 * @param int   $limit  Most videos to return.
	 * @return array<int,array{provider:string,id:string,hash:string,caption:string}>
	 */
	public static function find_videos( array $blocks, int $limit = self::MAX_VIDEOS ): array {
		$found = array();
		self::collect( $blocks, $found, $limit );
		return array_values( $found );
	}

	/**
	 * Walk blocks depth-first, adding videos to $found until $limit.
	 *
	 * @param array $blocks Blocks.
	 * @param array $found  Videos found so far, keyed provider:id.
	 * @param int   $limit  Most videos to collect.
	 */
	private static function collect( array $blocks, array &$found, int $limit ): void {
		foreach ( $blocks as $block ) {
			if ( count( $found ) >= $limit ) {
				return;
			}
			if ( ! is_array( $block ) ) {
				continue;
			}

			$name = $block['blockName'] ?? null;
			$html = (string) ( $block['innerHTML'] ?? '' );

			if ( 'core/embed' === $name || 'core-embed/youtube' === $name || 'core-embed/vimeo' === $name ) {
				$url = (string) ( $block['attrs']['url'] ?? '' );
				if ( '' === $url && preg_match( '#https?://[^\s<>"]+#', $html, $m ) ) {
					$url = $m[0];
				}
				$video = self::parse_url( $url );
				if ( $video ) {
					self::add( $found, $video, self::caption( $html ) );
				}
			} elseif ( null === $name || 'core/freeform' === $name ) {
				foreach ( self::standalone_urls( $html ) as $url ) {
					if ( count( $found ) >= $limit ) {
						return;
					}
					$video = self::parse_url( $url );
					if ( $video ) {
						self::add( $found, $video, '' );
					}
				}
			}

			if ( ! empty( $block['innerBlocks'] ) && is_array( $block['innerBlocks'] ) ) {
				self::collect( $block['innerBlocks'], $found, $limit );
			}
		}
	}

	/**
	 * Add a video unless it is already listed.
	 *
	 * @param array  $found   Videos found so far.
	 * @param array  $video   Parsed video.
	 * @param string $caption Caption text.
	 */
	private static function add( array &$found, array $video, string $caption ): void {
		$key = $video['provider'] . ':' . $video['id'];
		if ( ! isset( $found[ $key ] ) ) {
			$found[ $key ] = $video + array( 'caption' => $caption );
		}
	}

	/**
	 * URLs WordPress auto-embeds in classic content: alone on a line, or alone
	 * in a paragraph, in the order they appear.
	 *
	 * @param string $html Classic content.
	 * @return string[]
	 */
	public static function standalone_urls( string $html ): array {
		$pattern = '#(?:^[ \t]*(https?://[^\s<>"]+)[ \t]*$)|(?:<p(?:\s[^>]*)?>\s*(https?://[^\s<>"]+)\s*</p>)#im';
		if ( ! preg_match_all( $pattern, $html, $matches, PREG_SET_ORDER ) ) {
			return array();
		}
		$urls = array();
		foreach ( $matches as $match ) {
			$urls[] = '' !== ( $match[1] ?? '' ) ? $match[1] : (string) ( $match[2] ?? '' );
		}
		return $urls;
	}

	/**
	 * Plain-text caption of an embed block, or '' when it has none.
	 *
	 * @param string $html Block HTML.
	 */
	private static function caption( string $html ): string {
		if ( ! preg_match( '#<figcaption[^>]*>(.*?)</figcaption>#is', $html, $m ) ) {
			return '';
		}
		$text = html_entity_decode( wp_strip_all_tags( $m[1] ), ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * The provider's player URL for a video.
	 *
	 * @param array $video Parsed video.
	 */
	public static function embed_url( array $video ): string {
		if ( 'youtube' === $video['provider'] ) {
			return 'https://www.youtube.com/embed/' . $video['id'];
		}
		$url = 'https://player.vimeo.com/video/' . $video['id'];
		return '' !== ( $video['hash'] ?? '' ) ? $url . '?h=' . $video['hash'] : $url;
	}

	/**
	 * The provider's thumbnail URL, or '' when it cannot be built without a
	 * request to the provider (Vimeo).
	 *
	 * @param array $video Parsed video.
	 */
	public static function thumbnail_url( array $video ): string {
		return 'youtube' === $video['provider']
			? 'https://i.ytimg.com/vi/' . $video['id'] . '/hqdefault.jpg'
			: '';
	}
}
