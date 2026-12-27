<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\EndToEnd;

use Automattic\WooCommerce\WooPaymentsPort\ExitCode;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\Folders;

/**
 * The first stage of a port: what stops it, and what it says then. Nothing has changed after any of these.
 */
final class CheckTest extends ScenarioTestCase {

	/**
	 * Runs a port that stops at Check.
	 *
	 * @param string $says         What the message has.
	 * @param string ...$arguments The arguments of `port`.
	 */
	private function stops( string $says, string ...$arguments ): void {
		$before = array( $this->on->git( 'for-each-ref' ), $this->on->git( 'status', '--porcelain' ) );
		$output = $this->tool( ExitCode::STOPPED, 'port', ...$arguments );
		$this->assertStringContainsString( "\n1 Check    stop  ", $output );
		$this->assertStringContainsString( $says, $output );
		$this->assertStringNotContainsString( '2 Convert', $output );
		$this->assertSame( $before, array( $this->on->git( 'for-each-ref' ), $this->on->git( 'status', '--porcelain' ) ) );
	}

	/**
	 * A port needs a branch of its own, and the tool prints the command to make one. No branch that the settings name gets a port,
	 * and any other one does.
	 */
	public function test_the_branch(): void {
		$this->on->git( 'switch', '-q', 'trunk' );
		$this->stops( 'This checkout is on trunk, and a port is a commit for a branch of its own. Make one: git switch -c woopayments-port/3', '3' );
		$this->on->git( 'switch', '-q', '--detach' );
		$this->stops( 'No branch is checked out here', '3' );
		$this->on->git( 'switch', '-q', 'work' );
		$this->on->set( 'pull_request_branches_in_core', array( 'trunk', 'feature/long-lived' ) );
		$this->on->git( 'switch', '-q', '-c', 'feature/long-lived' );
		$this->stops( 'This checkout is on feature/long-lived, and a port is a commit for a branch of its own. Make one: git switch -c woopayments-port/3', '3' );
		$this->on->git( 'switch', '-q', '-c', 'feature/long-lived-2' );
		$this->tool( ExitCode::OK, 'port', '3' );
	}

	/**
	 * Changes to tracked files stop it, staged or not. Files that git does not track do not.
	 */
	public function test_uncommitted_changes(): void {
		$file = 'plugins/woocommerce/woocommerce.php';
		Folders::write( $this->on->core, array( $file => "<?php\n// Changed.\n" ) );
		$this->stops( "uncommitted changes. Commit or stash them first:\n    M $file", '3' );
		$this->on->git( 'add', $file );
		$this->stops( 'uncommitted changes', '3' );
		$this->on->git( 'reset', '-q', '--hard' );
		Folders::write( $this->on->core, array( 'notes.txt' => "Mine.\n" ) );
		$this->tool( ExitCode::OK, 'port', '3' );
	}

	/**
	 * Nothing else may be under way. The commands of git say how to end it.
	 */
	public function test_something_under_way(): void {
		foreach ( array(
			'MERGE_HEAD'       => 'merge',
			'CHERRY_PICK_HEAD' => 'cherry-pick',
			'REVERT_HEAD'      => 'revert',
		) as $file => $command ) {
			Folders::write( "{$this->on->core}/.git", array( $file => $this->on->git( 'rev-parse', 'HEAD' ) . "\n" ) );
			$this->stops( "A $command is under way in this checkout. Finish it, or give it up with: git $command --abort", '3' );
			unlink( "{$this->on->core}/.git/$file" );
		}
		foreach ( array( 'rebase-merge', 'rebase-apply' ) as $folder ) {
			mkdir( "{$this->on->core}/.git/$folder" );
			$this->stops( 'A rebase is under way', '3' );
			rmdir( "{$this->on->core}/.git/$folder" );
		}
	}

