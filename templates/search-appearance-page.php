<?php
/**
 * Search Appearance admin page.
 *
 * @package StrataWP_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap swps-search-appearance">
	<h1><?php esc_html_e( 'Search Appearance', 'stratawp-seo' ); ?></h1>

	<form method="post" action="options.php">
		<?php settings_fields( 'swps_search_appearance' ); ?>

		<h2><?php esc_html_e( 'Title Separator', 'stratawp-seo' ); ?></h2>
		<table class="form-table">
			<tr>
				<th scope="row"><?php esc_html_e( 'Separator', 'stratawp-seo' ); ?></th>
				<td>
					<?php
					$current_sep = get_option( 'swps_title_separator', '-' );
					$separators  = array( '|', '-', '–', '—', '·', '•', '»' );
					foreach ( $separators as $sep ) :
						?>
						<label style="margin-right: 15px; cursor: pointer;">
							<input type="radio" name="swps_title_separator" value="<?php echo esc_attr( $sep ); ?>"
								<?php checked( $current_sep, $sep ); ?>>
							<?php echo esc_html( $sep ); ?>
						</label>
					<?php endforeach; ?>
				</td>
			</tr>
		</table>

		<?php
		// Post types section.
		$post_types = get_post_types( array( 'public' => true ), 'objects' );
		foreach ( $post_types as $pt ) :
			if ( 'attachment' === $pt->name ) {
				continue;
			}
			?>
			<h2><?php echo esc_html( $pt->labels->name ); ?></h2>
			<table class="form-table">
				<tr>
					<th scope="row"><?php esc_html_e( 'Title Template', 'stratawp-seo' ); ?></th>
					<td>
						<input type="text" class="large-text swps-title-template"
							name="swps_title_template_<?php echo esc_attr( $pt->name ); ?>"
							value="<?php echo esc_attr( get_option( "swps_title_template_{$pt->name}", SWPS_Search_Appearance::default_title_template( $pt->name ) ) ); ?>">
						<p class="description swps-template-preview"></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Description Template', 'stratawp-seo' ); ?></th>
					<td>
						<textarea class="large-text" rows="2"
							name="swps_desc_template_<?php echo esc_attr( $pt->name ); ?>"
						><?php echo esc_textarea( get_option( "swps_desc_template_{$pt->name}", '%%excerpt%%' ) ); ?></textarea>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Show in Search Results', 'stratawp-seo' ); ?></th>
					<td>
						<label>
							<input type="hidden" name="swps_noindex_<?php echo esc_attr( $pt->name ); ?>" value="0">
							<input type="checkbox" name="swps_noindex_<?php echo esc_attr( $pt->name ); ?>" value="1"
								<?php checked( get_option( "swps_noindex_{$pt->name}", 0 ) ); ?>>
							<?php esc_html_e( 'Noindex this post type (hide from search engines)', 'stratawp-seo' ); ?>
						</label>
					</td>
				</tr>
			</table>
		<?php endforeach; ?>

		<?php
		// Taxonomies section.
		$taxonomies = get_taxonomies( array( 'public' => true ), 'objects' );
		foreach ( $taxonomies as $tax ) :
			if ( 'post_format' === $tax->name ) {
				continue;
			}
			?>
			<h2><?php echo esc_html( $tax->labels->name ); ?></h2>
			<table class="form-table">
				<tr>
					<th scope="row"><?php esc_html_e( 'Title Template', 'stratawp-seo' ); ?></th>
					<td>
						<input type="text" class="large-text swps-title-template"
							name="swps_title_template_<?php echo esc_attr( $tax->name ); ?>"
							value="<?php echo esc_attr( get_option( "swps_title_template_{$tax->name}", SWPS_Search_Appearance::default_title_template( $tax->name ) ) ); ?>">
						<p class="description swps-template-preview"></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><?php esc_html_e( 'Show in Search Results', 'stratawp-seo' ); ?></th>
					<td>
						<label>
							<input type="hidden" name="swps_noindex_<?php echo esc_attr( $tax->name ); ?>" value="0">
							<input type="checkbox" name="swps_noindex_<?php echo esc_attr( $tax->name ); ?>" value="1"
								<?php checked( get_option( "swps_noindex_{$tax->name}", 0 ) ); ?>>
							<?php esc_html_e( 'Noindex this taxonomy', 'stratawp-seo' ); ?>
						</label>
					</td>
				</tr>
			</table>
		<?php endforeach; ?>

		<?php
		$swps_base_taxonomies = SWPS_Term_Base::eligible_taxonomies();
		$swps_base_enabled    = (array) get_option( SWPS_Term_Base::OPTION, array() );
		if ( $swps_base_taxonomies ) :
			?>
			<h2><?php esc_html_e( 'Category Base', 'stratawp-seo' ); ?></h2>
			<table class="form-table">
				<tr>
					<th scope="row"><?php esc_html_e( 'Remove the category base from URLs', 'stratawp-seo' ); ?></th>
					<td>
						<?php
						foreach ( $swps_base_taxonomies as $swps_base_tax ) :
							$swps_base_obj  = get_taxonomy( $swps_base_tax );
							$swps_base_slug = SWPS_Term_Base::base( $swps_base_tax );
							?>
							<label style="display:block;margin-bottom:4px;">
								<input type="checkbox" name="<?php echo esc_attr( SWPS_Term_Base::OPTION ); ?>[]" value="<?php echo esc_attr( $swps_base_tax ); ?>"
									<?php checked( in_array( $swps_base_tax, $swps_base_enabled, true ) ); ?>>
								<?php
								/* translators: 1: taxonomy name, 2: URL base such as "category" */
								echo esc_html( sprintf( __( '%1$s: remove /%2$s/ from URLs', 'stratawp-seo' ), $swps_base_obj->labels->name, $swps_base_slug ) );
								?>
							</label>
						<?php endforeach; ?>
						<p class="description"><?php esc_html_e( 'Off by default. /category/news/ becomes /news/, including child terms, pagination and feeds. Old URLs 301-redirect to the new ones while this is on, and sitemaps and canonicals use the new URLs. A page or post with the same slug always wins over a term. Has no effect with plain permalinks.', 'stratawp-seo' ); ?></p>
						<?php
						$swps_base_collisions = SWPS_Term_Base::collisions();
						if ( $swps_base_collisions ) :
							?>
							<div class="notice notice-warning inline" style="margin-top:8px;">
								<p><?php esc_html_e( 'These terms share a URL with a page, a post or a term of another taxonomy. A page or post is shown there, so the term archive cannot be reached without the base. A term that loses to another taxonomy\'s term keeps its base in links and is not redirected. Change one of the slugs to fix it.', 'stratawp-seo' ); ?></p>
								<ul style="list-style:disc;margin-left:20px;">
									<?php
									foreach ( $swps_base_collisions as $swps_collision ) :
										$swps_owner_obj = '' !== $swps_collision['owner'] ? get_taxonomy( $swps_collision['owner'] ) : false;
										?>
										<li>
											<?php
											if ( $swps_owner_obj ) {
												/* translators: 1: term name, 2: term path, 3: name of the taxonomy whose term owns the URL */
												echo esc_html( sprintf( __( '%1$s (/%2$s/): used by %3$s, so this term keeps its base', 'stratawp-seo' ), $swps_collision['name'], $swps_collision['path'], $swps_owner_obj->labels->singular_name ) );
											} else {
												echo esc_html( $swps_collision['name'] . ' (/' . $swps_collision['path'] . '/)' );
											}
											?>
										</li>
									<?php endforeach; ?>
								</ul>
							</div>
						<?php endif; ?>
					</td>
				</tr>
			</table>
		<?php endif; ?>

		<h2><?php esc_html_e( 'Special Pages', 'stratawp-seo' ); ?></h2>
		<table class="form-table">
			<tr>
				<th scope="row"><?php esc_html_e( 'Search Page Title', 'stratawp-seo' ); ?></th>
				<td>
					<input type="text" class="large-text swps-title-template"
						name="swps_title_template_search"
						value="<?php echo esc_attr( get_option( 'swps_title_template_search', SWPS_Search_Appearance::default_title_template( 'search' ) ) ); ?>">
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( '404 Page Title', 'stratawp-seo' ); ?></th>
				<td>
					<input type="text" class="large-text swps-title-template"
						name="swps_title_template_404"
						value="<?php echo esc_attr( get_option( 'swps_title_template_404', SWPS_Search_Appearance::default_title_template( '404' ) ) ); ?>">
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Author Archive Title', 'stratawp-seo' ); ?></th>
				<td>
					<input type="text" class="large-text swps-title-template"
						name="swps_title_template_author"
						value="<?php echo esc_attr( get_option( 'swps_title_template_author', SWPS_Search_Appearance::default_title_template( 'author' ) ) ); ?>">
					<label style="display:block;margin-top:6px;">
						<input type="hidden" name="swps_noindex_author" value="0">
						<input type="checkbox" name="swps_noindex_author" value="1"
							<?php checked( get_option( 'swps_noindex_author', 0 ) ); ?>>
						<?php esc_html_e( 'Noindex author archives (recommended for single-author sites — the author archive duplicates the blog index)', 'stratawp-seo' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Date Archive Title', 'stratawp-seo' ); ?></th>
				<td>
					<input type="text" class="large-text swps-title-template"
						name="swps_title_template_date"
						value="<?php echo esc_attr( get_option( 'swps_title_template_date', SWPS_Search_Appearance::default_title_template( 'date' ) ) ); ?>">
					<label style="display:block;margin-top:6px;">
						<input type="hidden" name="swps_noindex_date" value="0">
						<input type="checkbox" name="swps_noindex_date" value="1"
							<?php checked( get_option( 'swps_noindex_date', 0 ) ); ?>>
						<?php esc_html_e( 'Noindex date archives (thin, near-duplicate listings)', 'stratawp-seo' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="swps_attachment_pages"><?php esc_html_e( 'Attachment pages', 'stratawp-seo' ); ?></label></th>
				<td>
					<?php $swps_attachment_pages = SWPS_Search_Appearance::sanitize_attachment_pages( get_option( 'swps_attachment_pages', 'file' ) ); ?>
					<select name="swps_attachment_pages" id="swps_attachment_pages">
						<option value="file" <?php selected( $swps_attachment_pages, 'file' ); ?>><?php esc_html_e( 'Redirect to the file', 'stratawp-seo' ); ?></option>
						<option value="parent" <?php selected( $swps_attachment_pages, 'parent' ); ?>><?php esc_html_e( 'Redirect to the parent post', 'stratawp-seo' ); ?></option>
						<option value="none" <?php selected( $swps_attachment_pages, 'none' ); ?>><?php esc_html_e( 'Leave as is', 'stratawp-seo' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'WordPress already redirects attachment pages when they are turned off (the wp_attachment_pages_enabled option is 0), so this setting only matters when they are on.', 'stratawp-seo' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Homepage Meta Description', 'stratawp-seo' ); ?></th>
				<td>
					<textarea class="large-text" rows="2"
						name="swps_desc_template_homepage"><?php echo esc_textarea( get_option( 'swps_desc_template_homepage', '' ) ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Used on a "latest posts" homepage and the posts page. Leave blank to fall back to the site tagline. Template variables supported.', 'stratawp-seo' ); ?></p>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Breadcrumbs', 'stratawp-seo' ); ?></h2>
		<table class="form-table">
			<tr>
				<th scope="row"><?php esc_html_e( 'Enable Breadcrumbs', 'stratawp-seo' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="swps_breadcrumbs_enabled" value="1"
							<?php checked( get_option( 'swps_breadcrumbs_enabled', 1 ) ); ?>>
						<?php esc_html_e( 'Enable HTML breadcrumb output', 'stratawp-seo' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Breadcrumb Structured Data', 'stratawp-seo' ); ?></th>
				<td>
					<label>
						<input type="hidden" name="swps_breadcrumbs_jsonld" value="0">
						<input type="checkbox" name="swps_breadcrumbs_jsonld" value="1"
							<?php checked( get_option( 'swps_breadcrumbs_jsonld', 1 ) ); ?>>
						<?php esc_html_e( 'Emit BreadcrumbList JSON-LD in the schema graph (recommended; disable only if your theme renders the HTML breadcrumb trail, which carries its own microdata)', 'stratawp-seo' ); ?>
					</label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="swps-breadcrumbs-sep"><?php esc_html_e( 'Separator', 'stratawp-seo' ); ?></label></th>
				<td>
					<input type="text" id="swps-breadcrumbs-sep" name="swps_breadcrumbs_separator" class="small-text"
						value="<?php echo esc_attr( get_option( 'swps_breadcrumbs_separator', '&raquo;' ) ); ?>">
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="swps-breadcrumbs-home"><?php esc_html_e( 'Home Label', 'stratawp-seo' ); ?></label></th>
				<td>
					<input type="text" id="swps-breadcrumbs-home" name="swps_breadcrumbs_home_label" class="regular-text"
						value="<?php echo esc_attr( get_option( 'swps_breadcrumbs_home_label', 'Home' ) ); ?>">
				</td>
			</tr>
		</table>
		<p class="description">
			<?php esc_html_e( 'Use swps_breadcrumbs() in your theme template or the [swps_breadcrumbs] shortcode to display breadcrumbs.', 'stratawp-seo' ); ?>
		</p>

		<h2><?php esc_html_e( 'SEO Meta Box', 'stratawp-seo' ); ?></h2>
		<table class="form-table">
			<tr>
				<th scope="row"><?php esc_html_e( 'Show on post types', 'stratawp-seo' ); ?></th>
				<td>
					<?php
					$meta_types = (array) get_option( 'swps_meta_editor_post_types', array( 'post', 'page' ) );
					$all_types  = get_post_types( array( 'public' => true ), 'objects' );
					foreach ( $all_types as $pt ) :
						if ( 'attachment' === $pt->name ) {
							continue;
						}
						?>
						<label style="display: block; margin-bottom: 6px;">
							<input type="checkbox" name="swps_meta_editor_post_types[]"
								value="<?php echo esc_attr( $pt->name ); ?>"
								<?php checked( in_array( $pt->name, $meta_types, true ) ); ?>>
							<?php echo esc_html( $pt->labels->name ); ?>
						</label>
					<?php endforeach; ?>
					<p class="description"><?php esc_html_e( 'Add the StrataWP SEO meta box (Meta Title, Description, Focus Words, social & sitemap controls) to these post types. Enable Products here to use it with WooCommerce.', 'stratawp-seo' ); ?></p>
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Post List SEO Column', 'stratawp-seo' ); ?></h2>
		<table class="form-table">
			<tr>
				<th scope="row"><?php esc_html_e( 'Enable SEO Column', 'stratawp-seo' ); ?></th>
				<td>
					<?php
					$enabled_types = (array) get_option( 'swps_seo_column_post_types', array( 'post', 'page' ) );
					$all_types     = get_post_types( array( 'public' => true ), 'objects' );
					foreach ( $all_types as $pt ) :
						if ( 'attachment' === $pt->name ) {
							continue;
						}
						?>
						<label style="display: block; margin-bottom: 6px;">
							<input type="checkbox" name="swps_seo_column_post_types[]"
								value="<?php echo esc_attr( $pt->name ); ?>"
								<?php checked( in_array( $pt->name, $enabled_types, true ) ); ?>>
							<?php echo esc_html( $pt->labels->name ); ?>
						</label>
					<?php endforeach; ?>
					<p class="description"><?php esc_html_e( 'Show the SEO score column on these post type list screens.', 'stratawp-seo' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="swps-seo-content-min"><?php esc_html_e( 'Minimum Content Length', 'stratawp-seo' ); ?></label></th>
				<td>
					<input type="number" id="swps-seo-content-min" name="swps_seo_score_content_min"
						value="<?php echo esc_attr( get_option( 'swps_seo_score_content_min', 300 ) ); ?>"
						min="100" max="5000" step="50" class="small-text">
					<span><?php esc_html_e( 'words', 'stratawp-seo' ); ?></span>
					<p class="description"><?php esc_html_e( 'Minimum word count for the content length check in the SEO score.', 'stratawp-seo' ); ?></p>
				</td>
			</tr>
		</table>

		<?php submit_button(); ?>
	</form>

	<div class="swps-template-help">
		<h3><?php esc_html_e( 'Available Variables', 'stratawp-seo' ); ?></h3>
		<ul>
			<li><code>%%title%%</code> — <?php esc_html_e( 'Post/page/term title', 'stratawp-seo' ); ?></li>
			<li><code>%%sitename%%</code> — <?php esc_html_e( 'Site name', 'stratawp-seo' ); ?></li>
			<li><code>%%sep%%</code> — <?php esc_html_e( 'Separator character', 'stratawp-seo' ); ?></li>
			<li><code>%%excerpt%%</code> — <?php esc_html_e( 'Post excerpt', 'stratawp-seo' ); ?></li>
			<li><code>%%category%%</code> — <?php esc_html_e( 'Primary category', 'stratawp-seo' ); ?></li>
			<li><code>%%author%%</code> — <?php esc_html_e( 'Author name', 'stratawp-seo' ); ?></li>
			<li><code>%%date%%</code> — <?php esc_html_e( 'Published date', 'stratawp-seo' ); ?></li>
			<li><code>%%searchphrase%%</code> — <?php esc_html_e( 'Search query', 'stratawp-seo' ); ?></li>
			<li><code>%%page%%</code> — <?php esc_html_e( 'Page number', 'stratawp-seo' ); ?></li>
		</ul>
	</div>
</div>
