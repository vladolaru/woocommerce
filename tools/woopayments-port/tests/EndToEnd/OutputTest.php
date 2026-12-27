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
		$this->type( ExitCode::USAGE, 'port', '3', '--extension' );
		$this->type( ExitCode::USAGE, 'port', '3', '4' );
		$this->type( ExitCode::USAGE, 'port', '3', '--dry-run=yes' );
		$this->type( ExitCode::USAGE, 'verify' );
		$this->type( ExitCode::USAGE, 'explain' );
		$this->type( ExitCode::USAGE, 'explain', 'a', 'b', 'c' );
		$this->type( ExitCode::USAGE, 'rewrite', 'a', 'b', '--export', 'c' );
		$this->compare( 'help' );
	}

	/**
	 * The commands that only look.
	 */
	public function test_looking(): void {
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
		$code = (string) file_get_contents( "{$this->on->extension}/includes/wcpay-functions.php" );
		$this->on->commit(
			$this->on->extension,
			'Break things (#8)',
			array(
				'client/a.scss'                => "a { background: url( '../assets/b.svg' ); }\n",
				'assets/b.svg'                 => '<svg/>',
				'includes/wcpay-functions.php' => "$code\nnew \\WC_Payments_Retired();\n",
			)
		);
		$this->type( ExitCode::STOPPED, 'rewrite' );
		$this->type( ExitCode::STOPPED, 'port', '8' );
		$this->on->commit( $this->on->extension, 'Repair one (#9)', array( 'includes/wcpay-functions.php' => $code ) );
		$this->type( ExitCode::OK, 'rewrite' );
		$this->compare( 'looking' );
	}

	/**
	 * Ports: a clean one, one with nothing in it, refusals of each stage, one that collides, and what `verify` says about them.
	 */
	public function test_ports(): void {
		$this->type( ExitCode::OK, 'port', '4', '--dry-run' );
		$this->type( ExitCode::OK, 'port', '4' );
		$this->type( ExitCode::OK, 'verify', 'HEAD' );
		$this->type( ExitCode::STOPPED, 'port', '4' );
		$this->type( ExitCode::OK, 'port', '5' );
		$this->type( ExitCode::OK, 'port', '6', '--json' );
		$this->edit_the_account_in_core();
		$this->type( ExitCode::NEEDS_A_PERSON, 'port', '7', '--dry-run' );
		$this->type( ExitCode::NEEDS_A_PERSON, 'port', '7' );
		$this->type( ExitCode::STOPPED, 'port', '3' );
		Folders::write( $this->on->core, array( self::ACCOUNT => "<?php\n// Resolved.\n" ) );
		$this->on->git( 'add', self::ACCOUNT );
		$this->finish();
		$this->type( ExitCode::FINDINGS, 'verify', 'HEAD' );
		$this->type( ExitCode::FINDINGS, 'verify', 'HEAD', '--json' );
		$this->on->git( 'switch', '-q', 'trunk' );
		$this->type( ExitCode::STOPPED, 'port', '3' );
		$this->type( ExitCode::STOPPED, 'verify', 'HEAD' );
		$this->on->git( 'switch', '-q', 'work' );
		$this->merge_in_the_extension(
			8,
			array(
				'client/a.scss' => "a { background: url( '../assets/b.svg' ); }\n",
				'assets/b.svg'  => "<svg/>\n",
				'docs/1.md'     => "Text\n",
				'docs/2.md'     => "Text\n",
			)
		);
		$this->type( ExitCode::OK, 'port', '8' );
		$this->type( ExitCode::OK, 'port', '4', '--force' );
		$this->type( ExitCode::FINDINGS, 'verify', 'HEAD' );
		$this->type( ExitCode::FINDINGS, 'list' );
		$this->compare( 'ports' );
	}

	/**
	 * The text for the pull request of a port. It is stored as .txt, because core's Markdown lint does not fit a text for GitHub.
	 */
	public function test_the_text_for_the_pull_request(): void {
		$this->tool( ExitCode::OK, 'port', '4' );
		$text = str_replace( array( $this->on->commits['new-class'], substr( $this->on->git( 'rev-parse', 'HEAD^' ), 0, 12 ), $this->on->git( 'rev-parse', 'HEAD' ) ), array( '<extension commit>', '<core commit>', '<port>' ), $this->content( '.git/woopayments-port-4.md' ) );
		if ( '1' === getenv( 'ACCEPT' ) ) {
			Folders::write( TinyExtension::FIXTURES . '/output', array( 'pull-request-text.txt' => $text ) );
		}
		$this->assertStringEqualsFile( TinyExtension::FIXTURES . '/output/pull-request-text.txt', $text );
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
