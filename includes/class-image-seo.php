<?php
/**
 * Image SEO — auto-alt, filename sanitization, lazy-loading enforcement,
 * and bulk fix for the existing Media Library.
 *
 * Auto-alt strategy (v1):
 *   - Heuristic mode (free): derives alt from the image filename + parent post
 *     title. Works offline, instant, no provider call.
 *   - AI mode (optional):    sends filename + parent context to the configured
 *     SWPS_AI_Provider for a one-line description. Falls back to heuristic on
 *     error or quota.
 *
 * Filenames are sanitized to lowercase-with-dashes on upload (preserves the
 * original via `_swps_orig_filename` post meta).
 *
 * @package StrataWP_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SWPS_Image_SEO {

	public const OPTION_KEY = 'swps_image_seo';

	public function __construct() {
		add_action( 'admin_menu', array( $this, 'register_menu' ), 20 );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'enqueue_assets' ) );

		$opts = $this->get();

		if ( ! empty( $opts['filename_sanitize'] ) ) {
			add_filter( 'sanitize_file_name', array( $this, 'filter_filename' ), 20, 2 );
		}

		if ( ! empty( $opts['auto_alt'] ) ) {
			add_action( 'add_attachment', array( $this, 'auto_alt_on_upload' ) );
			add_filter( 'wp_generate_attachment_metadata', array( $this, 'auto_alt_on_metadata' ), 10, 2 );
		}

		if ( ! empty( $opts['lazy_load'] ) ) {
			add_filter( 'the_content', array( $this, 'enforce_lazy_loading' ), 99 );
		}

		// Bulk fix AJAX.
		add_action( 'wp_ajax_swps_image_seo_scan', array( $this, 'ajax_scan' ) );
		add_action( 'wp_ajax_swps_image_seo_fix', array( $this, 'ajax_fix' ) );
	}

	public function register_menu(): void {
		add_submenu_page(
			'stratawp-seo',
			__( 'Image SEO', 'stratawp-seo' ),
			__( 'Image SEO', 'stratawp-seo' ),
			'manage_options',
			'swps-image-seo',
			array( $this, 'render_page' )
		);
	}

	public function render_page(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'Unauthorized.', 'stratawp-seo' ) );
		}
		require SWPS_PLUGIN_DIR . 'templates/image-seo-page.php';
	}

	public function enqueue_assets( string $hook ): void {
		if ( 'stratawp-seo_page_swps-image-seo' !== $hook ) {
			return;
		}
		wp_enqueue_style(
			'swps-page-image-seo',
			SWPS_PLUGIN_URL . 'admin/css/pages/image-seo.css',
			array( 'swps-tokens', 'swps-components', 'swps-templates' ),
			SWPS_VERSION
		);
		wp_enqueue_script(
			'swps-image-seo',
			SWPS_PLUGIN_URL . 'admin/js/image-seo.js',
			array( 'jquery' ),
			SWPS_VERSION,
			true
		);
		wp_localize_script(
			'swps-image-seo',
			'swpsImageSeo',
			array(
				'ajaxUrl' => admin_url( 'admin-ajax.php' ),
				'nonce'   => wp_create_nonce( 'swps_nonce' ),
				'i18n'    => array(
					'scanning'  => __( 'Scanning library...', 'stratawp-seo' ),
					'fixing'    => __( 'Generating alt text...', 'stratawp-seo' ),
					'done'      => __( 'Done.', 'stratawp-seo' ),
					'failed'    => __( 'Request failed.', 'stratawp-seo' ),
					/* translators: %d: number of images that got alt text (always 1). */
					'fixedOne'  => __( 'Fixed %d image.', 'stratawp-seo' ),
					/* translators: %d: number of images that got alt text. */
					'fixedMany' => __( 'Fixed %d images.', 'stratawp-seo' ),
					/* translators: %d: number of images that got no alt text. */
					'skipped'   => __( '%d could not be fixed: add their alt text by hand.', 'stratawp-seo' ),
				),
			)
		);
	}

	// ---------- Settings ----------

	public function register_settings(): void {
		register_setting(
			'swps_image_seo_group',
			self::OPTION_KEY,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => $this->defaults(),
			)
		);
	}

	public function defaults(): array {
		return array(
			'auto_alt'          => 1,
			'alt_mode'          => 'heuristic', // heuristic | ai
			'filename_sanitize' => 1,
			'lazy_load'         => 1,
		);
	}

	public function get(): array {
		$stored = get_option( self::OPTION_KEY, array() );
		return wp_parse_args( is_array( $stored ) ? $stored : array(), $this->defaults() );
	}

	public function sanitize( $input ): array {
		$clean = $this->defaults();
		if ( ! is_array( $input ) ) {
			return $clean;
		}
		$clean['auto_alt']          = empty( $input['auto_alt'] ) ? 0 : 1;
		$clean['filename_sanitize'] = empty( $input['filename_sanitize'] ) ? 0 : 1;
		$clean['lazy_load']         = empty( $input['lazy_load'] ) ? 0 : 1;
		$clean['alt_mode']          = ( isset( $input['alt_mode'] ) && 'ai' === $input['alt_mode'] ) ? 'ai' : 'heuristic';
		return $clean;
	}

	// ---------- Filename sanitization ----------

	/**
	 * Lowercase, dash-separated, strip device-camera prefixes (IMG_, DSC_, etc.).
	 * Keeps the existing WP-sanitized name as a base so we don't fight WP.
	 * Accented Latin letters are transliterated (Café becomes cafe). A name with
	 * no ASCII letters or digits left (Japanese, Cyrillic...) keeps the name
	 * WordPress sanitized instead of becoming "image".
	 */
	public function filter_filename( string $filename, string $original = '' ): string {
		$info = pathinfo( $filename );
		$name = $info['filename'] ?? $filename;
		$ext  = isset( $info['extension'] ) ? '.' . strtolower( $info['extension'] ) : '';

		$has_non_ascii = (bool) preg_match( '/[^\x00-\x7F]/', (string) $name );
		if ( $has_non_ascii && function_exists( 'remove_accents' ) ) {
			$name = remove_accents( (string) $name );
		}

		// Strip common camera-roll prefixes.
		$name = preg_replace( '/^(img|dsc|dscf|dscn|p\d{0,3}|photo|image|screenshot)[-_ ]+/i', '', (string) $name ) ?: $name;
		// Lowercase + dash-separate.
		$name = strtolower( $name );
		$name = preg_replace( '/[^a-z0-9]+/', '-', $name );
		$name = trim( (string) $name, '-' );
		if ( '' === $name ) {
			if ( $has_non_ascii ) {
				return $filename;
			}
			$name = 'image';
		}
		return $name . $ext;
	}

	// ---------- Auto-alt ----------

	/**
	 * Hooked on `add_attachment`. Runs only for images. Skips when alt is
	 * already set (e.g., user pasted alt during upload).
	 */
	public function auto_alt_on_upload( int $attachment_id ): void {
		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			return;
		}
		$existing = get_post_meta( $attachment_id, '_wp_attachment_image_alt', true );
		if ( ! empty( $existing ) ) {
			return;
		}
		$alt = $this->generate_alt_for( $attachment_id );
		if ( '' !== $alt ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt );
		}
	}

	/**
	 * Hooked on `wp_generate_attachment_metadata` — covers cases where
	 * `add_attachment` fired before metadata existed (some upload flows).
	 */
	public function auto_alt_on_metadata( $metadata, int $attachment_id ) {
		$this->auto_alt_on_upload( $attachment_id );
		return $metadata;
	}

	/**
	 * Build an alt string for a single attachment. Public so the bulk tool
	 * and CLI can reuse it.
	 */
	public function generate_alt_for( int $attachment_id ): string {
		$opts = $this->get();
		$mode = $opts['alt_mode'] ?? 'heuristic';

		$context = $this->context_for_attachment( $attachment_id );

		if ( 'ai' === $mode ) {
			$ai = $this->generate_alt_via_ai( $context );
			if ( '' !== $ai ) {
				return $ai;
			}
		}

		return $this->generate_alt_heuristic( $context );
	}

	/**
	 * Filename + parent-post context used by both alt strategies.
	 *
	 * @return array{filename:string, slug_words:string, parent_title:string, post_title:string}
	 */
	private function context_for_attachment( int $attachment_id ): array {
		$file = get_attached_file( $attachment_id );
		$base = $file ? basename( $file ) : '';
		$slug = $base ? pathinfo( $base, PATHINFO_FILENAME ) : '';

		$post = get_post( $attachment_id );

		$parent_id    = $post && $post->post_parent ? (int) $post->post_parent : 0;
		$parent_title = $parent_id ? get_the_title( $parent_id ) : '';

		$slug_words = trim( preg_replace( '/[^a-z0-9]+/i', ' ', $slug ) ?: '' );

		return array(
			'filename'     => $base,
			'slug_words'   => $slug_words,
			'parent_title' => (string) $parent_title,
			'post_title'   => (string) ( $post->post_title ?? '' ),
		);
	}

	/**
	 * Alt text from the attachment's own title or file name, without a model.
	 *
	 * @param array{filename:string, slug_words:string, parent_title:string, post_title:string} $ctx Attachment context.
	 */
	private function generate_alt_heuristic( array $ctx ): string {
		// Prefer what describes this image (its title, then its filename
		// words) so images in one post get different alts. The parent post's
		// title is the same for every image in the post, so it is only the
		// fallback for images named by a camera or the OS.
		$base = self::describe_image( $ctx['post_title'] );
		if ( '' === $base ) {
			$base = self::describe_image( $ctx['slug_words'] );
		}
		if ( '' === $base ) {
			$base = $ctx['parent_title'];
		}

		$base = trim( $base );
		if ( '' === $base ) {
			return '';
		}

		// Truncate at word boundary to ~120 chars (Google guidance: keep alts short + descriptive).
		if ( mb_strlen( $base ) > 120 ) {
			$base = mb_substr( $base, 0, 120 );
			$cut  = preg_replace( '/\s+\S*$/', '', $base );
			$base = ( is_string( $cut ) && '' !== $cut ) ? $cut : $base;
		}
		return $base;
	}

	/**
	 * Turn an attachment title or filename words into alt text, or return ''
	 * when the text names the file rather than what it shows (IMG_1234,
	 * image-2, a screenshot timestamp, digits only).
	 *
	 * @param string $text Attachment title or filename words.
	 */
	private static function describe_image( string $text ): string {
		$text = trim( $text );
		if ( '' !== $text && ! str_contains( $text, ' ' ) ) {
			$text = trim( (string) preg_replace( '/[-_]+/', ' ', $text ) );
		}
		if ( '' === $text || ! preg_match( '/\p{L}/u', $text ) || preg_match( '/^image\s?\d*$/i', $text ) ) {
			return '';
		}
		if ( class_exists( 'SWPS_Alt_Text_Quality' ) && SWPS_Alt_Text_Quality::looks_like_filename( $text ) ) {
			return '';
		}
		return mb_strtoupper( mb_substr( $text, 0, 1 ) ) . mb_substr( $text, 1 );
	}

	private function generate_alt_via_ai( array $ctx ): string {
		if ( ! function_exists( 'stratawp_seo' ) ) {
			return '';
		}
		$plugin = stratawp_seo();
		if ( ! isset( $plugin->api ) || ! ( $plugin->api instanceof SWPS_AI_Provider ) ) {
			return '';
		}

		$system = 'You write short, descriptive alt text for images on a WordPress site. '
				. 'Return ONE concise sentence (10-15 words max), no quotes, no trailing period if it is a noun phrase, '
				. 'no "image of", no "photo of", and no marketing fluff. Use only what the context gives you.';

		$user = sprintf(
			"Filename: %s\nFilename words: %s\nImage title: %s\nParent post title: %s\n\nWrite the alt text:",
			$ctx['filename'],
			$ctx['slug_words'],
			'' !== $ctx['post_title'] ? $ctx['post_title'] : '(none)',
			'' !== $ctx['parent_title'] ? $ctx['parent_title'] : '(none)'
		);

		$resp = $plugin->api->chat( $system, $user, 80 );
		if ( is_wp_error( $resp ) || ! is_string( $resp ) ) {
			return '';
		}
		$resp = trim( $resp );
		$resp = trim( $resp, "\"' \t\n\r" );
		// First line only.
		if ( false !== ( $nl = strpos( $resp, "\n" ) ) ) {
			$resp = substr( $resp, 0, $nl );
		}
		return $resp;
	}

	// ---------- Lazy loading ----------

	/**
	 * Belt-and-braces lazy-loading on rendered post content. WP core adds
	 * loading="lazy" automatically since 5.5 for content images, but only
	 * when `width`/`height` are present. This pass adds it to images that
	 * lack them. An image with both dimensions and no loading attribute is
	 * one core decided on: since 6.3 it keeps the first content images
	 * eager (wp_omit_loading_attr_threshold()) because they are likely
	 * above the fold, so it is left alone.
	 */
	public function enforce_lazy_loading( string $html ): string {
		if ( '' === trim( $html ) || false === stripos( $html, '<img' ) ) {
			return $html;
		}

		$out = preg_replace_callback(
			'/<img\b([^>]*)>/i',
			static function ( $m ) {
				$attrs = $m[1];
				if ( preg_match( '/\bloading\s*=/i', $attrs ) ) {
					return $m[0];
				}
				// Core marks the LCP candidate with fetchpriority="high" and
				// DELIBERATELY omits loading, so "no loading attribute" does not
				// mean "core forgot" — it means core opted out. Lazy-loading that
				// image defers the largest paint and regresses LCP, and the pair
				// fetchpriority="high" loading="lazy" is self-contradictory.
				if ( preg_match( '/\bfetchpriority\s*=\s*["\']?high/i', $attrs ) ) {
					return $m[0];
				}
				if ( preg_match( '/(?<![\w-])width\s*=/i', $attrs ) && preg_match( '/(?<![\w-])height\s*=/i', $attrs ) ) {
					return $m[0];
				}
				// Keep a self-closing slash at the end of the tag, not in front
				// of the added attributes.
				$close = '>';
				if ( preg_match( '#\s*/\s*$#', $attrs ) ) {
					$attrs = (string) preg_replace( '#\s*/\s*$#', '', $attrs );
					$close = ' />';
				}
				$added = ' loading="lazy"';
				// Core already adds decoding="async"; a second one is a parse error.
				if ( ! preg_match( '/(?<![\w-])decoding\s*=/i', $attrs ) ) {
					$added .= ' decoding="async"';
				}
				return '<img' . $attrs . $added . $close;
			},
			$html
		);
		return is_string( $out ) ? $out : $html;
	}

	// ---------- Bulk fix ----------

	/**
	 * Count attachments with missing alt text.
	 */
	public function get_missing_alt_count(): int {
		global $wpdb;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery
		$sql = "
            SELECT COUNT(p.ID)
            FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->postmeta} m
              ON m.post_id = p.ID AND m.meta_key = '_wp_attachment_image_alt'
            WHERE p.post_type = 'attachment'
              AND p.post_mime_type LIKE 'image/%'
              AND ( m.meta_value IS NULL OR m.meta_value = '' )
        ";
		return (int) $wpdb->get_var( $sql );
        // phpcs:enable
	}

	/**
	 * Get up to $limit attachment IDs missing alt text, newest first.
	 *
	 * @param int $limit  Most IDs to return.
	 * @param int $before Only IDs below this one; 0 for no limit.
	 * @return int[]
	 */
	public function get_missing_alt_ids( int $limit = 25, int $before = 0 ): array {
		global $wpdb;
		$limit  = max( 1, min( 100, $limit ) );
		$before = max( 0, $before );
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared
		$sql = $wpdb->prepare(
			"
            SELECT p.ID
            FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->postmeta} m
              ON m.post_id = p.ID AND m.meta_key = '_wp_attachment_image_alt'
            WHERE p.post_type = 'attachment'
              AND p.post_mime_type LIKE 'image/%%'
              AND ( m.meta_value IS NULL OR m.meta_value = '' )
              AND ( %d = 0 OR p.ID < %d )
            ORDER BY p.ID DESC
            LIMIT %d
            ",
			$before,
			$before,
			$limit
		);
		return array_map( 'intval', (array) $wpdb->get_col( $sql ) );
        // phpcs:enable
	}

	/**
	 * Fix one batch of images missing alt text, starting below $before.
	 *
	 * Images that get no alt text are counted as skipped and left behind:
	 * the caller passes `next` back as $before, so they are never refetched.
	 *
	 * @param int $batch  Most images to try.
	 * @param int $before Only images with a lower ID; 0 to start from the newest.
	 * @return array{fixed:int, skipped:int, attempted:int, next:int}
	 */
	public function fix_batch( int $batch, int $before = 0 ): array {
		$ids   = $this->get_missing_alt_ids( $batch, $before );
		$fixed = 0;
		foreach ( $ids as $id ) {
			$alt = $this->generate_alt_for( $id );
			if ( '' !== $alt ) {
				update_post_meta( $id, '_wp_attachment_image_alt', $alt );
				++$fixed;
			}
		}
		return array(
			'fixed'     => $fixed,
			'skipped'   => count( $ids ) - $fixed,
			'attempted' => count( $ids ),
			'next'      => $ids ? min( $ids ) : 0,
		);
	}

	public function ajax_scan(): void {
		check_ajax_referer( 'swps_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'stratawp-seo' ) ) );
		}
		global $wpdb;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery
		$total = (int) $wpdb->get_var(
			"
            SELECT COUNT(*) FROM {$wpdb->posts}
            WHERE post_type = 'attachment' AND post_mime_type LIKE 'image/%'
        "
		);
        // phpcs:enable
		wp_send_json_success(
			array(
				'total'   => $total,
				'missing' => $this->get_missing_alt_count(),
			)
		);
	}

	public function ajax_fix(): void {
		check_ajax_referer( 'swps_nonce', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'Insufficient permissions.', 'stratawp-seo' ) ) );
		}
		$batch  = isset( $_POST['batch'] ) ? max( 1, min( 50, (int) $_POST['batch'] ) ) : 20;
		$before = isset( $_POST['before'] ) ? max( 0, (int) $_POST['before'] ) : 0;

		$result              = $this->fix_batch( $batch, $before );
		$result['remaining'] = $this->get_missing_alt_count();
		wp_send_json_success( $result );
	}
}