	/**
	 * The same change is ported once, also when the trailer is in other letters. `--force` ports it again.
	 */
	public function test_a_change_that_is_in_core(): void {
		$this->tool( ExitCode::OK, 'port', '3' );
		$this->stops( "is already in this core history, as {$this->on->git( 'rev-parse', 'HEAD' )}. Use --force", '3' );
		$this->stops( 'already in this core history', '3', '--dry-run' );
		$message = $this->on->git( 'log', '-1', '--format=%B' );
		foreach ( array( 'woopayments-commit: ', "WOOPAYMENTS-Commit \t:" ) as $trailer ) {
			$this->on->git( 'commit', '-q', '--amend', '--cleanup=verbatim', '-m', str_replace( 'WooPayments-Commit: ', $trailer, $message ) );
			$this->stops( 'already in this core history', $this->on->commits['account'] );
		}
		$this->tool( ExitCode::OK, 'port', '3', '--force' );
	}

	/**
	 * Which change to port: by number or commit, on the extension's main line as it was last fetched. The tool does not fetch.
	 */
	public function test_which_change(): void {
		$this->stops( 'No commit of origin/develop of ../woocommerce-payments ends its subject with (#99). If the pull request is merged, run `git fetch origin` there.', '99' );
		$this->stops( 'does not have the commit nothing. Run `git fetch origin` there.', 'nothing' );
		$git = fn( string ...$words ): string => $this->on->git_in( $this->on->extension, ...$words );
		$git( 'switch', '-q', '-c', 'side' );
		$this->merge_in_the_extension( 8, array( 'client/index.js' => "// Side.\n" ) );
		$this->stops( 'If it is not, give its branch instead of the number.', '8' );
		$git( 'switch', '-q', 'develop' );

		// A merge that the clone has not fetched yet.
		$git( 'merge', '-q', '--no-ff', '-m', 'Merge the side (#9)', 'side' );
		$this->stops( 'ends its subject with (#9). If the pull request is merged, run `git fetch origin` there.', '9' );
		$this->on->git_in( $this->on->clone, 'fetch', '-q', 'origin' );
		$this->tool( ExitCode::OK, 'port', '#9' );
		$this->assertSame( '// Side.', $this->on->git( 'show', 'HEAD:plugins/woocommerce/client/woopayments/client/index.js' ), 'A merge is one change, with all that it brings.' );

		// The number of a pull request is only at the end of the subject.
		$this->on->commit( $this->on->extension, 'Follow (#10) up', array( 'client/index.js' => "// Up.\n" ) );
		$this->stops( '(#10)', '10' );
		$this->on->commit( $this->on->extension, "Trick (#11)\n\nWooPayments-Commit: {$this->on->commits['base']}", array( 'client/a.js' => "1;\n" ) );
		$this->stops( 'has a line that only this tool may write: "WooPayments-Commit:', '11' );
	}

	/**
	 * A branch is one change, from where it left the main line, whatever it merged in since. The line of this stage says which
	 * branch, whether it is merged, and since when it counts.
	 */
	public function test_a_branch(): void {
		$line = fn( string $wanted ): string => explode( '), onto core', explode( ' (', $this->tool( ExitCode::OK, 'port', $wanted, '--dry-run' ), 2 )[1] )[0];
		$last = $this->branch_in_the_extension( $this->on->commits['account'], array( 'client/a.js' => "1;\n" ), array( 'client/b.js' => "2;\n" ) );
		$main = 'merged into origin/develop of ../woocommerce-payments; the change since ';
		$from = substr( $this->on->commits['account'], 0, 12 );
		$this->assertSame( "branch origin/fix/thing, not $main$from", $line( 'origin/fix/thing' ) );
		$this->assertSame( "a branch, not $main$from", $line( $last ) );
		$this->assertSame( "a branch, not $main$from", $line( substr( $last, 0, 9 ) ) );
		$this->assertSame( 'origin/develop of ../woocommerce-payments', $line( $this->on->commits['new-class'] ) );
		$this->stops( 'A branch that you did not check out there is origin/<branch>', 'fix/thing' );

		// Merged by now, with a merge commit and with later changes: the same commits count as before.
		$this->merge_the_branch( '--no-ff' );
		$this->assertSame( "a branch, $main$from", $line( $last ) );

		// A branch that merged the main branch in starts there.
		$git = fn( string ...$words ): string => $this->on->git_in( $this->on->extension, ...$words );
		$git( 'switch', '-q', '-c', 'other', $this->on->commits['account'] );
		$this->on->commit( $this->on->extension, 'One', array( 'client/c.js' => "3;\n" ) );
		$git( 'merge', '-q', '--no-ff', '-m', 'Take the main branch', 'develop' );
		$this->on->commit( $this->on->extension, 'Two', array( 'client/d.js' => "4;\n" ) );
		$this->assertSame( "branch origin/other, not $main" . substr( $git( 'rev-parse', 'develop' ), 0, 12 ), $line( 'origin/other' ) );

		$git( 'switch', '-q', '--orphan', 'alone' );
		$alone = $this->on->commit( $this->on->extension, 'Alone', array( 'client/index.js' => "1;\n" ) );
		$this->stops( "The extension commit $alone shares no history with origin/develop of ../woocommerce-payments.", 'origin/alone' );
	}

