<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\EndToEnd;

use Automattic\WooCommerce\WooPaymentsPort\ExitCode;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\Folders;

/**
 * Ports, from the command to the commit.
 */
final class PortTest extends ScenarioTestCase {

	/**
	 * A change that applies: one commit on a new branch, by the original author, with the reference and trailers.
	 */
	public function test_a_clean_port(): void {
		$before = $this->on->git( 'rev-parse', 'HEAD' );
		$output = $this->tool( ExitCode::OK, 'port', '3' );
		$this->assertStringContainsString( 'git push -u origin', $output );
		$this->assertSame( 'woopayments-port/3', $this->on->git( 'branch', '--show-current' ) );
		$this->assertSame( $before, $this->on->git( 'rev-parse', 'HEAD^' ) );
		$this->assertSame( 'Ext Author <author@example.invalid> 1700000180 +0100, Core Developer <developer@example.invalid> 1800000000 +0000', $this->people( 'HEAD' ) );
		$this->assertMatchesRegularExpression(
			"~^Use another country \(https://redirect\.github\.com/Automattic/woocommerce-payments/pull/3\)\n\nThanks someone\.\n\n"
			. "Co-authored-by: Second Author <second@example\.invalid>\nWooPayments-PR: https://redirect\.github\.com/Automattic/woocommerce-payments/pull/3\n"
			. "WooPayments-Commit: {$this->on->commits['account']}\nWooPayments-Tool: woopayments-port [\d.]+ \([0-9a-f]{12}\)$~D",
			$this->on->git( 'log', '-1', '--format=%B' )
		);
		$this->assertSame( self::ACCOUNT . "\nplugins/woocommerce/changelog/woopayments-3", $this->sorted( $this->on->git( 'diff', '--name-only', 'HEAD^' ) ) );
		$this->assertStringContainsString( "return 'CA';", $this->on->git( 'show', 'HEAD:' . self::ACCOUNT ) );
		$this->assertStringContainsString( "Type: dev\nComment: WooPayments (new in this release): Use another country", $this->on->git( 'show', 'HEAD:plugins/woocommerce/changelog/woopayments-3' ) );
	}

	/**
	 * After the first release with the built-in, the extension's changelog entry is copied.
	 */
	public function test_the_changelog_entry_after_the_release(): void {
		$this->on->set( 'released_in_core', true );
		$this->tool( ExitCode::OK, 'port', '3' );
		$this->assertSame( "Significance: patch\nType: fix\n\nUse the right country.", $this->on->git( 'show', 'HEAD:plugins/woocommerce/changelog/woopayments-3' ) );
		$output = $this->tool( ExitCode::OK, 'port', '4' );
		$this->assertStringContainsString( 'no changelog entries, so none was copied', $output );
	}

	/**
	 * A new class gets a proposed name, in a table file of its own that is part of the port.
	 */
	public function test_a_new_class(): void {
		$facts = $this->facts( ExitCode::OK, 'port', '4' );
		$row   = array(
			'name' => 'FeeService',
			'file' => 'includes/class-wc-payments-fee-service.php',
			'how'  => 'rules',
		);
		$this->assertSame( array( 'WC_Payments_Fee_Service' => $row ), $facts['proposed_names'] );
		$this->assertSame( array( 'New classes got names from the written rules. Review the new name table rows like code; a name cannot change later.' ), $facts['for_a_person'] );
		$this->assertStringContainsString( '"WC_Payments_Fee_Service": { "name": "FeeService"', $this->on->git( 'show', 'HEAD:tools/woopayments-port/data/name-table-pr-4.json' ) );
		$this->assertStringContainsString( '"source": "Classes that extension pull request 4 adds."', $this->on->git( 'show', 'HEAD:tools/woopayments-port/data/name-table-pr-4.json' ) );
		$this->assertStringContainsString( 'class FeeService', $this->on->git( 'show', 'HEAD:plugins/woocommerce/src/Internal/WooPayments/FeeService.php' ) );
	}

	/**
	 * A template goes to core's templates. When a port adds or changes one, its version becomes WooCommerce's, and `verify`
	 * finds the same. Other ports leave it alone.
	 */
	public function test_a_template_gets_the_version_of_core(): void {
		$source   = 'plugins/woocommerce/includes/class-woocommerce.php';
		$template = 'emails/customer-receipt.php';
		$code     = "<?php\n/**\n * A receipt.\n *\n * @version 1.0.0\n */\n\n// See @version 1.0.0.\necho 'one';\n";
		$add      = $this->on->commit( $this->on->extension, 'Add a receipt (#8)', array( "templates/$template" => $code ) );
		$change   = $this->on->commit( $this->on->extension, 'Change the receipt (#9)', array( "templates/$template" => str_replace( 'one', 'two', $code ) ) );
		$this->assertStringContainsString( "cannot read that in $source", $this->tool( ExitCode::STOPPED, 'port', $add ) );
		foreach ( array(
			'11.6.0' => $add,
			'11.7.0' => $change,
		) as $version => $commit ) {
			$this->on->commit( $this->on->core, "Start $version", array( $source => "<?php\nclass WooCommerce {\n\tpublic \$version = '$version-dev';\n}\n" ) );
			$facts = $this->facts( ExitCode::OK, 'port', $commit );
			$this->assertStringContainsString( "The @version of these templates is now $version, WooCommerce's version below this port: plugins/woocommerce/templates/$template.", $this->notes( $facts ) );
			$this->assertSame( trim( str_replace( array( ' * @version 1.0.0', $commit === $change ? 'one' : 'none' ), array( " * @version $version", 'two' ), $code ) ), $this->on->git( 'show', "HEAD:plugins/woocommerce/templates/$template" ) );
			$this->tool( ExitCode::OK, 'verify', 'HEAD' );
		}
		$this->assertStringNotContainsString( '@version', $this->notes( $this->facts( ExitCode::OK, 'port', '3' ) ) );
		$this->change( "plugins/woocommerce/templates/$template", $code );
		$this->assertStringContainsString( ' * @version 1.0.0', $this->tool( ExitCode::FINDINGS, 'verify', 'HEAD' ) );
	}

