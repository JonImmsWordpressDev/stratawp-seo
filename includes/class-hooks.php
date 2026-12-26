<?php
/**
 * WordPress hooks (filters and actions) for extensibility.
 *
 * AEO Optimize filters. These are applied inside the AEO classes rather
 * than through this class; this block is the central reference.
 *
 *   - swps_aeo_subscores   ( array $subscores, array $ctx )                 Per-dimension sub-scores, before weighting. SWPS_AEO_Scorer.
 *   - swps_aeo_score       ( int $total, array $ctx, array $subscores )     Final weighted AEO score. SWPS_AEO_Scorer.
 *   - swps_aeo_proposal    ( array $proposal, int $post_id )                AI-returned optimization proposal, before it is stored. SWPS_AEO_Optimizer.
 *   - swps_aeo_schema_json ( array $json, string $type, null $post_id )     Generated schema JSON, before validation. Third argument is always null. SWPS_AEO_Schema_Generator.
 *
 * There is no swps_aeo_dimensions filter. An early 4.6.0 changelog listed
 * one, but it was never applied; the changelog was corrected.
 *
 * @package StrataWP_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SWPS_Hooks {

	/**
	 * The posts page ID, or 0 when the homepage shows the latest posts.
	 *
	 * WordPress keeps the old page_for_posts value after Settings > Reading
	 * goes back to "Your latest posts", and only uses it while show_on_front
	 * is 'page' (WP_Query::parse_query()).
	 */
	public static function posts_page_id(): int {
		if ( 'page' !== get_option( 'show_on_front' ) ) {
			return 0;
		}
		return (int) get_option( 'page_for_posts' );
	}

	/**
	 * Apply the system prompt filter.
	 *
	 * @param string $prompt  The system prompt text.
	 * @param string $tone    The selected tone.
	 * @param string $style   Custom style notes.
	 * @return string Filtered prompt.
	 */
	public static function filter_system_prompt( string $prompt, string $tone, string $style ): string {
		return apply_filters( 'swps_system_prompt', $prompt, $tone, $style );
	}

	/**
	 * Apply the user prompt filter.
	 *
	 * @param string $prompt       The user prompt text.
	 * @param string $topic        The requested topic.
	 * @param string $site_context Site context string.
	 * @return string Filtered prompt.
	 */
	public static function filter_user_prompt( string $prompt, string $topic, string $site_context ): string {
		return apply_filters( 'swps_user_prompt', $prompt, $topic, $site_context );
	}

	/**
	 * Apply the post data filter before inserting.
	 *
	 * @param array $post_data WordPress post data array.
	 * @param array $ai_result The AI response data.
	 * @return array Filtered post data.
	 */
	public static function filter_post_data( array $post_data, array $ai_result ): array {
		return apply_filters( 'swps_post_data', $post_data, $ai_result );
	}

	/**
	 * Apply the image query filter.
	 *
	 * @param string $query   The image search query.
	 * @param int    $post_id The post ID.
	 * @return string Filtered query.
	 */
	public static function filter_image_query( string $query, int $post_id ): string {
		return apply_filters( 'swps_image_query', $query, $post_id );
	}

	/**
	 * Apply the FAQ schema filter.
	 *
	 * @param array  $schema    The FAQ schema array.
	 * @param string $title     Post title.
	 * @param array  $faq_items Raw FAQ items from AI.
	 * @return array Filtered schema.
	 */
	public static function filter_faq_schema( array $schema, string $title, array $faq_items ): array {
		return apply_filters( 'swps_faq_schema', $schema, $title, $faq_items );
	}

	/**
	 * Apply the takeaways schema filter.
	 *
	 * @param array $schema    The ItemList schema array.
	 * @param array $takeaways The raw takeaways array.
	 * @return array Filtered schema.
	 */
	public static function filter_takeaways_schema( array $schema, array $takeaways ): array {
		return apply_filters( 'swps_takeaways_schema', $schema, $takeaways );
	}

	/**
	 * Apply the AI response filter.
	 *
	 * @param array  $response The parsed AI JSON response.
	 * @param string $topic    The requested topic.
	 * @return array Filtered response.
	 */
	public static function filter_ai_response( array $response, string $topic ): array {
		return apply_filters( 'swps_ai_response', $response, $topic );
	}

	/**
	 * Fire the before_generate action.
	 *
	 * @param string $topic    The topic being generated.
	 * @param string $template The template being used.
	 */
	public static function do_before_generate( string $topic, string $template ): void {
		do_action( 'swps_before_generate', $topic, $template );
	}

	/**
	 * Fire the after_generate action.
	 *
	 * @param array  $result   The generation result data.
	 * @param string $topic    The topic that was generated.
	 * @param string $template The template that was used.
	 */
	public static function do_after_generate( array $result, string $topic, string $template ): void {
		do_action( 'swps_after_generate', $result, $topic, $template );
	}

	/**
	 * Fire the post_created action.
	 *
	 * @param int   $post_id   The new post ID.
	 * @param array $ai_result The AI response data.
	 * @param array $post_data The post data that was inserted.
	 */
	public static function do_post_created( int $post_id, array $ai_result, array $post_data ): void {
		do_action( 'swps_post_created', $post_id, $ai_result, $post_data );
	}

	/**
	 * Fire the generation_failed action.
	 *
	 * @param WP_Error $error  The error object.
	 * @param string   $topic  The topic that was attempted.
	 * @param string   $template The template that was used.
	 */
	public static function do_generation_failed( WP_Error $error, string $topic, string $template ): void {
		do_action( 'swps_generation_failed', $error, $topic, $template );
	}

	/**
	 * Apply the score weights filter.
	 *
	 * @param array  $weights   Analyzer weight map.
	 * @param int    $post_id   The post being scored.
	 * @param string $post_type The post type being scored.
	 * @return array Filtered weights.
	 */
	public static function filter_score_weights( array $weights, int $post_id, string $post_type ): array {
		return apply_filters( 'swps_score_weights', $weights, $post_id, $post_type );
	}

	/**
	 * Fire the score_complete action.
	 *
	 * @param array $results Score results array.
	 * @param int   $post_id The scored post ID.
	 */
	public static function do_score_complete( array $results, int $post_id ): void {
		do_action( 'swps_score_complete', $results, $post_id );
	}

	/**
	 * Apply the content images queries filter.
	 *
	 * @param array $queries Visual concept queries keyed by section index.
	 * @param int   $post_id Post ID.
	 * @return array Filtered queries.
	 */
	public static function filter_content_images_queries( array $queries, int $post_id ): array {
		return apply_filters( 'swps_content_images_queries', $queries, $post_id );
	}

	/**
	 * Apply the image selection filter.
	 *
	 * @param array  $image_data     Image data array.
	 * @param int    $post_id        Post ID.
	 * @param string $section_heading Section heading text.
	 * @return array Filtered image data.
	 */
	public static function filter_image_selection( array $image_data, int $post_id, string $section_heading ): array {
		return apply_filters( 'swps_image_selection', $image_data, $post_id, $section_heading );
	}

	/**
	 * Fire the image_inserted action.
	 *
	 * @param int    $attachment_id Attachment ID.
	 * @param int    $post_id       Post ID.
	 * @param string $alt_text      Image alt text.
	 * @param int    $position      Section index where image was inserted.
	 */
	public static function do_image_inserted( int $attachment_id, int $post_id, string $alt_text, int $position ): void {
		do_action( 'swps_image_inserted', $attachment_id, $post_id, $alt_text, $position );
	}

	/**
	 * Apply the audit modules filter.
	 *
	 * @param SWPS_Audit_Module[] $modules Registered modules.
	 * @return SWPS_Audit_Module[]
	 */
	public static function filter_audit_modules( array $modules ): array {
		return apply_filters( 'swps_audit_modules', $modules );
	}

	/**
	 * Apply the audit result filter.
	 *
	 * @param array  $result    Module result array.
	 * @param string $module_id Module ID.
	 * @return array
	 */
	public static function filter_audit_result( array $result, string $module_id ): array {
		return apply_filters( 'swps_audit_result', $result, $module_id );
	}

	/**
	 * Apply the Article schema filter.
	 *
	 * @param array $schema  Article schema array.
	 * @param int   $post_id Post ID.
	 * @return array Filtered schema.
	 */
	public static function filter_schema_article( array $schema, int $post_id ): array {
		return apply_filters( 'swps_schema_article', $schema, $post_id );
	}

	/**
	 * Apply the Breadcrumb schema filter.
	 *
	 * @param array $schema BreadcrumbList schema array.
	 * @return array Filtered schema.
	 */
	public static function filter_schema_breadcrumb( array $schema ): array {
		return apply_filters( 'swps_schema_breadcrumb', $schema );
	}

	/**
	 * Apply the Organization/Person schema filter.
	 *
	 * @param array $schema Organization or Person schema array.
	 * @return array Filtered schema.
	 */
	public static function filter_schema_organization( array $schema ): array {
		return apply_filters( 'swps_schema_organization', $schema );
	}

	/**
	 * Fire the audit_complete action.
	 *
	 * @param array $results All module results.
	 * @param int   $overall Overall score.
	 */
	public static function do_audit_complete( array $results, int $overall ): void {
		do_action( 'swps_audit_complete', $results, $overall );
	}

	/**
	 * Apply the analytics tracking data filter.
	 *
	 * @param array $data    Tracking data array.
	 * @param int   $post_id Post ID.
	 * @return array Filtered data. Return empty array to block.
	 */
	public static function filter_analytics_track( array $data, int $post_id ): array {
		return apply_filters( 'swps_analytics_track', $data, $post_id );
	}

	/**
	 * Apply the analytics exclude filter.
	 *
	 * @param bool $exclude Whether to exclude this page.
	 * @param int  $post_id Post ID.
	 * @return bool
	 */
	public static function filter_analytics_exclude( bool $exclude, int $post_id ): bool {
		return apply_filters( 'swps_analytics_exclude', $exclude, $post_id );
	}

	/**
	 * Apply the GSC data filter.
	 *
	 * @param array  $data     GSC response data.
	 * @param string $property GSC property URL.
	 * @return array Filtered data.
	 */
	public static function filter_gsc_data( array $data, string $property ): array {
		return apply_filters( 'swps_gsc_data', $data, $property );
	}

	/**
	 * Whether a post is password-protected.
	 *
	 * Crawlers only see the password form, so nothing derived from the
	 * body (excerpts, AI summaries, word counts) may reach the page head.
	 *
	 * @param WP_Post|object|int|null $post Post object or ID.
	 */
	public static function is_protected( $post ): bool {
		if ( ! is_object( $post ) ) {
			$post = $post ? get_post( (int) $post ) : null;
		}
		return is_object( $post ) && '' !== (string) ( $post->post_password ?? '' );
	}

	/**
	 * A post body as plain text for a description fallback.
	 *
	 * Removes blocks and shortcodes the way core's wp_trim_excerpt() does
	 * before stripping tags, so [caption], [gallery] or form shortcodes never
	 * show up as raw text in a meta, og: or schema description (#289).
	 *
	 * @param string $content Post content.
	 */
	public static function content_as_text( string $content ): string {
		return wp_strip_all_tags( strip_shortcodes( excerpt_remove_blocks( $content ) ) );
	}

	/**
	 * A post's primary category: the one set in Yoast or Rank Math, as long as
	 * the post is still in it, otherwise its first category.
	 *
	 * Shared by the breadcrumbs, the BreadcrumbList / article section schema and
	 * the %%category%% (%%primary_category%%) template variable, so all three
	 * name the same category.
	 *
	 * @param WP_Post|object $post Post object.
	 * @return WP_Term|null Category term, or null when the post has none.
	 */
	public static function primary_category( $post ) {
		if ( ! is_object( $post ) || empty( $post->ID ) ) {
			return null;
		}
		$categories = get_the_category( (int) $post->ID );
		if ( empty( $categories ) ) {
			return null;
		}
		return self::pick_primary_category(
			$categories,
			array(
				get_post_meta( (int) $post->ID, '_yoast_wpseo_primary_category', true ),
				get_post_meta( (int) $post->ID, 'rank_math_primary_category', true ),
			)
		);
	}

	/**
	 * A term's parent terms, root first.
	 *
	 * Shared by the breadcrumbs and the BreadcrumbList schema, so both trails
	 * show the same parents. Empty for a top-level term and for terms in flat
	 * taxonomies such as tags.
	 *
	 * @param WP_Term|object $term Term object.
	 * @return object[] Ancestor terms, oldest first.
	 */
	public static function term_ancestors( $term ): array {
		if ( ! is_object( $term ) || empty( $term->term_id ) || empty( $term->taxonomy ) ) {
			return array();
		}
		if ( ! is_taxonomy_hierarchical( $term->taxonomy ) ) {
			return array();
		}
		$ancestors = array();
		foreach ( array_reverse( get_ancestors( (int) $term->term_id, $term->taxonomy, 'taxonomy' ) ) as $ancestor_id ) {
			$ancestor = get_term( (int) $ancestor_id, $term->taxonomy );
			if ( is_object( $ancestor ) && ! is_wp_error( $ancestor ) ) {
				$ancestors[] = $ancestor;
			}
		}
		return $ancestors;
	}

	/**
	 * Pick the primary category from a post's categories.
	 *
	 * Returns the first category whose term_id equals the first non-empty
	 * candidate ID that the post is still in, otherwise the first category.
	 *
	 * @param object[] $categories    The post's category terms, in get_the_category() order.
	 * @param mixed[]  $candidate_ids Primary category IDs in order of preference.
	 * @return object|null
	 */
	public static function pick_primary_category( array $categories, array $candidate_ids ) {
		foreach ( $candidate_ids as $candidate ) {
			$candidate = is_numeric( $candidate ) ? (int) $candidate : 0;
			if ( $candidate <= 0 ) {
				continue;
			}
			foreach ( $categories as $category ) {
				if ( isset( $category->term_id ) && (int) $category->term_id === $candidate ) {
					return $category;
				}
			}
		}
		return empty( $categories ) ? null : reset( $categories );
	}

	/**
	 * Apply the meta title filter.
	 */
	public static function filter_meta_title( string $title, int $post_id ): string {
		return apply_filters( 'swps_meta_title', $title, $post_id );
	}

	/**
	 * Apply the meta description filter.
	 */
	public static function filter_meta_description( string $description, int $post_id ): string {
		return apply_filters( 'swps_meta_description', $description, $post_id );
	}

	/**
	 * Apply the meta robots filter.
	 */
	public static function filter_meta_robots( string $robots, int $post_id ): string {
		return apply_filters( 'swps_meta_robots', $robots, $post_id );
	}

	/**
	 * Apply the keyword suggestions filter.
	 */
	public static function filter_keyword_suggestions( array $suggestions, string $seed ): array {
		return apply_filters( 'swps_keyword_suggestions', $suggestions, $seed );
	}

	/**
	 * Apply the SEO checklist filter.
	 */
	public static function filter_seo_checklist( array $items, int $post_id ): array {
		return apply_filters( 'swps_seo_checklist', $items, $post_id );
	}
}
