<?php
/**
 * Front-end breadcrumb markup and styles (#182).
 *
 * Each test runs in a separate process because the stubs replace WordPress
 * functions that other suite files stub differently.
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

/**
 * @runTestsInSeparateProcesses
 * @preserveGlobalState disabled
 */
class BreadcrumbsRenderTest extends TestCase {

	protected function setUp(): void {
		require_once __DIR__ . '/../fixtures/breadcrumbs/stubs.php';
		require_once __DIR__ . '/../../includes/class-breadcrumbs.php';
		$GLOBALS['swps_crumbs'] = array(
			'options'  => array(),
			'filters'  => array(),
			'styles'   => array(),
			'enqueued' => array(),
		);
	}

	private function render(): string {
		ob_start();
		( new SWPS_Breadcrumbs() )->render();
		return (string) ob_get_clean();
	}

	private function list_element( string $html ): DOMElement {
		$doc = new DOMDocument();
		libxml_use_internal_errors( true );
		$doc->loadHTML( '<?xml encoding="utf-8"?>' . $html );
		libxml_clear_errors();
		$ol = $doc->getElementsByTagName( 'ol' )->item( 0 );
		$this->assertInstanceOf( DOMElement::class, $ol );
		return $ol;
	}

	public function test_ol_holds_only_li_children(): void {
		$ol = $this->list_element( $this->render() );

		$names = array();
		foreach ( $ol->childNodes as $child ) {
			if ( XML_ELEMENT_NODE === $child->nodeType ) {
				$names[] = $child->nodeName;
			}
		}
		$this->assertSame( array( 'li', 'li' ), $names );
	}

	public function test_separator_sits_inside_the_preceding_item_and_is_hidden(): void {
		$items = $this->list_element( $this->render() )->getElementsByTagName( 'li' );

		$first_sep = $items->item( 0 )->getElementsByTagName( 'span' );
		$sep       = $first_sep->item( $first_sep->length - 1 );
		$this->assertSame( 'swps-breadcrumb-sep', $sep->getAttribute( 'class' ) );
		$this->assertSame( 'true', $sep->getAttribute( 'aria-hidden' ) );

		$this->assertStringNotContainsString( 'swps-breadcrumb-sep', $items->item( 1 )->C14N() );
	}

	public function test_last_crumb_is_current_page(): void {
		$html = $this->render();

		$this->assertStringContainsString( '<span itemprop="name" aria-current="page">News</span>', $html );
		$this->assertSame( 1, substr_count( $html, 'aria-current' ) );
		$this->assertStringContainsString( '<meta itemprop="position" content="2">', $html );
	}

	public function test_styles_are_enqueued_once_for_the_configured_class(): void {
		$GLOBALS['swps_crumbs']['options']['swps_breadcrumbs_class'] = 'site-trail extra';
		$this->render();
		$this->render();

		$css = $GLOBALS['swps_crumbs']['styles']['swps-breadcrumbs'];
		$this->assertTrue( $GLOBALS['swps_crumbs']['enqueued']['swps-breadcrumbs'] );
		$this->assertStringContainsString( '.site-trail ol{list-style:none;', $css );
		$this->assertSame( 1, substr_count( $css, '.site-trail ol{' ) );
	}

	public function test_posts_page_names_itself_as_the_current_crumb(): void {
		$GLOBALS['swps_crumbs']['is_home']                   = true;
		$GLOBALS['swps_crumbs']['options']['page_for_posts'] = 12;
		$GLOBALS['swps_crumbs']['titles'][12]                = 'Blog';
		$html = $this->render();

		$this->assertStringContainsString( '<a itemprop="item" href="https://example.test/"><span itemprop="name">Home</span></a>', $html );
		$this->assertStringContainsString( '<span itemprop="name" aria-current="page">Blog</span>', $html );
		$this->assertSame( 1, substr_count( $html, 'aria-current' ) );
		$this->assertStringContainsString( '<meta itemprop="position" content="2">', $html );
	}

	public function test_posts_page_uses_its_breadcrumb_title(): void {
		$GLOBALS['swps_crumbs']['is_home']                         = true;
		$GLOBALS['swps_crumbs']['options']['page_for_posts']       = 12;
		$GLOBALS['swps_crumbs']['titles'][12]                      = 'Our Latest News and Articles';
		$GLOBALS['swps_crumbs']['meta'][12]['_swps_breadcrumb_title'] = 'Latest';

		$this->assertStringContainsString( '<span itemprop="name" aria-current="page">Latest</span>', $this->render() );
	}

	public function test_front_page_still_prints_nothing(): void {
		$GLOBALS['swps_crumbs']['is_home']       = true;
		$GLOBALS['swps_crumbs']['is_front_page'] = true;

		$this->assertSame( '', $this->render() );
	}

	public function test_filter_can_drop_the_styles(): void {
		$GLOBALS['swps_crumbs']['filters']['swps_breadcrumbs_css'] = static fn() => '';
		$html = $this->render();

		$this->assertStringContainsString( '<ol', $html );
		$this->assertSame( array(), $GLOBALS['swps_crumbs']['styles'] );
		$this->assertSame( array(), $GLOBALS['swps_crumbs']['enqueued'] );
	}
}