	/**
	 * A port names only the classes its own change adds. For others it says that an earlier change is not ported. Two ports made
	 * side by side can then be merged, in any order, and everything keeps working.
	 */
	public function test_two_ports_side_by_side(): void {
		$extension = $this->on->extension;
		$tax       = $this->on->commit( $extension, 'Add another service (#8)', array( 'includes/class-wc-payments-tax-service.php' => "<?php\n/**\n * Taxes.\n */\n\nclass WC_Payments_Tax_Service {\n}\n" ) );
		$facts     = $this->facts( ExitCode::OK, 'port', '8' );
		$this->assertSame( array( 'WC_Payments_Tax_Service' ), array_keys( (array) $facts['proposed_names'] ) );
		$this->assertStringContainsString( 'this change does not add them: WC_Payments_Fee_Service (includes/class-wc-payments-fee-service.php). They come from an earlier extension change that is not ported.', $this->notes( $facts ) );
		$this->assertStringNotContainsString( 'Fee_Service', $this->on->git( 'show', 'HEAD:tools/woopayments-port/data/name-table-pr-8.json' ) );
		$this->tool( ExitCode::OK, 'verify', 'HEAD' );

		$this->on->git( 'switch', '-q', 'trunk' );
		$this->tool( ExitCode::OK, 'port', '4' );
		$this->on->git( 'switch', '-q', 'trunk' );
		$this->on->git( 'merge', '-q', '--no-ff', '-m', 'Merge one', 'woopayments-port/8' );
		$this->on->git( 'merge', '-q', '--no-ff', '-m', 'Merge the other', 'woopayments-port/4' );
		$this->tool( ExitCode::OK, 'rewrite', $tax );
		$this->tool( ExitCode::OK, 'verify', 'woopayments-port/8' );
		$this->tool( ExitCode::OK, 'verify', 'woopayments-port/4' );
		$this->tool( ExitCode::OK, 'port', '3' );
	}

	/**
	 * Changes that touch no code core carries make no commit, and the report says what was left out.
	 */
	public function test_nothing_to_port(): void {
		$before = $this->on->git( 'for-each-ref' );
		$facts  = $this->facts( ExitCode::OK, 'port', '6' );
		$this->assertSame( 'nothing to port', $facts['result'] );
		$this->assertSame( array( 'dependency manifests; decide whether core needs the same change' => array( 'package.json' ) ), $facts['not_ported'] );
		$facts = $this->facts( ExitCode::OK, 'port', $this->on->commits['removed-only'] );
		$this->assertSame( 'nothing to port', $facts['result'] );
		$this->assertSame( $before, $this->on->git( 'for-each-ref' ) );
	}

	/**
	 * A conflict: the tool stops, a person resolves it, --continue commits, and the check shows the person's part.
	 */
	public function test_a_conflict(): void {
		$this->edit_the_account_in_core();
		$this->assertStringContainsString( '- Conflict (contents), for a person to resolve: `' . self::ACCOUNT . '`.', $this->tool( ExitCode::NEEDS_A_PERSON, 'port', '7', '--dry-run', '--markdown' ) );
		$facts = $this->facts( ExitCode::NEEDS_A_PERSON, 'port', '7' );
		$this->assertSame( array( 'needs a person', array( self::ACCOUNT => 'contents' ) ), array( $facts['result'], $facts['conflicts'] ) );
		$file = "{$this->on->core}/" . self::ACCOUNT;
		$this->assertMatchesRegularExpression( '/^<<<<<<< HEAD\n.*^>>>>>>> \w+ \(WooPayments 7\)$/ms', (string) file_get_contents( $file ), 'The marks say which side is which.' );
		$this->assertStringContainsString( 'still have conflicts', $this->tool( ExitCode::STOPPED, 'port', '--continue' ) );
		$this->assertStringContainsString( 'do not delete it', $this->tool( ExitCode::FINDINGS, 'doctor' ) );
		$this->assertStringContainsString( 'A port already waits on this branch, woopayments-port/7. Finish it with `port --continue`, or give it up: git switch', $this->tool( ExitCode::STOPPED, 'port', '3' ) );
		foreach ( array( '--dry-run', '--force', '--branch=x', '--branch-of=x', '7' ) as $extra ) {
			$this->assertStringContainsString( '--continue only commits the port that waits', $this->tool( ExitCode::USAGE, 'port', '--continue', $extra ) );
		}
		$this->on->git( 'add', self::ACCOUNT );
		$this->assertStringContainsString( "still have conflict marks in them. Resolve and stage them:\n" . self::ACCOUNT, $this->tool( ExitCode::STOPPED, 'port', '--continue' ) );

		$resolved = preg_replace( "/<<<<<<<.*?>>>>>>>[^\n]*\n/s", "\t\treturn 'GB'; // As decided in core.\n", (string) file_get_contents( $file ) );
		file_put_contents( $file, $resolved );
		$this->assertStringContainsString( "not staged. Run `git add` on them, or undo them:\n" . self::ACCOUNT, $this->tool( ExitCode::STOPPED, 'port', '--continue' ) );
		$this->on->git( 'add', self::ACCOUNT );
		$this->on->git( 'switch', '-q', '-c', 'somewhere-else' );
		$this->assertStringContainsString( 'Switch back to it first', $this->tool( ExitCode::STOPPED, 'port', '--continue' ) );
		$this->on->git( 'switch', '-q', 'woopayments-port/7' );
		$this->on->git( 'commit', '-q', '--allow-empty', '-m', 'A commit in between' );
		$this->assertStringContainsString( 'right on top of the commit it started from', $this->tool( ExitCode::STOPPED, 'port', '--continue' ) );
		$this->tool( ExitCode::NEEDS_A_PERSON, 'port', '3', '--dry-run' ); // Committed by hand, so nothing waits here now.
		$this->on->git( 'reset', '-q', '--soft', 'HEAD^' );
		$waits = dirname( $this->on->core ) . '/workshops/*/pending.json';
		$note  = implode( '', (array) glob( $waits ) );
		$json  = (string) file_get_contents( $note );
		$this->assertStringContainsString( 'Changed by hand: ' . self::ACCOUNT . "\n", $this->tool( ExitCode::OK, 'port', '--continue' ) );
		// Once more, for the facts.
		file_put_contents( $note, $json );
		$this->on->git( 'reset', '-q', '--soft', 'HEAD^' );
		$facts = $this->facts( ExitCode::OK, 'port', '--continue' );
		$this->assertSame( array( self::ACCOUNT ), $facts['changed_by_hand'] );
		$this->assertStringContainsString( '(safe to delete)', $this->tool( ExitCode::OK, 'doctor' ) );
		$text = (string) file_get_contents( implode( '', (array) glob( dirname( $this->on->core ) . '/workshops/*/pull-request-*.md' ) ) );
		$this->assertStringContainsString( '- Conflict (contents), resolved by a person: `' . self::ACCOUNT . '`.', $text );
		$this->assertSame( 'Ext Author <author@example.invalid> 1700000420 +0100, Core Developer <developer@example.invalid> 1800000000 +0000', $this->people( 'HEAD' ) );
		$this->assertIsString( $facts['commit_message'] );
		$this->assertStringContainsString( "\n\n# Why\n\n\nIt is closer.\n\nWooPayments-PR: ", $facts['commit_message'] );
		$this->assertSame( trim( $facts['commit_message'] ), $this->on->git( 'log', '-1', '--format=%B' ), 'Git does not clean up the message.' );
		$output = $this->tool( ExitCode::FINDINGS, 'verify', 'HEAD' );
		$this->assertStringContainsString( 'conflict, resolved by a person: contents', $output );
		$this->assertStringContainsString( "+\t\treturn 'GB'; // As decided in core.", $output );
	}

