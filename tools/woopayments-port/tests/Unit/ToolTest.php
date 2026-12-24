<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\Unit;

use Automattic\WooCommerce\WooPaymentsPort\Cli\Application;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Input;
use Automattic\WooCommerce\WooPaymentsPort\Cli\UsageError;
use Automattic\WooCommerce\WooPaymentsPort\Config;
use Automattic\WooCommerce\WooPaymentsPort\Import\HistoryStream;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\TinyExtension;
use Automattic\WooCommerce\WooPaymentsPort\ToolVersion;
use PHPUnit\Framework\TestCase;

/**
 * The command line, the history stream, and the promises of the documentation.
 */
final class ToolTest extends TestCase {

	/**
	 * Options with and without a value.
	 */
	public function test_input(): void {
		$input = Input::parse( array( '12', '--dry-run', '--branch', 'a', '--name=b' ), array( 'dry-run', 'branch=', 'name=' ) );
		$this->assertSame( array( '12' ), $input->arguments );
		$this->assertTrue( $input->has( 'dry-run' ) );
		$this->assertSame( 'a', $input->value( 'branch' ) );
		$this->assertSame( 'b', $input->value( 'name' ) );
		$this->expectException( UsageError::class );
		Input::parse( array( '--dry-rum' ), array( 'dry-run' ) );
	}

	/**
	 * Paths move, left-out files disappear, messages change by their new length, and contents are not touched.
	 */
	public function test_history_stream(): void {
		$rest   = "author A <a> 1 +0000\ncommitter A <a> 1 +0000\n";
		$before = "reset refs/x\ncommit refs/x\nmark :1\noriginal-oid abc\n{$rest}data 6\nM a b\nM 100644 111 old.php\nM 100755 222 left-out.sh\nD \"old \\303\\251.php\"\n\n";
		$after  = "reset refs/y\ncommit refs/y\nmark :1\noriginal-oid abc\n{$rest}data 9\nM a b\nabc\nM 100644 111 new.php\nD new é.php\n\n";
		$stream = new HistoryStream(
			array(
				'old.php'   => 'new.php',
				'old é.php' => 'new é.php',
			),
			static fn( string $message, string $commit ): string => $message . $commit
		);
		$this->assertSame( $after, $stream->edit( $before, 'refs/y' ) );
		$this->expectException( Stopped::class );
		$stream->edit( "commit refs/x\nN a note\n", 'refs/y' );
	}

	/**
	 * The README explains every command, and every file of the config, data and prerequisites folders.
	 */
	public function test_the_readme_is_complete(): void {
		$readme = (string) file_get_contents( TinyExtension::PACKAGE . '/README.md' );
		foreach ( array_keys( Application::COMMANDS ) as $command ) {
			$this->assertStringContainsString( "| `$command", $readme );
		}
		foreach ( array( 'config', 'data', 'prerequisites', 'templates' ) as $folder ) {
			foreach ( (array) glob( TinyExtension::PACKAGE . "/$folder/*" ) as $file ) {
				if ( 1 !== preg_match( '/name-table-pr-/', (string) $file ) ) {
					$this->assertStringContainsString( "| `$folder/" . basename( (string) $file ) . '`', $readme );
				}
			}
		}
	}

	/**
	 * The README shows the version of the tool and the known result that `doctor` checks.
	 */
	public function test_the_known_result_in_the_readme(): void {
		$known = Config::read( TinyExtension::PACKAGE . '/config/extension.json' )->map( 'known_result' );
		$this->assertStringContainsString( 'Version ' . ToolVersion::VERSION . " prints tree `{$known['tree']}` here", (string) file_get_contents( TinyExtension::PACKAGE . '/README.md' ) );
		$this->assertStringContainsString( "bin/woopayments-port rewrite {$known['commit']}\n", (string) file_get_contents( TinyExtension::PACKAGE . '/README.md' ) );
	}

	/**
	 * The architecture page names every class.
	 */
	public function test_the_architecture_page_is_complete(): void {
		$page = (string) file_get_contents( TinyExtension::PACKAGE . '/docs/ARCHITECTURE.md' );
		foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( TinyExtension::PACKAGE . '/src', \FilesystemIterator::SKIP_DOTS ) ) as $file ) {
			if ( $file instanceof \SplFileInfo ) {
				$this->assertStringContainsString( '`' . $file->getBasename( '.php' ) . '`', $page );
			}
		}
	}
}
