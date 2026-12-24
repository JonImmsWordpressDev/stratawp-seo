<?php
/**
 * The nightly release script: which version ships, and what its changelog says.
 *
 * @package StrataWP_SEO
 */

declare(strict_types=1);

namespace StrataWP_SEO\Tests\Unit;

use PHPUnit\Framework\TestCase;

require_once dirname( __DIR__, 2 ) . '/bin/class-swps-nightly-release.php';

final class NightlyReleaseTest extends TestCase {

	private const README = "=== StrataWP SEO ===\nStable tag: 4.37.0\n\n== Changelog ==\n\n= 4.37.0 =\n* Added: a thing.\n\n= 4.36.0 =\n* Fixed: an old thing.\n\n== Upgrade Notice ==\n\n= 4.37.0 =\nUpgrade now.\n";

	public function test_entries_come_from_the_changelog_section_only(): void {
		$body = "## What changed\n\n* Fixed: not this one.\n\n## Changelog\r\n\r\n* Fixed: the first.\r\n- Added: the second,\r\n  on two lines.\r\n\n## Look at this\n\n* Fixed: nor this.";

		$this->assertSame(
			array( 'Fixed: the first.', 'Added: the second, on two lines.' ),
			\SWPS_Nightly_Release::entries( $body, 'Title' )
		);
	}

	public function test_a_pull_request_that_says_none_adds_nothing(): void {
		$this->assertSame( array(), \SWPS_Nightly_Release::entries( "## Changelog\n\nNone (no user-facing change).", 'Title' ) );
	}

	public function test_a_pull_request_without_a_changelog_falls_back_to_its_title(): void {
		$this->assertSame( array( 'Changed: Update the thing' ), \SWPS_Nightly_Release::entries( 'No section here.', " Update\tthe thing\n" ) );
		$this->assertSame( array( 'Changed: Update the thing' ), \SWPS_Nightly_Release::entries( '', 'Update the thing' ) );
	}

	public function test_an_entry_cannot_start_a_new_section(): void {
		$entries = \SWPS_Nightly_Release::entries( "## Changelog\n\n* Fixed: a\n= 9.9.9 =\n== Installation ==\n* Fixed: b", 'T' );

		$readme = \SWPS_Nightly_Release::readme( self::README, self::README, '4.37.1', $entries );

		$this->assertStringNotContainsString( "\n= 9.9.9 =", $readme );
		$this->assertStringNotContainsString( "\n== Installation ==", $readme );
	}

	/**
	 * @dataProvider versions
	 * @param string[] $entries Changelog entries.
	 */
	public function test_version( string $expected, string $released, string $header, array $entries ): void {
		$this->assertSame( $expected, \SWPS_Nightly_Release::version( $released, $header, $entries ) );
	}

	/** @return array<string, array{string, string, string, string[]}> */
	public static function versions(): array {
		return array(
			'fixes make a patch'                  => array( '4.37.1', '4.37.0', '4.37.0', array( 'Fixed: a', 'Changed: b' ) ),
			'something added makes a minor'       => array( '4.38.0', '4.37.4', '4.37.0', array( 'Fixed: a', 'Added: b' ) ),
			'counts from the release, not main'   => array( '4.37.10', '4.37.9', '4.37.0', array( 'Fixed: a' ) ),
			'a version set by hand wins'          => array( '5.0.0', '4.37.9', '5.0.0', array( 'Added: a' ) ),
			'an old hand-set version is not used' => array( '4.38.1', '4.38.0', '4.37.5', array( 'Fixed: a' ) ),
		);
	}

	public function test_readme_gets_the_version_and_the_new_section_on_top(): void {
		$readme = \SWPS_Nightly_Release::readme( self::README, self::README, '4.37.1', array( 'Fixed: b.' ) );

		$this->assertStringContainsString( "Stable tag: 4.37.1\n", $readme );
		$this->assertStringContainsString( "== Changelog ==\n\n= 4.37.1 =\n* Fixed: b.\n\n= 4.37.0 =\n* Added: a thing.\n", $readme );
		$this->assertStringContainsString( "== Upgrade Notice ==\n\n= 4.37.0 =\nUpgrade now.\n", $readme );
	}

	public function test_readme_keeps_sections_that_only_earlier_nightly_releases_have(): void {
		$first  = \SWPS_Nightly_Release::readme( self::README, self::README, '4.37.1', array( 'Fixed: b.' ) );
		$second = \SWPS_Nightly_Release::readme( self::README, $first, '4.37.2', array( 'Fixed: c.' ) );

		$this->assertStringContainsString(
			"= 4.37.2 =\n* Fixed: c.\n\n= 4.37.1 =\n* Fixed: b.\n\n= 4.37.0 =\n* Added: a thing.\n\n= 4.36.0 =",
			$second
		);
		$this->assertSame( 1, substr_count( $second, '= 4.37.1 =' ) );
	}

	public function test_a_section_written_by_hand_is_kept(): void {
		$by_hand = str_replace( "== Changelog ==\n", "== Changelog ==\n\n= 5.0.0 =\n* Added: the big one.\n", self::README );
		$readme  = \SWPS_Nightly_Release::readme( $by_hand, self::README, '5.0.0', array( 'Fixed: b.' ) );

		$this->assertSame( 1, substr_count( $readme, '= 5.0.0 =' ) );
		$this->assertStringContainsString( "= 5.0.0 =\n* Added: the big one.\n", $readme );
		$this->assertSame( '* Added: the big one.', \SWPS_Nightly_Release::section( $readme, '5.0.0' ) );
	}

	public function test_dollar_signs_and_backslashes_survive(): void {
		$entry = 'Fixed: `$1` and \\0 and %%title%% stay as typed.';

		$this->assertStringContainsString( "* {$entry}\n", \SWPS_Nightly_Release::readme( self::README, self::README, '4.37.1', array( $entry ) ) );
	}

	public function test_plugin_file_gets_the_version_twice(): void {
		$file = "<?php\n/**\n * Version: 4.37.0\n * Requires PHP: 8.0\n */\ndefine( 'SWPS_VERSION', '4.37.0' );\n";

		$this->assertSame( str_replace( '4.37.0', '4.37.1', $file ), \SWPS_Nightly_Release::plugin_file( $file, '4.37.1' ) );
	}

	public function test_a_file_without_a_version_is_refused(): void {
		$this->expectException( \RuntimeException::class );
		\SWPS_Nightly_Release::plugin_file( '<?php', '4.37.1' );
	}

	public function test_the_real_files_can_be_stamped(): void {
		$root   = dirname( __DIR__, 2 );
		$plugin = \SWPS_Nightly_Release::plugin_file( (string) file_get_contents( $root . '/stratawp-seo.php' ), '99.0.1' );
		$main   = (string) file_get_contents( $root . '/readme.txt' );
		$readme = \SWPS_Nightly_Release::readme( $main, $main, '99.0.1', array( 'Fixed: x.' ) );

		$this->assertSame( 2, substr_count( $plugin, '99.0.1' ) );
		$this->assertSame( 2, substr_count( $readme, '99.0.1' ) );

		// Nothing else moved: take the two edits out again and main's file is left.
		$undone = str_replace( "= 99.0.1 =\n* Fixed: x.\n\n", '', $readme );
		$this->assertSame( $main, preg_replace( '/^Stable tag: 99\.0\.1$/m', 'Stable tag: ' . \SWPS_Nightly_Release::stable_tag( $main ), $undone ) );
	}
}