	/**
	 * The printed command gives a port up, also when it started without a branch.
	 */
	public function test_giving_up(): void {
		$this->edit_the_account_in_core();
		$head = $this->on->git( 'rev-parse', 'HEAD' );
		foreach ( array( 'trunk', 'HEAD' ) as $start ) {
			$this->on->git( ...( 'HEAD' === $start ? array( 'switch', '-q', '--detach' ) : array( 'switch', '-q', $start ) ) );
			if ( 1 !== preg_match( '/^To give up instead: git (switch .*) && git (branch .*)$/m', $this->tool( ExitCode::NEEDS_A_PERSON, 'port', '7' ), $found ) ) {
				$this->fail( 'There is no such command.' );
			}
			foreach ( array( $found[1], $found[2] ) as $command ) {
				$this->on->git( ...explode( ' ', str_replace( "'", '', $command ) ) );
			}
			$this->assertStringContainsString( '(safe to delete)', $this->tool( ExitCode::OK, 'doctor' ) );
			$this->assertStringContainsString( 'No port is waiting', $this->tool( ExitCode::STOPPED, 'port', '--continue' ) );
			$this->assertSame( array( $start, $head, '' ), array( $this->on->git( 'rev-parse', '--abbrev-ref', 'HEAD' ), $this->on->git( 'rev-parse', 'HEAD' ), $this->on->git( 'status', '--porcelain' ) ) );
		}
	}

	/**
	 * An unmerged branch is ported as one commit. A merge commit is refused, with what to do instead.
	 */
	public function test_an_unmerged_branch(): void {
		$extension = $this->on->extension;
		$this->on->git_in( $extension, 'switch', '-q', '-c', 'feature', $this->on->commits['account'] );
		$this->on->commit( $extension, 'First step', array( 'client/new.js' => "1;\n" ) );
		$last = $this->on->commit( $extension, 'Second step', array( 'client/new.js' => "2;\n" ) );
		$this->on->git_in( $extension, 'switch', '-q', 'develop' );
		$this->tool( ExitCode::OK, 'port', '--branch-of', $last );
		$this->assertSame( '2;', $this->on->git( 'show', 'HEAD:plugins/woocommerce/client/woopayments/new.js' ) );
		$this->assertStringContainsString( "WooPayments-Commit: $last\nWooPayments-Since: {$this->on->commits['account']}\n", $this->on->git( 'log', '-1', '--format=%B' ) );
		$this->on->git_in( $extension, 'merge', '-q', '--no-ff', '-m', 'Merge the feature', 'feature' );
		$this->assertStringContainsString( '--branch-of', $this->tool( ExitCode::STOPPED, 'port', $this->on->git_in( $extension, 'rev-parse', 'develop' ) ) );
	}