	/**
	 * Where the clone of the extension is: the option, the environment, or the folder beside core. The message names the place.
	 */
	public function test_the_clone_of_the_extension(): void {
		$other = dirname( $this->on->core ) . '/elsewhere';
		rename( $this->on->clone, $other );
		$this->stops( 'There is no clone of the extension at ../woocommerce-payments. Clone https://github.com/Automattic/woocommerce-payments.git there, or say where yours is, with --extension=<folder>', '3' );
		$this->assertStringContainsString( "(origin/develop of $other)", $this->tool( ExitCode::OK, 'port', '3', '--dry-run', '--extension', $other ) );
		$this->on->environment['WOOPAYMENTS_PORT_EXTENSION'] = $other;
		$this->tool( ExitCode::OK, 'port', '3', '--dry-run' );
		$this->stops( 'There is no clone of the extension at /nowhere.', '3', '--extension=/nowhere' );
		$this->on->git_in( $other, 'update-ref', '-d', 'refs/remotes/origin/develop' );
		$this->stops( "The clone of the extension at $other has no origin/develop.", '3' );
	}

	/**
	 * Without the import there is nothing to port to. A change that only adds files would fit, and be wrong.
	 */
	public function test_a_core_without_the_import(): void {
		$this->merge_in_the_extension( 8, array( 'client/new.js' => "1;\n" ) );
		$this->on->git( 'switch', '-q', '-c', 'before-the-import', 'trunk~1' );
		$this->stops( "does not have WooPayments' code yet", '8' );
		$this->assertStringContainsString( "This core does not have WooPayments' code yet.", $this->tool( ExitCode::OK, 'list' ) );
	}

	/**
	 * What `doctor` checks for a port stops it too: another parser can read code in another way.
	 */
	public function test_what_the_tool_needs(): void {
		$lock = 'tools/woopayments-port/composer.lock';
		$good = $this->content( $lock );
		$this->on->commit( $this->on->core, 'Another parser', array( $lock => (string) preg_replace( '/("name": "nikic\/php-parser",\s*"version": ")[^"]+/', '${1}v0.0.1', $good ) ) );
		$this->stops( 'The PHP parser is not the one in composer.lock', '3' );
		$this->on->commit(
			$this->on->core,
			'Break a file',
			array(
				$lock => $good,
				'tools/woopayments-port/data/reference-exceptions.json' => '{',
			)
		);
		$this->stops( 'reference-exceptions.json', '3' );
	}

	/**
	 * In a clone with only the newest commits, the tool cannot see what was ported before, so it does not answer.
	 */
	public function test_a_shallow_checkout(): void {
		$this->on->git( 'push', '-q', 'origin', 'work' );
		$folder = dirname( $this->on->core );
		$this->on->git( 'clone', '-q', '--depth', '1', '--branch', 'work', "file://$folder/origin.git", "$folder/shallow" );
		symlink( "{$this->on->core}/tools/woopayments-port/vendor", "$folder/shallow/tools/woopayments-port/vendor" );
		symlink( "{$this->on->core}/node_modules", "$folder/shallow/node_modules" );
		foreach ( array( array( 'list' ), array( 'port', '4' ) ) as $command ) {
			[ $status, $output ] = $this->on->process( array( PHP_BINARY, "$folder/shallow/tools/woopayments-port/bin/woopayments-port", ...$command ) );
			$this->assertSame( ExitCode::STOPPED, $status, $output );
			$this->assertStringContainsString( 'git fetch --unshallow', $output );
		}
	}
}
