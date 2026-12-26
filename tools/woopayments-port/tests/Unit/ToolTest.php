<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\Unit;

use Automattic\WooCommerce\WooPaymentsPort\Cli\Application;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Input;
use Automattic\WooCommerce\WooPaymentsPort\Cli\UsageError;
use Automattic\WooCommerce\WooPaymentsPort\Config;
use Automattic\WooCommerce\WooPaymentsPort\Git\Git;
use Automattic\WooCommerce\WooPaymentsPort\Git\Objects;
use Automattic\WooCommerce\WooPaymentsPort\Import\HistoryStream;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\Folders;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\TinyExtension;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;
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
	 * An exit status that is not one of the answers stops the tool with git's own message. It is never taken for a "no".
	 */
	public function test_the_exit_status_of_git(): void {
		$folder = Folders::make();
		$git    = new Git( $folder, array( 'cat-file', 'commit', 'init', 'ls-tree', 'merge-base', 'rev-parse' ) );
		$people = array_fill_keys( array( 'GIT_AUTHOR_NAME', 'GIT_AUTHOR_EMAIL', 'GIT_COMMITTER_NAME', 'GIT_COMMITTER_EMAIL' ), 'a@example.invalid' );
		$git->run( array( 'init', '--quiet' ) );
		foreach ( array( 'One', 'Two' ) as $message ) {
			$git->run( array( 'commit', '--quiet', '--allow-empty', '--no-gpg-sign', "--message=$message" ), '', $people );
		}
		$this->assertSame( 0, $git->attempt( array( 'merge-base', '--is-ancestor', 'HEAD^', 'HEAD' ), array( 0, 1 ) )[0] );
		$this->assertSame( 1, $git->attempt( array( 'merge-base', '--is-ancestor', 'HEAD', 'HEAD^' ), array( 0, 1 ) )[0] );
		$this->assertNull( $git->id( 'nothing' ) );
		$this->assertNull( $git->show( 'HEAD', 'nothing' ) );
		$gone = str_repeat( 'a', 40 );
		foreach (
			array(
				'an unknown commit is no "no"'     => static fn() => $git->attempt( array( 'merge-base', '--is-ancestor', $gone, 'HEAD' ), array( 0, 1 ) ),
				'an unknown tree is no empty tree' => static fn() => $git->show( $gone, 'a.php' ),
				'a status that nobody asked about' => static fn() => $git->run( array( 'merge-base', '--is-ancestor', 'HEAD', 'HEAD^' ) ),
			) as $what => $call
		) {
			try {
				$call();
				$this->fail( $what );
			} catch ( Stopped $e ) {
				$this->assertStringContainsString( " failed in $folder:\n", $e->getMessage(), $what );
			}
		}
	}

	/**
	 * A full disk makes PHP write a part of a file and go on. The tool stops, and leaves no part behind. A limit on the
	 * size of a file stands in for the disk.
	 */
	public function test_a_disk_that_is_full(): void {
		$folder = Folders::make();
		$code   = '[ , $package, $folder ] = $argv; require "$package/vendor/autoload.php"; $long = str_repeat( "x", 20000 ); exec( "git init -q " . escapeshellarg( "$folder/core" ) ); $core = new Automattic\WooCommerce\WooPaymentsPort\Git\Core( "$folder/core" );'
			. ' foreach ( array( fn() => $core->objects->write( array( $long ) ), fn() => $core->git->run( array( "hash-object", "--stdin" ), $long ) ) as $call ) {'
			. ' try { $call(); echo "went on\n"; } catch ( Automattic\WooCommerce\WooPaymentsPort\Stopped $e ) { echo $e->getMessage(), "\n"; } }'
			. ' echo count( glob( "$folder/tmp/woopayments-port-*" ) ), " parts left\n";';
		$this->assertMatchesRegularExpression( '~^Only a part of \S+/0 could be written\. Is the disk full\?\nOnly a part of the input for git could be written\. Is the disk full\?\n0 parts left\n$~D', (string) shell_exec( implode( ' ', array_map( 'escapeshellarg', array( 'bash', '-c', "trap '' XFSZ; mkdir \"\$3/tmp\"; export TMPDIR=\"\$3/tmp\"; ulimit -f 8; exec \"$0\" -d display_errors=0 -r \"$1\" -- \"$2\" \"$3\" 2>/dev/null", PHP_BINARY, $code, TinyExtension::PACKAGE, $folder ) ) ) ) );
	}

	/**
	 * The ids that `doctor` works out are the ones that git gives, also where the order of names is easy to get wrong.
	 */
	public function test_ids_without_writing(): void {
		$git = new Git( Folders::make(), array( 'init', ...Objects::COMMANDS ) );
		$git->run( array( 'init', '--quiet' ) );
		$objects  = new Objects( $git );
		$contents = array();
		foreach ( array( 'b/c/d.php', 'b/c.php', 'b.php', 'b-c', 'b/c-d', 'a', '1/10', '1/9', 'B', 'z é/x' ) as $path ) {
			$contents[ $path ] = "Text of $path\n";
		}
		$contents['empty'] = '';
		$ids               = $objects->write( $contents );
		$this->assertSame( $ids, array_map( Objects::file_id( ... ), $contents ) );
		$files = array();
		foreach ( $ids as $path => $id ) {
			$files[ $path ] = array(
				'mode' => 'a' === $path ? '100755' : '100644',
				'id'   => $id,
			);
		}
		$this->assertSame( $objects->tree( $files ), Objects::tree_id( $files ) );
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
		$this->assertStringContainsString( 'Version ' . substr( Toolkit::VERSION, strlen( 'woopayments-port ' ) ) . " prints tree `{$known['tree']}` here", (string) file_get_contents( TinyExtension::PACKAGE . '/README.md' ) );
		$this->assertStringContainsString( "bin/woopayments-port rewrite {$known['commit']}\n", (string) file_get_contents( TinyExtension::PACKAGE . '/README.md' ) );
	}

	/**
	 * The architecture page names every folder of the code.
	 */
	public function test_the_architecture_page_is_complete(): void {
		$page = (string) file_get_contents( TinyExtension::PACKAGE . '/docs/ARCHITECTURE.md' );
		foreach ( (array) glob( TinyExtension::PACKAGE . '/src/*', GLOB_ONLYDIR ) as $folder ) {
			$this->assertStringContainsString( '| `' . substr( (string) $folder, strlen( TinyExtension::PACKAGE . '/src/' ) ) . '` |', $page );
		}
	}
}