	/**
	 * A port of a branch that is merged by now covers the same commits as before the merge. A commit of the main branch is not
	 * a branch, and a name that git would read as something else is no name for one.
	 */
	public function test_where_a_branch_starts(): void {
		$extension = $this->on->extension;
		$this->on->git_in( $extension, 'switch', '-q', '-c', 'feature', $this->on->commits['account'] );
		$this->on->commit( $extension, 'First step', array( 'client/new.js' => "1;\n" ) );
		$last = $this->on->commit( $extension, 'Second step', array( 'client/other.js' => "2;\n" ) );
		$this->on->git_in( $extension, 'switch', '-q', 'develop' );
		$this->on->git_in( $extension, 'merge', '-q', '--no-ff', '-m', 'Merge the feature', 'feature' );
		$this->on->commit( $extension, 'Later', array( 'client/later.js' => "3;\n" ) );
		$this->assertStringContainsString( "is a commit of the extension's main branch, not of a branch", $this->tool( ExitCode::STOPPED, 'port', '--branch-of', $this->on->commits['account'] ) );
		foreach ( array( '-x', 'HEAD' ) as $name ) {
			$this->assertStringContainsString( 'cannot be the name of a branch', $this->tool( ExitCode::STOPPED, 'port', '3', '--branch', $name ) );
		}
		$this->tool( ExitCode::OK, 'port', '--branch-of', $last );
		$this->assertSame( "client/woopayments/new.js\nclient/woopayments/other.js", $this->on->git( 'diff', '--name-only', '--relative=plugins/woocommerce', 'HEAD^', 'HEAD', '--', ':*/client/*' ) );
		$this->assertStringContainsString( "from {$this->on->commits['account']} to $last, all commits of a branch.", $this->tool( ExitCode::OK, 'verify', 'HEAD' ) );
	}

	/**
	 * A change that makes carried code use removed code stops, with the place. So does the check of such a commit.
	 */
	public function test_a_port_cannot_bring_in_a_use_of_removed_code(): void {
		$path = 'includes/wcpay-functions.php';
		$code = (string) file_get_contents( "{$this->on->extension}/$path" );
		$this->on->commit( $this->on->extension, 'Use retired code (#8)', array( $path => "$code\nnew \\WC_Payments_Retired();\n" ) );
		$this->on->commit( $this->on->extension, 'Change it (#9)', array( $path => "$code\nnew \\WC_Payments_Retired( 1 );\n" ) );
		foreach ( array( array( 'port', '8' ), array( 'port', '8', '--dry-run' ) ) as $command ) {
			$output = $this->tool( ExitCode::STOPPED, ...$command );
			$this->assertStringContainsString( "class WC_Payments_Retired from includes/retired/class-wc-payments-retired.php\n  $path line 17: new \\WC_Payments_Retired();\n", $output );
			$this->assertStringContainsString( '"removed_code" in config/exceptions.json', $output );
		}
		// The next change has the same use before and after, so it adds none.
		$this->tool( ExitCode::NEEDS_A_PERSON, 'port', '9', '--dry-run' );
	}

	/**
	 * A reference that a port breaks outside PHP is on the list for a person.
	 */
	public function test_a_broken_reference_outside_php(): void {
		$this->on->commit(
			$this->on->extension,
			'Add an image (#8)',
			array(
				'client/a.scss' => "a { background: url( '../assets/b.svg' ); }\n",
				'assets/b.svg'  => '<svg/>',
			)
		);
		$words = 'The tool does not correct these places.';
		$this->assertStringContainsString( "client/a.scss line 1: a { background: url( '../assets/b.svg' ); }\n    leads to assets/b.svg in the extension", $this->tool( ExitCode::OK, 'port', '8', '--dry-run' ) );
		$this->assertStringContainsString( $words, $this->tool( ExitCode::OK, 'port', '8', '--dry-run', '--markdown' ) );
		$this->assertStringNotContainsString( $words, $this->tool( ExitCode::OK, 'port', '3', '--dry-run' ) );
	}

	/**
	 * The mode of a file comes along: a script that can run, and a link, which is never read as code.
	 */
	public function test_file_modes(): void {
		$path = 'includes/wcpay-functions.php';
		chmod( "{$this->on->extension}/$path", 0755 );
		symlink( 'wcpay-functions.php', "{$this->on->extension}/includes/link.php" );
		$this->on->commit( $this->on->extension, 'Change modes (#8)', array( $path => file_get_contents( "{$this->on->extension}/$path" ) . "new \\WC_Payments_Account();\n" ) );
		$this->tool( ExitCode::OK, 'port', '8' );
		$folder = 'plugins/woocommerce/includes/woopayments';
		$this->assertStringStartsWith( '100755 ', $this->on->git( 'ls-tree', 'HEAD', "$folder/wcpay-functions.php" ) );
		$this->assertStringStartsWith( '120000 ', $this->on->git( 'ls-tree', 'HEAD', "$folder/link.php" ) );
		$this->assertSame( 'wcpay-functions.php', $this->on->git( 'show', "HEAD:$folder/link.php" ) );
	}

	/**
	 * The notes for a person: the main file changed, and a number in the message is not on the list.
	 */
	public function test_the_notes(): void {
		$main = 'woocommerce-payments.php';
		$this->on->commit( $this->on->extension, "Start earlier (#9)\n\nSee #99.", array( $main => file_get_contents( "{$this->on->extension}/$main" ) . "// More.\n" ) );
		$notes = $this->notes( $this->facts( ExitCode::OK, 'port', '9' ) );
		$this->assertStringContainsString( "The extension's main file ($main) changed.", $notes );
		$this->assertStringContainsString( 'The message names 99, which data/pull-numbers.json does not cover', $notes );
		$this->assertStringNotContainsString( 'main file', $this->notes( $this->facts( ExitCode::OK, 'port', '3', '--dry-run' ) ) );
	}

