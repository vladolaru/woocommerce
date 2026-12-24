<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\EndToEnd;

use Automattic\WooCommerce\WooPaymentsPort\Cli\Application;
use Automattic\WooCommerce\WooPaymentsPort\ExitCode;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\Folders;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\TinyExtension;

/**
 * What every command prints, word for word. People decide by these texts, so a change in one needs a look at
 * tests/fixtures/output. `ACCEPT=1 composer test` writes the files again.
 */
final class OutputTest extends ScenarioTestCase {

	/**
	 * The help, and wrong command lines.
	 */
	public function test_help(): void {
		$this->type( ExitCode::OK );
		foreach ( array( 'help', '--help', '-h' ) as $word ) {
			$this->assertSame( $this->on->tool()[2], $this->on->tool( $word )[2] );
		}
		$this->type( ExitCode::USAGE, 'something' );
		foreach ( array_keys( Application::COMMANDS ) as $command ) {
			$this->type( ExitCode::OK, $command, '--help' );
		}
		$this->type( ExitCode::USAGE, 'port', '3', '--something' );
		$this->type( ExitCode::USAGE, 'port', '3', '--branch' );
		$this->type( ExitCode::USAGE, 'port', '3', '4' );
		$this->type( ExitCode::USAGE, 'port', '3', '--dry-run=yes' );
		foreach ( array( array( '3' ), array( '--dry-run' ), array( '--branch-of', 'x' ), array( '--branch=x' ), array( '--force' ) ) as $extra ) {
			$this->type( ExitCode::USAGE, 'port', '--continue', ...$extra );
		}
		$this->type( ExitCode::USAGE, 'verify' );
		$this->type( ExitCode::USAGE, 'explain' );
		$this->type( ExitCode::USAGE, 'explain', 'a', 'b', 'c' );
		$this->type( ExitCode::USAGE, 'rewrite', 'a', 'b', '--export', 'c' );
		$this->type( ExitCode::USAGE, 'import', '--dry-run', '--practice' );
		$this->compare( 'help' );
	}

	/**
	 * The commands that only look.
	 */
	public function test_looking(): void {
		$this->on->environment['WOOPAYMENTS_PORT_WORKSHOP'] = dirname( $this->on->core ) . '/new';
		$this->type( ExitCode::FINDINGS, 'doctor' );
		$this->type( ExitCode::OK, 'list' );
		$this->type( ExitCode::OK, 'list', '--json' );
		$this->type( ExitCode::OK, 'doctor' );
		Folders::write( $this->on->core, array( 'plugins/woocommerce/woocommerce.php' => "<?php\n// Changed.\n" ) );
		$this->type( ExitCode::FINDINGS, 'doctor', '--json' );
		$this->on->git( 'checkout', '-q', '.' );
		$this->type( ExitCode::OK, 'explain', self::ACCOUNT, $this->on->commits['base'] );
		$this->type( ExitCode::OK, 'explain', 'includes/class-wc-payments-fee-service.php' );
		$this->type( ExitCode::OK, 'explain', 'woocommerce-payments.php', '--json' );
		$this->type( ExitCode::OK, 'explain', 'client/index.js' );
		$this->type( ExitCode::STOPPED, 'explain', 'package.json' );
		$this->type( ExitCode::OK, 'rewrite', $this->on->commits['base'], $this->on->commits['new-class'] );
		$this->type( ExitCode::OK, 'rewrite', '--json' );
		$this->on->commit(
			$this->on->extension,
			'Break things (#8)',
			array(
				'client/a.scss'                => "a { background: url( '../assets/b.svg' ); }\n",
				'assets/b.svg'                 => '<svg/>',
				'includes/wcpay-functions.php' => file_get_contents( "{$this->on->extension}/includes/wcpay-functions.php" ) . "\nnew \\WC_Payments_Retired();\n",
			)
		);
		$this->type( ExitCode::OK, 'rewrite' );
		$this->type( ExitCode::STOPPED, 'port', '8' );
		$this->compare( 'looking' );
	}

