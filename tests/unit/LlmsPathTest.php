<?php
/**
 * /llms.txt and /llms-full.txt are answered under the home path, so
 * subdirectory installs serve the URL the discovery link advertises (#250).
 *
 * @package StrataWP_SEO
 */

use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../includes/class-ai-bots.php';

class LlmsPathTest extends TestCase {

	public function test_root_install(): void {
		foreach ( array( '', '/' ) as $home ) {
			$this->assertSame( 'llms.txt', SWPS_AI_Bots::llms_file_for_path( '/llms.txt', $home ) );
			$this->assertSame( 'llms-full.txt', SWPS_AI_Bots::llms_file_for_path( '/llms-full.txt', $home ) );
			$this->assertSame( '', SWPS_AI_Bots::llms_file_for_path( '/blog/llms.txt', $home ) );
			$this->assertSame( '', SWPS_AI_Bots::llms_file_for_path( '/llms.txt/', $home ) );
			$this->assertSame( '', SWPS_AI_Bots::llms_file_for_path( '/other.txt', $home ) );
		}
		$this->assertSame( 'llms.txt', SWPS_AI_Bots::llms_file_for_path( '/llms.txt' ) );
	}

	public function test_subdirectory_install(): void {
		foreach ( array( '/blog', '/blog/' ) as $home ) {
			$this->assertSame( 'llms.txt', SWPS_AI_Bots::llms_file_for_path( '/blog/llms.txt', $home ) );
			$this->assertSame( 'llms-full.txt', SWPS_AI_Bots::llms_file_for_path( '/blog/llms-full.txt', $home ) );
			$this->assertSame( '', SWPS_AI_Bots::llms_file_for_path( '/llms.txt', $home ) );
			$this->assertSame( '', SWPS_AI_Bots::llms_file_for_path( '/llms-full.txt', $home ) );
			$this->assertSame( '', SWPS_AI_Bots::llms_file_for_path( '/other/llms.txt', $home ) );
		}
	}
}