	/**
	 * The title in the printed command, the changelog entry and the text have no reference that GitHub would link to core. The
	 * text has the sections of core's template.
	 */
	public function test_the_text_for_the_pull_request(): void {
		$this->on->commit( $this->on->extension, 'Undo #3 for now (#10)', array( 'client/new.js' => "1;\n" ) );
		$output = $this->tool( ExitCode::OK, 'port', '10' );
		if ( 1 !== preg_match( "/--title '([^']*)' --body-file '([^']*)'/", $output, $found ) ) {
			$this->fail( $output );
		}
		$this->assertSame( 'WooPayments: Undo https://redirect.github.com/Automattic/woocommerce-payments/pull/3 for now', $found[1] );
		$text = (string) file_get_contents( $found[2] );
		foreach ( array( $output, $text, $this->on->git( 'show', 'HEAD:plugins/woocommerce/changelog/woopayments-10' ) ) as $written ) {
			$this->assertStringNotContainsString( '#3', $written );
		}
		preg_match_all( '/^### .*$/m', $text, $headings );
		$this->assertSame( array( '### Changes proposed in this Pull Request:', '### How to test the changes in this Pull Request:', '### Milestone', '### Changelog entry', '### Use of AI Tools' ), $headings[0] );
		$this->assertStringContainsString( 'The extension commit is on the extension\'s main branch.', $text );
	}

	/**
	 * A forced port of a change that core has already makes nothing, and says why.
	 */
	public function test_a_change_that_core_has(): void {
		$this->tool( ExitCode::OK, 'port', '3' );
		$this->assertStringContainsString( 'core already has this change', $this->tool( ExitCode::OK, 'port', '3', '--force', '--branch', 'again' ) );
	}

	/**
	 * What docs/MERGING.md says about merging a port: squashed with its trailers it can be checked, without them the record is
	 * lost until an empty commit brings it back, and two ports in one commit cannot be checked.
	 */
	public function test_merging_a_port(): void {
		$this->tool( ExitCode::OK, 'port', '3' );
		$message = $this->on->git( 'log', '-1', '--format=%B' );
		$squash  = function ( string $branch, string $text ): void {
			$this->on->git( 'switch', '-q', 'trunk' );
			$this->on->git( 'merge', '-q', '--squash', $branch );
			$this->on->git( 'commit', '-q', '-m', $text );
		};
		$squash( 'woopayments-port/3', "$message\n\n* Review the names" );
		$this->tool( ExitCode::OK, 'verify', 'HEAD' );
		$this->assertStringNotContainsString( $this->on->commits['account'], (string) json_encode( $this->facts( ExitCode::OK, 'list' )['not_ported'] ) );

		$this->on->git( 'commit', '-q', '--amend', '-m', 'Add a fee service' );
		$this->assertStringContainsString( $this->on->commits['account'], (string) json_encode( $this->facts( ExitCode::OK, 'list' )['not_ported'] ) );
		$this->on->git( 'commit', '-q', '--allow-empty', '-m', "Bring back a record\n\nWooPayments-Commit: {$this->on->commits['account']}" );
		$this->assertStringNotContainsString( $this->on->commits['account'], (string) json_encode( $this->facts( ExitCode::OK, 'list' )['not_ported'] ) );
		$this->assertStringContainsString( 'already', $this->tool( ExitCode::STOPPED, 'port', '3' ) );

		$this->tool( ExitCode::OK, 'port', '4' );
		$first = $this->on->git( 'log', '-1', '--format=%B' );
		$this->tool( ExitCode::OK, 'port', '7' );
		$squash( 'woopayments-port/7', "$first\n" . $this->on->git( 'log', '-1', '--format=%B', 'woopayments-port/7' ) );
		$this->assertSame( 3, $this->facts( ExitCode::OK, 'list' )['ported'] );
		$this->assertStringContainsString( 'names 2 extension commits', $this->tool( ExitCode::STOPPED, 'verify', 'HEAD' ) );
	}

	/**
	 * A port with a conflict and a new class: the file with the names is part of it, and `port --continue` accepts that one
	 * file. When a person changes it, or the tool, it shows or stops.
	 */
	public function test_a_conflict_with_a_new_class(): void {
		$this->tool( ExitCode::OK, 'port', '4' );
		$this->edit_the_account_in_core();
		$path = 'includes/class-wc-payments-account.php';
		$this->on->commit(
			$this->on->extension,
			'Add a class (#8)',
			array(
				$path                                    => str_replace( "return 'FR';", "return 'DE';", (string) file_get_contents( "{$this->on->extension}/$path" ) ),
				'includes/class-wc-payments-refunds.php' => "<?php\n/**\n * Refunds.\n */\n\nclass WC_Payments_Refunds {\n}\n",
			)
		);
		$this->tool( ExitCode::NEEDS_A_PERSON, 'port', '8' );
		$file = 'tools/woopayments-port/data/name-table-pr-8.json';
		$this->assertStringContainsString( "A  $file", $this->on->git( 'status', '--porcelain' ) );
		$this->assertStringContainsString( 'A  plugins/woocommerce/changelog/woopayments-8', $this->on->git( 'status', '--porcelain' ) );
		Folders::write( $this->on->core, array( self::ACCOUNT => "<?php\n// Resolved.\n" ) );
		$this->on->git( 'add', self::ACCOUNT );

		$rule = 'tools/woopayments-port/src/Rewrite/Edit.php';
		$good = $this->content( $rule );
		foreach ( array(
			$rule => "$good\n",
			'tools/woopayments-port/data/name-table-pr-9.json' => '{}',
		) as $changed => $content ) {
			Folders::write( $this->on->core, array( $changed => $content ) );
			$this->on->git( 'add', 'tools' );
			$this->assertStringContainsString( '  ' . substr( $changed, 23 ) . "\n", $this->tool( ExitCode::STOPPED, 'port', '--continue' ) );
			$this->on->git( 'reset', '-q', '--', $changed );
			$changed === $rule ? $this->on->git( 'checkout', '-q', '--', $changed ) : unlink( "{$this->on->core}/$changed" );
		}
		Folders::write( $this->on->core, array( $file => $this->content( $file ) . "\n" ) );
		$this->on->git( 'add', $file );
		$facts = $this->facts( ExitCode::OK, 'port', '--continue' );
		$this->assertSame( array( self::ACCOUNT, $file ), $facts['changed_by_hand'] );
		$this->assertSame( array( self::ACCOUNT, $file ), array_keys( (array) $this->facts( ExitCode::FINDINGS, 'verify', 'HEAD' )['differences'] ) );
	}

