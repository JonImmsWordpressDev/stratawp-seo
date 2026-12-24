<?php
/**
 * What a nightly release is called and what its changelog says.
 *
 * Pure text in, text out, so it can be tested. bin/nightly-release.php reads
 * and writes the files, and .github/workflows/release.yml talks to GitHub.
 *
 * @package StrataWP_SEO
 */

/**
 * Version numbers and changelog text for bin/nightly-release.php.
 */
class SWPS_Nightly_Release {

	/**
	 * The changelog entries of one merged pull request.
	 *
	 * They are the bullets under "## Changelog" in its description. A section
	 * without bullets ("None") means nothing to tell. Without a section the
	 * title is used, so no change ships unmentioned.
	 *
	 * @param string $body  Pull request description.
	 * @param string $title Pull request title.
	 * @return string[]
	 */
	public static function entries( string $body, string $title ): array {
		$body = str_replace( array( "\r\n", "\r" ), "\n", $body );
		if ( ! preg_match( '/^##[ \t]+Changelog[ \t]*$(.*?)(?=^##?[ \t]|\z)/msi', $body, $match ) ) {
			return array( 'Changed: ' . self::one_line( $title ) );
		}

		$entries = array();
		foreach ( explode( "\n", $match[1] ) as $line ) {
			if ( preg_match( '/^[*-][ \t]+(.+)$/', $line, $bullet ) ) {
				$entries[] = $bullet[1];
			} elseif ( $entries && '' !== trim( $line ) && preg_match( '/^[ \t]/', $line ) ) {
				// An indented line carries the bullet above it on.
				$entries[ count( $entries ) - 1 ] .= ' ' . $line;
			}
		}

		return array_map( array( self::class, 'one_line' ), $entries );
	}

	/**
	 * The version to release.
	 *
	 * A version set by hand on main wins when it is newer than the last release.
	 * Otherwise count on from the last release: a minor version when something
	 * was added, a patch version when not.
	 *
	 * @param string   $released Version of the last release.
	 * @param string   $header   Version in stratawp-seo.php on main.
	 * @param string[] $entries  Changelog entries.
	 */
	public static function version( string $released, string $header, array $entries ): string {
		if ( version_compare( $header, $released, '>' ) ) {
			return $header;
		}

		list( $major, $minor, $patch ) = array_map( 'intval', explode( '.', $released . '.0.0' ) );

		return preg_grep( '/^Added:/i', $entries )
			? sprintf( '%d.%d.0', $major, $minor + 1 )
			: sprintf( '%d.%d.%d', $major, $minor, $patch + 1 );
	}

	/**
	 * The readme with the version and its changelog section.
	 *
	 * Nightly versions are stamped on the release, not on main, so main's readme
	 * does not have their sections. They come from the last release's readme.
	 *
	 * @param string   $main     The readme on main.
	 * @param string   $released The readme of the last release.
	 * @param string   $version  Version being released.
	 * @param string[] $entries  Changelog entries.
	 */
	public static function readme( string $main, string $released, string $version, array $entries ): string {
		$sections = self::sections( $main ) + self::sections( $released );
		if ( ! isset( $sections[ $version ] ) ) {
			$sections[ $version ] = '* ' . implode( "\n* ", $entries );
		}
		uksort( $sections, static fn( $a, $b ) => version_compare( (string) $b, (string) $a ) );

		$missing = '';
		foreach ( array_diff_key( $sections, self::sections( $main ) ) as $number => $text ) {
			if ( version_compare( (string) $number, self::stable_tag( $main ), '>' ) ) {
				$missing .= "= {$number} =\n{$text}\n\n";
			}
		}

		$main = self::replace_once( '/^(== Changelog ==\n\n)/m', $missing, $main );

		return self::replace_once( '/^(Stable tag:[ \t]*)\S+/m', $version, $main );
	}

	/**
	 * The main plugin file with the version in its header and its constant.
	 *
	 * @param string $file    Contents of stratawp-seo.php.
	 * @param string $version Version being released.
	 */
	public static function plugin_file( string $file, string $version ): string {
		$file = self::replace_once( '/^([ \t]*\*[ \t]*Version:[ \t]*)\S+/m', $version, $file );

		return self::replace_once( "/^(define\( 'SWPS_VERSION', ')[^']+/m", $version, $file );
	}

	/**
	 * The version in the main plugin file's header.
	 *
	 * @param string $file Contents of stratawp-seo.php.
	 */
	public static function header_version( string $file ): string {
		return self::first_match( '/^[ \t]*\*[ \t]*Version:[ \t]*(\S+)/m', $file );
	}

	/**
	 * The version in the readme's "Stable tag" line.
	 *
	 * @param string $readme Contents of readme.txt.
	 */
	public static function stable_tag( string $readme ): string {
		return self::first_match( '/^Stable tag:[ \t]*(\S+)/m', $readme );
	}

	/**
	 * One version's changelog entries, as they are in the readme.
	 *
	 * @param string $readme  Contents of readme.txt.
	 * @param string $version Version to look up.
	 */
	public static function section( string $readme, string $version ): string {
		return self::sections( $readme )[ $version ] ?? '';
	}

	/**
	 * The changelog's sections, keyed by version.
	 *
	 * @param string $readme Contents of readme.txt.
	 * @return array<string, string>
	 */
	private static function sections( string $readme ): array {
		$changelog = self::first_match( '/^== Changelog ==\n(.*?)(?=^== |\z)/ms', $readme );
		$parts     = preg_split( '/^= (\d[\d.]*)(?: .*)?=[ \t]*$/m', $changelog, -1, PREG_SPLIT_DELIM_CAPTURE );
		$sections  = array();
		for ( $i = 1, $count = count( $parts ); $i < $count; $i += 2 ) {
			$sections[ $parts[ $i ] ] = trim( $parts[ $i + 1 ] );
		}

		return $sections;
	}

	/**
	 * Text as one line, without control characters.
	 *
	 * @param string $text Any text.
	 */
	private static function one_line( string $text ): string {
		return trim( (string) preg_replace( '/[\s\x00-\x1F\x7F]+/', ' ', $text ) );
	}

	/**
	 * The first capture group of a pattern that has to match.
	 *
	 * @param string $pattern Regular expression.
	 * @param string $text    Text to search.
	 * @throws RuntimeException When the text does not match.
	 */
	private static function first_match( string $pattern, string $text ): string {
		if ( ! preg_match( $pattern, $text, $match ) ) {
			throw new RuntimeException( "Nothing matches {$pattern}" );
		}

		return $match[1];
	}

	/**
	 * Put text after the first capture group of a pattern that has to match.
	 *
	 * @param string $pattern Regular expression.
	 * @param string $value   Text to insert as it is.
	 * @param string $text    Text to change.
	 * @throws RuntimeException When the text does not match.
	 */
	private static function replace_once( string $pattern, string $value, string $text ): string {
		$result = preg_replace_callback( $pattern, static fn( $match ) => $match[1] . $value, $text, 1, $count );
		if ( 1 !== $count || null === $result ) {
			throw new RuntimeException( "Nothing matches {$pattern}" );
		}

		return $result;
	}
}