	/**
	 * Ports: a clean one, one with nothing in it, one with conflicts, and one too many.
	 */
	public function test_ports(): void {
		$files = array(
			'client/a.scss' => "a { background: url( '../assets/b.svg' ); }\n",
			'assets/b.svg'  => "<svg/>\n",
		);
		$last  = $this->on->commit( $this->on->extension, 'Many files (#8)', $files + array_fill_keys( array( 'docs/1.md', 'docs/2.md', 'docs/3.md', 'docs/4.md', 'docs/5.md', 'docs/6.md' ), "Text\n" ) );
		$this->type( ExitCode::OK, 'port', '8', '--dry-run' );
		$this->type( ExitCode::OK, 'port', '8', '--branch', 'many' );
		$this->on->git( 'switch', '-q', 'trunk' );
		$this->on->git_in( $this->on->extension, 'reset', '-q', '--hard', "$last^" );
		$this->on->commit( $this->on->extension, 'Too new, see #9999999', array( 'client/index.js' => "3;\n" ) );
		$this->type( ExitCode::OK, 'port', $this->on->git_in( $this->on->extension, 'rev-parse', 'HEAD' ), '--dry-run', '--markdown' );
		$this->type( ExitCode::OK, 'port', '4', '--dry-run', '--markdown' );
		$this->type( ExitCode::OK, 'port', '4', '--dry-run' );
		$this->type( ExitCode::OK, 'port', '4', '--json' );
		$this->type( ExitCode::OK, 'verify', 'HEAD' );
		$this->type( ExitCode::OK, 'verify', 'HEAD', '--json' );
		$this->type( ExitCode::OK, 'port', '5' );
		$this->type( ExitCode::OK, 'port', '6', '--markdown' );
		$this->edit_the_account_in_core();
		$this->type( ExitCode::NEEDS_A_PERSON, 'port', '7', '--dry-run' );
		$this->type( ExitCode::NEEDS_A_PERSON, 'port', '7' );
		$this->type( ExitCode::FINDINGS, 'doctor' );
		$this->type( ExitCode::STOPPED, 'port', '3' );
		$this->type( ExitCode::STOPPED, 'port', '--continue' );
		$this->on->git( 'add', self::ACCOUNT );
		$this->type( ExitCode::STOPPED, 'port', '--continue' );
		Folders::write( $this->on->core, array( self::ACCOUNT => "<?php\n// Resolved.\n" ) );
		$this->type( ExitCode::STOPPED, 'port', '--continue' );
		$this->on->git( 'add', self::ACCOUNT );
		$this->on->git( 'switch', '-q', '--detach' );
		$this->type( ExitCode::STOPPED, 'port', '--continue' );
		$this->on->git( 'switch', '-q', 'woopayments-port/7' );
		$this->type( ExitCode::OK, 'port', '--continue', '--markdown' );
		$this->type( ExitCode::FINDINGS, 'verify', 'HEAD' );
		$this->type( ExitCode::STOPPED, 'port', '4', '--branch', 'again' );
		$this->type( ExitCode::OK, 'port', '4', '--branch', 'again', '--force' );
		$this->on->commit( $this->on->core, "Port 4 again\n\nWooPayments-Commit: {$this->on->commits['new-class']}", array( 'plugins/woocommerce/x.txt' => "x\n" ) );
		$this->type( ExitCode::FINDINGS, 'list' );
		$this->compare( 'ports' );
	}

	/**
	 * The list of pull request numbers, with a stand-in for GitHub: this package never asks GitHub in a test.
	 */
	public function test_pull_request_numbers(): void {
		$list          = 'tools/woopayments-port/data/pull-numbers.json';
		$old           = $this->content( $list );
		$this->on->php = array( '-d', 'auto_prepend_file=' . TinyExtension::PACKAGE . '/tests/Support/github-stand-in.php' );
		$this->type( ExitCode::OK, 'pull-requests', '--dry-run' );
		$this->assertSame( $old, $this->content( $list ) );
		$this->type( ExitCode::OK, 'pull-requests' );
		$new = (array) json_decode( $this->content( $list ), true );
		$this->assertSame( array( 1000002, 1000001 ), array( $new['highest'] ?? 0, array_slice( (array) ( $new['pulls'] ?? array() ), -2 )[0] ) );
		$this->type( ExitCode::OK, 'pull-requests', '--json' );
		$this->on->environment['GITHUB_STAND_IN'] = 'down';
		$this->type( ExitCode::STOPPED, 'pull-requests' );
		$this->on->environment['GITHUB_STAND_IN'] = 'message';
		$this->type( ExitCode::STOPPED, 'pull-requests' );
		$this->compare( 'pull-requests' );
	}
}
