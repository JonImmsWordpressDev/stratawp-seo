<?php
/**
 * AI Crawler support — robots.txt allowlist + dynamic llms.txt.
 *
 * @package StrataWP_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SWPS_AI_Bots {

	/**
	 * Search-engine crawler user agents.  Tracked for analytics ONLY.
	 *
	 * IMPORTANT: SEARCH_BOTS must NEVER appear in robots.txt or llms.txt output.
	 * get_blocked_bots(), get_allowed_bots(), and filter_robots_txt() only iterate
	 * KNOWN_BOTS — this const is intentionally separate to enforce that invariant.
	 *
	 * The key is the bot_key stored in analytics tables.
	 * The value is the substring matched in the User-Agent header.
	 */
	public const SEARCH_BOTS = array(
		'googlebot_image' => 'Googlebot-Image',
		'googlebot'       => 'Googlebot',
		'bingbot'         => 'bingbot',
		'applebot'        => 'Applebot',
		'yandexbot'       => 'YandexBot',
		'duckduckbot'     => 'DuckDuckBot',
	);

	/**
	 * Known AI crawler user agents. The key is what gets stored in the option;
	 * the value is the User-agent token written to robots.txt.
	 */
	public const KNOWN_BOTS = array(
		'gptbot'             => 'GPTBot',
		'oai_searchbot'      => 'OAI-SearchBot',
		'chatgpt_user'       => 'ChatGPT-User',
		'claudebot'          => 'ClaudeBot',
		'claude_web'         => 'Claude-Web',
		'anthropic_ai'       => 'anthropic-ai',
		'perplexitybot'      => 'PerplexityBot',
		'perplexity_user'    => 'Perplexity-User',
		'google_extended'    => 'Google-Extended',
		'applebot_extended'  => 'Applebot-Extended',
		'ccbot'              => 'CCBot',
		'meta_externalagent' => 'Meta-ExternalAgent',
		'bytespider'         => 'Bytespider',
		'amazonbot'          => 'Amazonbot',
		'duckassistbot'      => 'DuckAssistBot',
	);

	public function __construct() {
		add_filter( 'robots_txt', array( $this, 'filter_robots_txt' ), 100, 2 );
		add_action( 'init', array( $this, 'maybe_serve_llms_txt' ), 1 );
		add_action( 'wp_head', array( $this, 'output_llms_discovery_link' ), 5 );
	}

	/**
	 * Return the canonical AI bot list. Filter `swps_ai_bots_known` lets third
	 * parties add custom AI crawlers (custom keys → UA tokens).
	 *
	 * NOTE: Does NOT include SEARCH_BOTS — robots.txt/llms.txt paths only call
	 * this method, so search-engine bots are never written to those files.
	 *
	 * @return array<string, string> Map of bot key → User-agent token.
	 */
	public static function get_bots(): array {
		return (array) apply_filters( 'swps_ai_bots_known', self::KNOWN_BOTS );
	}

	/**
	 * Return the search-bot list (analytics-only, never written to robots.txt).
	 *
	 * @return array<string, string> Map of bot key → User-agent substring.
	 */
	public static function get_search_bots(): array {
		return self::SEARCH_BOTS;
	}

	/**
	 * Append AI bot rules to robots.txt.
	 *
	 * Allowed bots get no group of their own: a crawler obeys only the most
	 * specific group matching it (RFC 9309), so an `Allow: /` group would lift
	 * every `User-agent: *` rule for that bot. They are listed in a comment and
	 * follow the `*` rules like any other crawler. Blocked bots get `Disallow: /`.
	 *
	 * @param string          $output robots.txt body built so far.
	 * @param bool|int|string $public Whether the site is public (blog_public).
	 * @return string
	 */
	public function filter_robots_txt( string $output, $public ): string {
		if ( ! $public ) {
			return $output;
		}

		$allowed = $this->get_allowed_bots();
		$blocked = $this->get_blocked_bots();

		if ( empty( $allowed ) && empty( $blocked ) ) {
			return $output;
		}

		$lines = array( '', '# AI crawlers — managed by StrataWP SEO' );

		if ( ! empty( $allowed ) ) {
			$lines[] = '# Allowed, following the User-agent: * rules: ' . implode( ', ', $allowed );
		}

		foreach ( $blocked as $token ) {
			$lines[] = '';
			$lines[] = 'User-agent: ' . $token;
			$lines[] = 'Disallow: /';
		}

		return $output . implode( "\n", $lines ) . "\n";
	}

	/**
	 * Get the list of bot user-agent tokens the user has allowed.
	 */
	private function get_allowed_bots(): array {
		$stored = get_option( 'swps_ai_bots_allowed', null );

		// Default: allow every known bot if the option has never been saved.
		if ( null === $stored ) {
			return array_values( self::KNOWN_BOTS );
		}

		$stored = is_array( $stored ) ? $stored : array();
		$tokens = array();
		foreach ( $stored as $key ) {
			if ( isset( self::KNOWN_BOTS[ $key ] ) ) {
				$tokens[] = self::KNOWN_BOTS[ $key ];
			}
		}
		return $tokens;
	}

	/**
	 * Get the list of bot tokens explicitly blocked (known bots not in the allow list).
	 * Only emits a Disallow when the user has saved the option (otherwise default = allow all).
	 */
	private function get_blocked_bots(): array {
		$stored = get_option( 'swps_ai_bots_allowed', null );
		if ( null === $stored ) {
			return array();
		}
		$stored  = is_array( $stored ) ? $stored : array();
		$blocked = array();
		foreach ( self::KNOWN_BOTS as $key => $token ) {
			if ( ! in_array( $key, $stored, true ) ) {
				$blocked[] = $token;
			}
		}
		return $blocked;
	}

	/**
	 * Intercept requests for llms.txt and llms-full.txt under the home path and serve the generated file.
	 */
	public function maybe_serve_llms_txt(): void {
		// Not offered to crawlers while the site discourages search engines.
		if ( ! get_option( 'swps_llms_txt_enabled', 1 ) || ! SWPS_Sitemap_Manager::is_site_public() ) {
			return;
		}

		// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- only compared with the two llms file paths by llms_file_for_path(), never output or stored.
		$uri       = isset( $_SERVER['REQUEST_URI'] ) ? (string) wp_parse_url( wp_unslash( $_SERVER['REQUEST_URI'] ), PHP_URL_PATH ) : '';
		$home_path = (string) wp_parse_url( home_url(), PHP_URL_PATH );
		$file      = self::llms_file_for_path( $uri, $home_path );
		if ( '' === $file ) {
			return;
		}

		nocache_headers();
		header( 'Content-Type: text/markdown; charset=utf-8' );
		header( 'X-Robots-Tag: noindex' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain-text markdown body served as text/markdown, not HTML.
		echo 'llms-full.txt' === $file ? $this->generate_llms_full_txt() : $this->generate_llms_txt();
		exit;
	}

	/**
	 * Which llms file a request path asks for, relative to the site's home path.
	 *
	 * @param string $path      Request path, e.g. '/llms.txt' or '/blog/llms-full.txt'.
	 * @param string $home_path Path of home_url() ('' or '/' on a root install, '/blog' on a subdirectory one).
	 * @return string 'llms.txt', 'llms-full.txt', or '' when the path is neither.
	 */
	public static function llms_file_for_path( string $path, string $home_path = '' ): string {
		$base = rtrim( $home_path, '/' ) . '/';
		foreach ( array( 'llms.txt', 'llms-full.txt' ) as $file ) {
			if ( $base . $file === $path ) {
				return $file;
			}
		}
		return '';
	}

	/**
	 * Output the llms.txt discovery <link> in <head> so AI clients can find it.
	 */
	public function output_llms_discovery_link(): void {
		if ( ! get_option( 'swps_llms_txt_enabled', 1 ) ) {
			return;
		}
		printf(
			'<link rel="alternate" type="text/plain" title="llms.txt" href="%s" />' . "\n",
			esc_url( home_url( '/llms.txt' ) )
		);
	}

	/**
	 * Build the llms.txt content from site options + recent published posts.
	 */
	public function generate_llms_txt(): string {
		$site_name = self::plain( get_bloginfo( 'name' ) );
		$home      = home_url( '/' );
		$tagline   = self::plain( get_bloginfo( 'description' ) );

		// Prefer the plugin's Site Description over the WP tagline if set.
		$description = (string) get_option( 'swps_site_description', '' );
		$description = self::plain( $description );
		if ( '' === $description ) {
			$description = $tagline;
		}
		$description = $this->collapse_whitespace( $description );

		$out  = "# {$site_name}\n\n";
		$out .= '> ' . $description . "\n\n";
		$out .= "Site: {$home}\n";

		$sitemap_url = $this->detect_sitemap_url();
		if ( $sitemap_url ) {
			$out .= "Sitemap: {$sitemap_url}\n";
		}
		$out .= "\n";

		// Posts.
		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => (int) apply_filters( 'swps_llms_txt_post_limit', 100 ),
				'orderby'        => 'date',
				'order'          => 'DESC',
			)
		);

		$posts = array_filter( $posts, array( $this, 'is_listable' ) );

		if ( ! empty( $posts ) ) {
			$out .= "## Posts\n";
			foreach ( $posts as $post ) {
				$out .= $this->format_entry( $post );
			}
			$out .= "\n";
		}

		// Pages (top-level only, exclude home).
		$pages    = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => 25,
				'post_parent'    => 0,
				'orderby'        => 'menu_order title',
				'order'          => 'ASC',
			)
		);
		$front_id = (int) get_option( 'page_on_front' );
		$pages    = array_filter(
			$pages,
			fn( $p ) => (int) $p->ID !== $front_id && $this->is_listable( $p )
		);

		if ( ! empty( $pages ) ) {
			$out .= "## Pages\n";
			foreach ( $pages as $page ) {
				$out .= $this->format_entry( $page );
			}
			$out .= "\n";
		}

		// Categories.
		$cats = get_categories(
			array(
				'hide_empty' => true,
				'number'     => 20,
				'orderby'    => 'count',
				'order'      => 'DESC',
			)
		);
		$cats = array_filter(
			$cats,
			static fn( $cat ) => SWPS_Sitemap_Manager::is_term_indexable( (int) $cat->term_id, 'category' )
		);
		if ( ! empty( $cats ) ) {
			$out .= "## Categories\n";
			foreach ( $cats as $cat ) {
				$name = $this->collapse_whitespace( self::plain( $cat->name ) );
				$url  = get_category_link( $cat->term_id );
				$out .= "- [{$name}]({$url})\n";
			}
			$out .= "\n";
		}

		return apply_filters( 'swps_llms_txt_content', $out );
	}

	/**
	 * Build llms-full.txt: the llms.txt index followed by the full plain-text body
	 * of the front page, top-level pages, and recent posts. Used by AI systems
	 * (e.g. Perplexity) that prefer full prose over crawling each page.
	 * Password-protected posts and pages are left out: their body is hidden.
	 * So is anything the sitemap leaves out (noindex, sitemap-excluded, or
	 * canonicalized to another URL).
	 */
	public function generate_llms_full_txt(): string {
		$out  = $this->generate_llms_txt();
		$out .= "\n# Full content\n\n";

		$ids      = array();
		$front_id = (int) get_option( 'page_on_front' );
		if ( $front_id ) {
			$ids[] = $front_id;
		}

		$pages = get_posts(
			array(
				'post_type'      => 'page',
				'post_status'    => 'publish',
				'posts_per_page' => 25,
				'post_parent'    => 0,
				'orderby'        => 'menu_order title',
				'order'          => 'ASC',
				'fields'         => 'ids',
			)
		);
		$posts = get_posts(
			array(
				'post_type'      => 'post',
				'post_status'    => 'publish',
				'posts_per_page' => (int) apply_filters( 'swps_llms_full_txt_post_limit', 25 ),
				'orderby'        => 'date',
				'order'          => 'DESC',
				'fields'         => 'ids',
			)
		);

		$all_ids = array_unique(
			array_merge( $ids, array_map( 'intval', $pages ), array_map( 'intval', $posts ) )
		);

		foreach ( $all_ids as $id ) {
			$post = get_post( $id );
			if ( ! $post || SWPS_Hooks::is_protected( $post ) || ! SWPS_Sitemap_Manager::is_post_indexable( $post ) ) {
				continue;
			}
			$title = $this->collapse_whitespace( self::plain( get_the_title( $post ) ) );
			$url   = get_permalink( $post );
			$body  = wp_strip_all_tags( strip_shortcodes( do_blocks( (string) $post->post_content ) ) );
			$body  = trim( (string) preg_replace( "/\n{3,}/", "\n\n", (string) $body ) );
			$out  .= "## {$title}\n{$url}\n\n{$body}\n\n";
		}

		return apply_filters( 'swps_llms_full_txt_content', $out );
	}

	/**
	 * Whether llms.txt may list a post or page: the sitemap's rules, except that
	 * password-protected posts are still listed by title (#224).
	 *
	 * @param WP_Post $post Post or page.
	 */
	private function is_listable( WP_Post $post ): bool {
		if ( '' !== (string) $post->post_password ) {
			$post                = clone $post;
			$post->post_password = '';
		}
		return SWPS_Sitemap_Manager::is_post_indexable( $post );
	}

	/**
	 * Format one post/page entry as a markdown bullet with a one-line summary.
	 */
	private function format_entry( WP_Post $post ): string {
		$title   = $this->collapse_whitespace( self::plain( get_the_title( $post ) ) );
		$url     = get_permalink( $post );
		$summary = $this->build_summary( $post );

		if ( '' !== $summary ) {
			return "- [{$title}]({$url}): {$summary}\n";
		}
		return "- [{$title}]({$url})\n";
	}

	/**
	 * Build a one-line summary from (in order): plugin meta description, post excerpt,
	 * trimmed first paragraph of the content. A password-protected post uses only
	 * the stored descriptions, never its excerpt or body.
	 */
	private function build_summary( WP_Post $post ): string {
		$candidates = array(
			(string) get_post_meta( $post->ID, '_swps_meta_description', true ),
			(string) get_post_meta( $post->ID, '_yoast_wpseo_metadesc', true ),
			(string) get_post_meta( $post->ID, 'rank_math_description', true ),
		);
		if ( ! SWPS_Hooks::is_protected( $post ) ) {
			$candidates[] = (string) $post->post_excerpt;
			$candidates[] = wp_strip_all_tags( strip_shortcodes( (string) $post->post_content ) );
		}

		foreach ( $candidates as $candidate ) {
			$candidate = $this->collapse_whitespace( wp_strip_all_tags( $candidate ) );
			if ( '' !== $candidate ) {
				return self::trim_to_length( $candidate, 200 );
			}
		}

		return '';
	}

	/**
	 * Strip tags and decode HTML entities. WordPress returns the site name,
	 * tagline, titles and term names entity-encoded (&amp;, &#8217;), and
	 * llms.txt is plain text, so the entities would be read literally.
	 *
	 * @param mixed $text Raw text.
	 */
	private static function plain( $text ): string {
		return trim( html_entity_decode( wp_strip_all_tags( (string) $text ), ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	private function collapse_whitespace( string $s ): string {
		$s = preg_replace( '/\s+/', ' ', $s );
		return trim( $s );
	}

	/**
	 * Shorten a summary to at most $max characters, back to the last sentence
	 * or word break. Offsets are counted in characters, not bytes, so accented
	 * and non-Latin text is cut at the right place (#290).
	 *
	 * @param string $s   Summary text.
	 * @param int    $max Maximum length in characters.
	 */
	public static function trim_to_length( string $s, int $max ): string {
		if ( mb_strlen( $s ) <= $max ) {
			return $s;
		}
		$cut = mb_substr( $s, 0, $max );
		// Trim back to the last sentence/word boundary.
		$last_period = mb_strrpos( $cut, '. ' );
		if ( false !== $last_period && $last_period > $max * 0.6 ) {
			return rtrim( mb_substr( $cut, 0, $last_period + 1 ) );
		}
		$last_space = mb_strrpos( $cut, ' ' );
		if ( false !== $last_space ) {
			$cut = mb_substr( $cut, 0, $last_space );
		}
		return rtrim( $cut, ' ,;:' ) . '…';
	}

	/**
	 * The canonical, provider-aware sitemap URL. Delegates to
	 * SWPS_Sitemap_Manager so robots.txt and llms.txt stay in lock-step (#48).
	 */
	private function detect_sitemap_url(): ?string {
		return SWPS_Sitemap_Manager::get_sitemap_url();
	}
}