	/**
	 * When core has renamed a folder, changes to its files find them, and new files go along. The developer's own settings,
	 * which here turn that off, do not matter.
	 */
	public function test_a_folder_that_core_has_renamed(): void {
		$text = fn( string $first, string $last ): string => "// $first\n" . implode( "\n", range( 1, 30 ) ) . "\n// $last\n";
		$this->on->commit(
			$this->on->extension,
			'Add parts (#8)',
			array(
				'client/parts/one.js' => $text( 'one', 'end' ),
				'client/parts/two.js' => $text( 'two', 'end' ),
			)
		);
		$this->tool( ExitCode::OK, 'port', '8' );
		$folder = 'plugins/woocommerce/client/woopayments';
		$this->on->git( 'mv', "$folder/parts", "$folder/pieces" );
		$this->on->commit(
			$this->on->core,
			'Rename a folder',
			array(
				"$folder/pieces/one.js" => $text( 'one', 'core' ),
				"$folder/pieces/two.js" => $text( 'two', 'core' ),
			)
		);
		$this->on->commit(
			$this->on->extension,
			'Change parts (#9)',
			array(
				'client/parts/one.js'   => $text( 'new one', 'end' ),
				'client/parts/two.js'   => $text( 'new two', 'end' ),
				'client/parts/three.js' => "3\n",
			)
		);
		$settings = dirname( $this->on->core ) . '/gitconfig';
		file_put_contents( $settings, "[merge]\n\trenames = false\n\tdirectoryRenames = false\n\trenameLimit = 1\n[diff]\n\trenames = false\n\trenameLimit = 1\n" );
		$this->on->environment['GIT_CONFIG_GLOBAL'] = $settings;
		$facts                                      = $this->facts( ExitCode::OK, 'port', '9' );
		$this->assertSame( array(), $facts['conflicts'] );
		$this->assertSame( trim( $text( 'new one', 'core' ) ), $this->on->git( 'show', "HEAD:$folder/pieces/one.js" ) );
		$this->assertSame( trim( $text( 'new two', 'core' ) ), $this->on->git( 'show', "HEAD:$folder/pieces/two.js" ) );
		$this->assertSame( '3', $this->on->git( 'show', "HEAD:$folder/pieces/three.js" ) );
	}

	/**
	 * Every kind of change is in the report, with where it comes from.
	 */
	public function test_the_report(): void {
		$text = "one\ntwo\nthree\nfour\nfive\n";
		$this->on->commit(
			$this->on->extension,
			'Add files (#8)',
			array(
				'client/gone.js' => $text,
				'client/old.txt' => "six\nseven\neight\nnine\n",
			)
		);
		$this->tool( ExitCode::OK, 'port', '8' );
		$this->on->commit(
			$this->on->extension,
			'Change files (#9)',
			array(
				'client/gone.js'  => null,
				'client/old.txt'  => null,
				'client/new.txt'  => "six\nseven\neight\nnine\n",
				'client/more.js'  => "1;\n",
				'client/index.js' => "// Changed.\n",
				'package.json'    => "{ \"a\": 1 }\n",
				'.gitignore'      => "x\n",
			)
		);
		$facts  = $this->facts( ExitCode::OK, 'port', '9', '--dry-run' );
		$folder = 'plugins/woocommerce/client/woopayments';
		$row    = static fn( string $change, string $core, ?string $from = null, ?string $before = null ): array => array(
			'change'      => $change,
			'core'        => $core,
			'core_before' => $before,
			'extension'   => $from,
		);
		$this->assertSame(
			array(
				$row( 'deleted', "$folder/gone.js", 'client/gone.js' ),
				$row( 'changed', "$folder/index.js", 'client/index.js' ),
				$row( 'added', "$folder/more.js", 'client/more.js' ),
				$row( 'renamed', "$folder/new.txt", 'client/new.txt', "$folder/old.txt" ),
			),
			$facts['files']
		);
		$this->assertSame( 'dry run', $facts['result'] );
		$source = (array) $facts['source'];
		$this->assertSame( array( 9, 'Change files', true, 'Ext Author' ), array( $source['pull_request'], $source['title'], $source['is_merged'], $source['author'] ) );
		$this->assertSame( array( $this->on->git_in( $this->on->extension, 'rev-parse', 'HEAD' ), $this->on->git_in( $this->on->extension, 'rev-parse', 'HEAD^' ) ), array( $source['commit'], $source['since'] ) );
		$core = (array) $facts['core'];
		$this->assertSame( array( $this->on->git( 'rev-parse', 'HEAD' ), 'woopayments-port/9', null ), array( $core['base'], $core['branch'], $core['commit'] ) );
		$this->assertSame( array( 'plugins/woocommerce/changelog/woopayments-9' ), $facts['added_by_tool'] );
		$this->assertSame(
			array(
				'repository plumbing that core does not carry' => array( '.gitignore' ),
				'dependency manifests; decide whether core needs the same change' => array( 'package.json' ),
			),
			$facts['not_ported']
		);

		$output = $this->tool( ExitCode::OK, 'port', '9', '--dry-run' );
		foreach (
			array(
				'Pull request 9, extension commit ' . substr( (string) $this->on->git_in( $this->on->extension, 'rev-parse', 'HEAD' ), 0, 12 ) . ": Change files\nThe extension commit is on the extension's main branch. Read from: develop of {$this->on->extension}, at ",
				"Files: 1 deleted, 1 changed, 1 added, 1 renamed.\n",
				"  deleted  $folder/gone.js\n           from client/gone.js\n",
				"  renamed  $folder/old.txt -> $folder/new.txt\n",
				"  written by the tool: plugins/woocommerce/changelog/woopayments-9\n",
				"Not ported, 1 dependency manifests; decide whether core needs the same change: package.json\n",
				"Commit message:\n  Change files (https://redirect.github.com/Automattic/woocommerce-payments/pull/9)\n",
				'This was a dry run: nothing was written to this checkout. Without --dry-run the tool would create the branch woopayments-port/9 with this commit.',
			) as $part
		) {
			$this->assertStringContainsString( $part, $output );
		}
		$facts = $this->facts( ExitCode::OK, 'port', '9' );
		$core  = (array) $facts['core'];
		$this->assertSame( array( 'ported', $this->on->git( 'rev-parse', 'HEAD' ), $this->on->git( 'rev-parse', 'HEAD^{tree}' ) ), array( $facts['result'], $core['commit'], $core['tree'] ) );
	}

