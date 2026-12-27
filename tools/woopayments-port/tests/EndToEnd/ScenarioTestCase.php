<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\EndToEnd;

use Automattic\WooCommerce\WooPaymentsPort\Git\Git;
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
	 * Makes the repositories, with the extension's code in core and a branch for a port.
	 */
	protected function setUp(): void {
		$this->on = new Scenario();
		$this->on->start_with_the_code();
		$this->on->git( 'switch', '-q', '-c', 'work' );
	}

	/**
	 * Removes the repositories, so that a run needs little disk and a killed one leaves little behind.
	 */
	protected function tearDown(): void {
		Folders::remove( dirname( $this->on->core ) );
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
		$this->session .= '$ tools/woopayments-port/bin/woopayments-port' . rtrim( ' ' . implode( ' ', $arguments ) ) . "\n" . $this->tool( $status, ...$arguments ) . "[exit code $status]\n\n";
	}

	/**
	 * Compares the session with the stored one. Commit ids and folders differ from run to run or from change to change, so
	 * each gets a number in the order in which it shows up. The version of git depends on the machine. Days get a word instead.
	 *
	 * @param string $name Name of the stored session.
	 */
	protected function compare( string $name ): void {
		$ids  = array();
		$text = str_replace( array( dirname( $this->on->core ), 'git ' . Git::version() ), array( '/folder', 'git 2.x' ), $this->session );
		$text = (string) preg_replace( '/\b20\d\d-\d\d-\d\d\b/', 'the-day', $text );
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
	 * A copy of the package that a test can change, with everything that its own tests need.
	 *
	 * @return string Its folder.
	 */
	protected function copy_of_the_package(): string {
		$copy = Folders::make() . '/tool';
		$this->on->process( array( 'cp', '-R', TinyExtension::PACKAGE, $copy ) );
		// In core's workspace the package has such a folder already, and its links lead nowhere from the copy.
		$this->on->process( array( 'rm', '-rf', "$copy/node_modules" ) );
		symlink( Scenario::node_modules(), "$copy/node_modules" );
		return $copy;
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
	 * What one stage says, as data.
	 *
	 * @param array<mixed> $facts The facts of the command.
	 * @param string       $name  The stage.
	 * @return array<mixed>
	 */
	protected function stage( array $facts, string $name ): array {
		foreach ( (array) $facts['stages'] as $stage ) {
			if ( is_array( $stage ) && $name === $stage['stage'] ) {
				return $stage;
			}
		}
		$this->fail( "There is no stage $name in " . json_encode( $facts ) );
	}

	/**
	 * Adds a pull request to the extension.
	 *
	 * @param int                        $number Its number.
	 * @param array<string, string|null> $files  Contents by extension path; null removes a file.
	 * @return string The commit.
	 */
	protected function merge_in_the_extension( int $number, array $files ): string {
		return $this->on->commit( $this->on->extension, "Change ($number) (#$number)", $files );
	}

	/**
	 * Makes a branch in the extension, and goes back to its main branch. The clone has it as `origin/fix/thing`.
	 *
	 * @param string                     $from  Where it starts.
	 * @param array<string, string|null> ...$steps The files of each commit.
	 * @return string The last commit.
	 */
	protected function branch_in_the_extension( string $from, array ...$steps ): string {
		$this->on->git_in( $this->on->extension, 'switch', '-q', '-c', 'fix/thing', $from );
		$last = $from;
		foreach ( array_values( $steps ) as $step => $files ) {
			$last = $this->on->commit( $this->on->extension, 'Step ' . ( $step + 1 ), $files );
		}
		$this->on->git_in( $this->on->extension, 'switch', '-q', 'develop' );
		return $last;
	}

	/**
	 * Merges that branch into the extension's main branch.
	 *
	 * @param string $how `--no-ff` for a merge commit, or `--squash` for one plain commit, as GitHub makes it.
	 * @return string The commit on the main branch.
	 */
	protected function merge_the_branch( string $how ): string {
		$this->on->git_in( $this->on->extension, 'merge', '-q', $how, ...( '--squash' === $how ? array() : array( '-m', 'Merge the thing (#8)' ) ), ...array( 'fix/thing' ) );
		return '--squash' === $how ? $this->merge_in_the_extension( 8, array() ) : $this->on->commit( $this->on->extension, 'Later (#9)', array( 'docs/later.md' => "Later.\n" ) );
	}

	/**
	 * Finishes a cherry-pick with git's own command, after a person staged their files.
	 */
	protected function finish(): void {
		$this->on->git( '-c', 'core.editor=true', 'cherry-pick', '--continue' );
	}

	/**
	 * Makes a hand edit in core that the extension's pull request 7 will conflict with.
	 */
	protected function edit_the_account_in_core(): void {
		$code = (string) file_get_contents( "{$this->on->core}/" . self::ACCOUNT );
		$this->on->commit( $this->on->core, 'Change the country in core', array( self::ACCOUNT => str_replace( "return 'US';", "return 'GB';", $code ) ) );
	}
}
