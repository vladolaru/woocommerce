<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\EndToEnd;

use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\Folders;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\Scenario;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\TinyExtension;
use PHPUnit\Framework\TestCase;

/**
 * A test that runs the commands on two small repositories.
 */
abstract class ScenarioTestCase extends TestCase {

	/** Core path of the synthetic account class. */
	protected const ACCOUNT = 'plugins/woocommerce/src/Internal/WooPayments/Account.php';

	/**
	 * The repositories, new for every test.
	 *
	 * @var Scenario
	 */
	protected Scenario $on;

	/**
	 * What was run with type(), and what it printed.
	 *
	 * @var string
	 */
	private string $session = '';

	/**
	 * Makes the repositories, with the extension's code in core.
	 */
	protected function setUp(): void {
		$this->on = new Scenario();
		$this->on->start_with_the_code();
	}

	/**
	 * Runs the tool and checks its exit code.
	 *
	 * @param int    $status    The expected exit code.
	 * @param string ...$arguments The arguments.
	 * @return string What it printed.
	 */
	protected function tool( int $status, string ...$arguments ): string {
		[ $actual, $output ] = $this->on->tool( ...$arguments );
		$this->assertSame( $status, $actual, $output );
		return $output;
	}

	/**
	 * Runs the tool with --json.
	 *
	 * @param int    $status    The expected exit code.
	 * @param string ...$arguments The arguments.
	 * @return array<mixed> The facts.
	 */
	protected function facts( int $status, string ...$arguments ): array {
		[ $actual, $output, $json ] = $this->on->tool( ...array( ...array_values( $arguments ), '--json' ) );
		$this->assertSame( $status, $actual, $output );
		$facts = json_decode( $json, true );
		$this->assertIsArray( $facts );
		return $facts;
	}

	/**
	 * Runs a command and keeps what it prints.
	 *
	 * @param int    $status       The expected exit code.
	 * @param string ...$arguments The arguments.
	 */
	protected function type( int $status, string ...$arguments ): void {
		$this->session .= '$ bin/woopayments-port' . rtrim( ' ' . implode( ' ', $arguments ) ) . "\n" . $this->tool( $status, ...$arguments ) . "[exit code $status]\n\n";
	}

	/**
	 * Compares the session with the stored one. Commit ids and folders differ from run to run or from change to change, so
	 * each gets a number in the order in which it shows up.
	 *
	 * @param string $name Name of the stored session.
	 */
	protected function compare( string $name ): void {
		$ids  = array();
		$text = str_replace( dirname( $this->on->core ), '/folder', $this->session );
		$text = (string) preg_replace_callback(
			'/\b[0-9a-f]{12}(?:[0-9a-f]{28})?\b/',
			static function ( array $found ) use ( &$ids ): string {
				$short         = substr( $found[0], 0, 12 );
				$ids[ $short ] = $ids[ $short ] ?? count( $ids ) + 1;
				return ( 40 === strlen( $found[0] ) ? 'full-id-' : 'id-' ) . $ids[ $short ];
			},
			$text
		);
		if ( '1' === getenv( 'ACCEPT' ) ) {
			Folders::write( TinyExtension::FIXTURES . '/output', array( "$name.txt" => $text ) );
		}
		$this->assertStringEqualsFile( TinyExtension::FIXTURES . "/output/$name.txt", $text );
	}

	/**
	 * The content of a file in the core checkout.
	 *
	 * @param string $path The file.
	 */
	protected function content( string $path ): string {
		return (string) file_get_contents( "{$this->on->core}/$path" );
	}

	/**
	 * Changes a file in the last core commit, as someone could who does not want it to show.
	 *
	 * @param string      $path    The file.
	 * @param string|null $content Its new content; null removes it.
	 */
	protected function change( string $path, ?string $content ): void {
		null === $content ? unlink( "{$this->on->core}/$path" ) : Folders::write( $this->on->core, array( $path => $content ) );
		$this->on->git( 'add', '--', $path );
		$this->on->git( 'commit', '-q', '--amend', '--no-edit' );
	}

	/**
	 * Who made a core commit and who committed it, with the times.
	 *
	 * @param string $commit The commit.
	 */
	protected function people( string $commit ): string {
		return $this->on->git( 'log', '-1', '--date=raw', '--format=%an <%ae> %ad, %cn <%ce> %cd', $commit );
	}

	/**
	 * What a port says for a person to look at, as one text.
	 *
	 * @param array<mixed> $facts The facts of the port.
	 */
	protected function notes( array $facts ): string {
		return implode( "\n", array_filter( (array) $facts['for_a_person'], 'is_string' ) );
	}

	/**
	 * Makes a hand edit in core that the extension's pull request 7 will conflict with.
	 */
	protected function edit_the_account_in_core(): void {
		$code = (string) file_get_contents( "{$this->on->core}/" . self::ACCOUNT );
		$this->on->commit( $this->on->core, 'Change the country in core', array( self::ACCOUNT => str_replace( "return 'US';", "return 'GB';", $code ) ) );
	}
}