	/**
	 * A port says what is broken, and only what it breaks itself: a problem that the file had before is not on its list.
	 */
	public function test_only_new_problems_are_on_the_list(): void {
		$line = static fn( string $name ): string => ".$name { background: url( '../assets/$name.svg' ); }\n";
		$this->on->commit(
			$this->on->extension,
			'Add an image (#8)',
			array(
				'client/a.scss' => $line( 'b' ),
				'assets/b.svg'  => '<svg/>',
				'assets/c.svg'  => '<svg>c</svg>',
			)
		);
		$this->tool( ExitCode::OK, 'port', '8' );
		$this->on->commit( $this->on->extension, 'Add another (#9)', array( 'client/a.scss' => $line( 'b' ) . $line( 'c' ) ) );
		$this->assertSame( array( 'leads to assets/c.svg in the extension' ), array_column( (array) $this->facts( ExitCode::OK, 'port', '9', '--dry-run' )['broken'], 'why' ) );

		$path = 'includes/wcpay-functions.php';
		$code = (string) file_get_contents( "{$this->on->extension}/$path" );
		$this->on->commit( $this->on->extension, 'Use one (#10)', array( $path => "$code\nnew \\WC_Payments_Retired();\n" ) );
		$this->on->commit(
			$this->on->extension,
			'Use two (#11)',
			array(
				$path                       => "$code\nnew \\WC_Payments_Retired();\nwcpay_retired();\n",
				'includes/retired/more.php' => "<?php\nfunction wcpay_retired() {}\n",
			)
		);
		$output = $this->tool( ExitCode::STOPPED, 'port', '11' );
		$this->assertStringContainsString( 'function wcpay_retired from includes/retired/more.php', $output );
		$this->assertStringNotContainsString( 'class WC_Payments_Retired', $output );
	}

	/**
	 * After the release, a developer's note in the extension must not become a public line in core, and several entries are
	 * left to a person.
	 */
	public function test_changelog_entries_that_are_not_copied_as_they_are(): void {
		$this->on->set( 'released_in_core', true );
		$entry = 'plugins/woocommerce/changelog/woopayments-';
		$this->add_change( 8, array( 'changelog/dev' => "Significance: patch\nType: dev\n\nTidy up\nthe client.\n" ) );
		$facts = $this->facts( ExitCode::OK, 'port', '8', '--branch', 'a' );
		$this->assertSame( "Significance: patch\nType: dev\nComment: Tidy up the client.", $this->on->git( 'show', "HEAD:{$entry}8" ) );
		$this->assertStringContainsString( 'The changelog entry is the extension\'s. Check that merchants should see it', $this->notes( $facts ) );
		$this->add_change( 9, array( 'changelog/empty' => "Significance: patch\nType: dev\nComment: Nothing.\n" ) );
		$this->tool( ExitCode::OK, 'port', '9', '--branch', 'b' );
		$this->assertSame( "Significance: patch\nType: dev\nComment: Nothing.", $this->on->git( 'show', "HEAD:{$entry}9" ) );
		$this->add_change(
			10,
			array(
				'changelog/one' => "Type: fix\n\nOne.\n",
				'changelog/two' => "Type: fix\n\nTwo.\n",
			)
		);
		$this->assertStringContainsString( 'has 2 changelog entries, so none was copied', $this->notes( $this->facts( ExitCode::OK, 'port', '10', '--branch', 'c' ) ) );
		$this->add_change( 11, array( 'changelog/one' => null ) );
		$this->assertStringContainsString( 'has no changelog entries, so none was copied', $this->notes( $this->facts( ExitCode::OK, 'port', '11', '--branch', 'd' ) ) );
		$this->assertStringContainsString( 'The tool wrote no entry; see above.', $this->tool( ExitCode::OK, 'port', '3', '--force', '--dry-run', '--markdown' ) . $this->tool( ExitCode::OK, 'port', '4', '--dry-run', '--markdown' ) );
	}

