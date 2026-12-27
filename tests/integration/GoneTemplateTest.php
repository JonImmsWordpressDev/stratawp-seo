<?php
/**
 * Issue #345: a 410 Gone redirect shows the theme's 404 page with status
 * 410, not a bare unstyled fragment.
 *
 * @package StrataWP_SEO
 */

/**
 * Drives SWPS_Redirect_Manager::render_gone(), which execute_redirect()
 * calls before it exits.
 */
class GoneTemplateTest extends WP_UnitTestCase {

	/**
	 * Last status code sent through status_header().
	 *
	 * @var int
	 */
	private int $status = 0;

	/**
	 * The redirect row a 410 rule matches.
	 *
	 * @var object
	 */
	private object $redirect;

	/**
	 * Record status codes and point the 404 template at a fixture.
	 */
	public function set_up(): void {
		parent::set_up();
		$this->status   = 0;
		$this->redirect = (object) array(
			'id'         => 1,
			'source_url' => '/removed-page',
			'target_url' => '',
			'type'       => 410,
			'is_regex'   => 0,
		);
		add_filter(
			'status_header',
			function ( $header, $code ) {
				$this->status = (int) $code;
				return $header;
			},
			10,
			2
		);
		add_filter( '404_template', fn() => dirname( __DIR__ ) . '/fixtures/gone/404.php' );
	}

	/**
	 * Remove the filters the tests add.
	 */
	public function tear_down(): void {
		remove_all_filters( 'status_header' );
		remove_all_filters( '404_template' );
		remove_all_filters( 'template_include' );
		remove_all_filters( 'swps_gone_template' );
		parent::tear_down();
	}

	/**
	 * Output of render_gone() for the request.
	 */
	private function render(): string {
		$this->go_to( home_url( '/removed-page/' ) );
		ob_start();
		StrataWP_SEO::instance()->redirect_manager->render_gone( $this->redirect );
		return (string) ob_get_clean();
	}

	/**
	 * The theme's 404 template renders, as a 404, with status 410.
	 */
	public function test_renders_the_theme_404_template_with_status_410(): void {
		$html = $this->render();

		$this->assertSame( 410, $this->status );
		$this->assertStringContainsString( '<!DOCTYPE html>', $html );
		$this->assertStringContainsString( '<nav>Site menu</nav>', $html );
		$this->assertStringContainsString( 'class="error404"', $html );
		$this->assertStringNotContainsString( '<h1>410 Gone</h1>', $html );
		$this->assertTrue( is_404() );
	}

	/**
	 * Core's template_include filter applies, as on a normal 404.
	 */
	public function test_template_include_applies(): void {
		add_filter( 'template_include', fn() => dirname( __DIR__ ) . '/fixtures/gone/custom.php' );

		$this->assertStringContainsString( 'Custom gone page', $this->render() );
	}

	/**
	 * The swps_gone_template filter picks the template and sees the row.
	 */
	public function test_gone_template_filter_picks_the_template(): void {
		$seen = null;
		add_filter(
			'swps_gone_template',
			function ( $template, $redirect ) use ( &$seen ) {
				$seen = $redirect;
				return dirname( __DIR__ ) . '/fixtures/gone/custom.php';
			},
			10,
			2
		);

		$html = $this->render();

		$this->assertStringContainsString( 'Custom gone page', $html );
		$this->assertSame( $this->redirect, $seen );
		$this->assertSame( 410, $this->status );
	}

	/**
	 * Without a 404 template, wp_die() prints a full page with status 410.
	 */
	public function test_without_a_404_template_falls_back_to_wp_die_with_410(): void {
		remove_all_filters( '404_template' );
		add_filter( '404_template', '__return_empty_string' );

		try {
			$this->render();
			$this->fail( 'Expected wp_die().' );
		} catch ( WPDieException $e ) {
			ob_end_clean();
			$this->assertSame( 'This page has been permanently removed.', $e->getMessage() );
			$this->assertSame( 410, $e->getCode() );
		}
	}
}