	/**
	 * What can go wrong with the name of a change: each has its own message.
	 */
	public function test_which_change_to_port(): void {
		$this->assertStringContainsString( 'ends its subject with (#99). Is the pull request merged?', $this->tool( ExitCode::STOPPED, 'port', '99' ) );
		foreach ( array( 'nothing', 'develop' ) as $name ) {
			$this->assertStringContainsString( "$name is not a merged pull request", $this->tool( ExitCode::STOPPED, 'port', $name ) );
		}
		$this->assertStringContainsString( 'Give the full id', $this->tool( ExitCode::USAGE, 'port', '--branch-of', 'feature' ) );
		$this->tool( ExitCode::STOPPED, 'port', '--branch-of', str_repeat( '1', 40 ) );
		$this->on->environment['WOOPAYMENTS_PORT_WORKSHOP'] = dirname( $this->on->core ) . '/other';
		$this->assertStringContainsString( 'has not been fetched yet', $this->tool( ExitCode::STOPPED, 'port', '3', '--offline' ) );
		$this->tool( ExitCode::OK, 'list' );
		$this->tool( ExitCode::OK, 'port', '#3', '--offline' );
		$new = $this->on->commit( $this->on->extension, 'Later (#8)', array( 'client/index.js' => "// Later.\n" ) );
		$this->tool( ExitCode::STOPPED, 'port', '8', '--offline' );
		$this->tool( ExitCode::OK, 'port', $new );
		$this->assertStringContainsString( "WooPayments-Commit: $new\n", $this->on->git( 'log', '-1', '--format=%B' ) );

		// The number of a pull request is only at the end of the subject.
		$this->on->commit( $this->on->extension, 'Follow (#9) up', array( 'client/index.js' => "// Up.\n" ) );
		$this->tool( ExitCode::STOPPED, 'port', '9' );
		$this->on->commit( $this->on->extension, "Trick (#10)\n\nWooPayments-Commit: {$this->on->commits['base']}", array( 'client/a.js' => "1;\n" ) );
		$this->assertStringContainsString( 'has a line that only this tool may write: "WooPayments-Commit:', $this->tool( ExitCode::STOPPED, 'port', '10' ) );
	}

	/**
	 * A title with a quote in it does not break out of the printed command.
	 */
	public function test_the_printed_command(): void {
		$this->on->commit( $this->on->extension, "Don't; touch /tmp/x (#8)", array( 'client/index.js' => "// 8\n" ) );
		$output = $this->tool( ExitCode::OK, 'port', '8', '--branch', "it's" );
		$this->assertStringContainsString( "  git push -u origin 'it'\\''s'\n", $output );
		$this->assertStringContainsString( " --base trunk --head 'it'\\''s' --title 'WooPayments: Don'\\''t; touch /tmp/x' --body-file '", $output );
	}

	/**
	 * `list` follows the extension's main branch: a merge on it counts once, with all that it brings, and a file that
	 * moves out of the code counts as a change to the code.
	 */
	public function test_what_list_counts(): void {
		$git    = fn( string ...$words ): string => $this->on->git_in( $this->on->extension, ...$words );
		$git( 'branch', 'side' );
		$readme = $this->on->commit( $this->on->extension, 'Change the readme', array( 'README.md' => "Changed\n" ) );
		$git( 'switch', '-q', 'side' );
		$step = $this->on->commit( $this->on->extension, 'One step', array( 'includes/日本.php' => "<?php\n// One long line, so that git sees a move.\n" ) );
		$this->on->commit( $this->on->extension, 'Two steps', array( 'includes/two.php' => "<?php\n" ) );
		$git( 'switch', '-q', 'develop' );
		$before = $this->facts( ExitCode::OK, 'list' );
		$this->assertArrayNotHasKey( $readme, (array) $before['not_ported'] );
		$git( 'merge', '-q', '--no-ff', '-m', 'Merge the side', 'side' );
		$merge = $git( 'rev-parse', 'HEAD' );
		mkdir( "{$this->on->extension}/docs" );
		$git( 'mv', 'includes/日本.php', 'docs/日本.php' );
		$move  = $this->on->commit( $this->on->extension, 'Move a file out', array() );
		$after = $this->facts( ExitCode::OK, 'list' );
		$this->assertSame(
			array(
				$merge => 'Merge the side',
				$move  => 'Move a file out',
			),
			array_diff_key( (array) $after['not_ported'], (array) $before['not_ported'] )
		);
		$this->assertSame( $before['without_code'], $after['without_code'] );
		$this->assertStringContainsString( 'is not a merged pull request on the extension\'s main branch', $this->tool( ExitCode::STOPPED, 'port', $step ), 'One step of a merged branch is not a change of its own.' );
	}

	/**
	 * What docs/MERGING.md says about a port that is taken back: it still counts as ported, and comes back with a revert of the
	 * revert, not with a second port.
	 */
	public function test_a_port_that_is_taken_back(): void {
		$this->tool( ExitCode::OK, 'port', '3' );
		$port = $this->on->git( 'rev-parse', 'HEAD^{tree}' );
		$this->on->git( 'revert', '--no-edit', 'HEAD' );
		$this->assertStringContainsString( '1 ported', $this->tool( ExitCode::OK, 'list' ) );
		$this->tool( ExitCode::STOPPED, 'port', '3', '--branch', 'again' );
		$this->on->git( 'revert', '--no-edit', 'HEAD' );
		$this->assertSame( $port, $this->on->git( 'rev-parse', 'HEAD^{tree}' ) );
		$this->assertStringContainsString( '1 ported', $this->tool( ExitCode::OK, 'list' ) );
	}

	/**
	 * Adds a pull request to the extension that changes a script, and other files.
	 *
	 * @param int                        $number Its number.
	 * @param array<string, string|null> $files  The other files.
	 */
	private function add_change( int $number, array $files ): void {
		$this->on->commit( $this->on->extension, "Change (#$number)", $files + array( 'client/index.js' => "// $number\n" ) );
	}

	/**
	 * Lines in order.
	 *
	 * @param string $lines The lines.
	 */
	private function sorted( string $lines ): string {
		$list = explode( "\n", $lines );
		sort( $list );
		return implode( "\n", array_reverse( $list ) );
	}
}
