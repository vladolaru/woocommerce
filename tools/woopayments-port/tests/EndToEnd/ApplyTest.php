<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\EndToEnd;

use Automattic\WooCommerce\WooPaymentsPort\ExitCode;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\Folders;

/**
 * What git makes of a converted change, and what the tool says about it.
 */
final class ApplyTest extends ScenarioTestCase {

	/**
	 * A change that applies: one commit on the current branch, by the original author, with the reference and the trailers.
	 */
	public function test_a_clean_port(): void {
		$before = $this->on->git( 'rev-parse', 'HEAD' );
		$output = $this->tool( ExitCode::OK, 'port', '3' );
		$this->assertSame( array( 'work', $before ), array( $this->on->git( 'branch', '--show-current' ), $this->on->git( 'rev-parse', 'HEAD^' ) ) );
		$this->assertStringContainsString( '3 Apply    ok    commit ' . substr( $this->on->git( 'rev-parse', 'HEAD' ), 0, 12 ) . " on branch work\n", $output );
		$this->assertStringEndsWith( "Next: tools/woopayments-port/bin/woopayments-port verify HEAD\n", $output );
		$this->assertSame( 'Ext Author <author@example.invalid> 1700000180 +0100, Core Developer <developer@example.invalid> 1800000000 +0000', $this->people( 'HEAD' ) );
		$this->assertSame(
			"Use another country (https://redirect.github.com/Automattic/woocommerce-payments/issues/3)\n\nThanks someone.\n\n"
			. "Co-authored-by: Second Author <second@example.invalid>\nWooPayments-PR: https://redirect.github.com/Automattic/woocommerce-payments/pull/3\n"
			. "WooPayments-Commit: {$this->on->commits['account']}\nWooPayments-Tool: woopayments-port 2.0.0",
			$this->on->git( 'log', '-1', '--format=%B' )
		);
		$this->assertSame( "plugins/woocommerce/changelog/woopayments-3\n" . self::ACCOUNT, $this->on->git( 'diff', '--name-only', 'HEAD^' ) );
		$this->assertStringContainsString( "return 'CA';", $this->content( self::ACCOUNT ) );
		$this->assertSame( '', $this->on->git( 'status', '--porcelain' ) );
	}

	/**
	 * Files collide: the cherry-pick is under way, and everything from there is git's. A person resolves and git makes the
	 * commit, with the author and the trailers. `verify` tells what the person decided.
	 */
	public function test_a_collision(): void {
		$this->tool( ExitCode::OK, 'port', '4' );
		$this->edit_the_account_in_core();
		$this->merge_in_the_extension(
			8,
			array(
				'includes/class-wc-payments-account.php' => str_replace( "return 'FR';", "return 'DE';", (string) file_get_contents( "{$this->on->extension}/includes/class-wc-payments-account.php" ) ),
				'includes/class-wc-payments-refunds.php' => "<?php\n/**\n * Refunds.\n */\n\nclass WC_Payments_Refunds {\n}\n",
			)
		);
		$head  = $this->on->git( 'rev-parse', 'HEAD' );
		$facts = $this->facts( ExitCode::NEEDS_A_PERSON, 'port', '8' );
		$apply = $this->stage( $facts, 'Apply' );
		$this->assertSame( array( 'stop', '1 of 5 files collide with core\'s own changes', null, array( self::ACCOUNT ) ), array( $apply['status'], $apply['headline'], $apply['commit'], $apply['collided'] ) );
		$this->assertSame( $apply['converted_change'], $this->on->git( 'rev-parse', 'CHERRY_PICK_HEAD' ) );
		$this->assertSame( $head, $this->on->git( 'rev-parse', 'HEAD' ) );
		$this->assertSame( self::ACCOUNT, $this->on->git( 'diff', '--name-only', '--diff-filter=U' ) );
		$this->assertStringContainsString( 'A  tools/woopayments-port/data/name-table-pr-8.json', $this->on->git( 'status', '--porcelain' ) );
		$report = implode( "\n", array_filter( (array) $this->stage( $facts, 'Report' )['details'], 'is_string' ) );
		$this->assertStringContainsString( 'Collided: ' . self::ACCOUNT . "\n", $report );
		$this->assertStringContainsString( 'converted: git show ' . substr( $this->on->git( 'rev-parse', 'CHERRY_PICK_HEAD' ), 0, 12 ), $report );
		$this->assertStringContainsString( 'WC_Payments_Refunds -> Automattic\WooCommerce\Internal\WooPayments\Refunds (by the rules; review it like code', $report );
		$this->assertStringEndsWith( 'then: git cherry-pick --continue, then: tools/woopayments-port/bin/woopayments-port verify HEAD      To give up: git cherry-pick --abort', $report );

		Folders::write( $this->on->core, array( self::ACCOUNT => "<?php\n// Resolved.\n" ) );
		$this->on->git( 'add', self::ACCOUNT );
		$this->finish();
		$this->assertStringStartsWith( 'Ext Author <author@example.invalid> ', $this->people( 'HEAD' ) );
		$this->assertStringContainsString( "\nWooPayments-Commit: {$this->on->git_in( $this->on->extension, 'rev-parse', 'HEAD' )}\n", $this->on->git( 'log', '-1', '--format=%B' ) );
		$compare = $this->stage( $this->facts( ExitCode::FINDINGS, 'verify', 'HEAD' ), 'Compare' );
		$this->assertSame( array( self::ACCOUNT => 'a person or git decided' ), $compare['to_read'] );
		$this->assertSame( array( 'plugins/woocommerce/changelog/woopayments-8', 'plugins/woocommerce/src/Internal/WooPayments/Legacy/OldNames.php', 'plugins/woocommerce/src/Internal/WooPayments/Refunds.php' ), $compare['the_extensions'] );
	}

	/**
	 * A branch that is not merged becomes one commit, with the message and the author of its last commit, also when that one has
	 * nothing for core. The trailers say where the branch ends and where it starts.
	 */
	public function test_a_branch(): void {
		$last = $this->branch_in_the_extension( $this->on->commits['account'], array( 'client/a.js' => "1;\n" ), array( 'client/a.js' => "2;\n" ), array( 'client/b.js' => "3;\n" ), array( 'docs/a.md' => "Text.\n" ) );
		$head = $this->on->git( 'rev-parse', 'HEAD' );
		$name = substr( $last, 0, 8 );
		$this->assertStringContainsString( "port $name  Step 4\n", $this->tool( ExitCode::OK, 'port', 'origin/fix/thing' ) );
		$this->assertSame( $head, $this->on->git( 'rev-parse', 'HEAD^' ) );
		$this->assertSame( "plugins/woocommerce/changelog/woopayments-$name\nplugins/woocommerce/client/woopayments/client/a.js\nplugins/woocommerce/client/woopayments/client/b.js", $this->on->git( 'diff', '--name-only', 'HEAD^' ) );
		$this->assertSame( "2;\n", $this->content( 'plugins/woocommerce/client/woopayments/client/a.js' ) );
		$trailers = "WooPayments-Commit: $last\nWooPayments-Since: {$this->on->commits['account']}\nWooPayments-Tool: ";
		$this->assertStringStartsWith( "Step 4\n\n$trailers", $this->on->git( 'log', '-1', '--format=%B' ) );
		$text = $this->content( ".git/woopayments-port-$name.md" );
		$this->assertStringContainsString( "Ports the extension's branch up to commit `$last` into the built-in WooPayments code: everything since `{$this->on->commits['account']}`. The extension commit is NOT on the extension's main branch.", $text );
		$this->assertStringContainsString( "Ported from:\n\n$trailers", $text );
		$this->assertStringStartsWith( 'Ext Author <author@example.invalid> ', $this->people( 'HEAD' ) );
		$this->assertStringContainsString( "$last is already in this core history", $this->tool( ExitCode::STOPPED, 'port', $last ) );
	}

	/**
	 * Giving up is git's command, and leaves the checkout as it was.
	 */
	public function test_giving_up(): void {
		$this->edit_the_account_in_core();
		$before = array( $this->on->git( 'rev-parse', 'HEAD' ), $this->content( self::ACCOUNT ) );
		$this->tool( ExitCode::NEEDS_A_PERSON, 'port', '7' );
		$this->assertStringContainsString( '<<<<<<< ', $this->content( self::ACCOUNT ) );
		$this->on->git( 'cherry-pick', '--abort' );
		$this->assertSame( $before, array( $this->on->git( 'rev-parse', 'HEAD' ), $this->content( self::ACCOUNT ) ) );
		$this->assertSame( '', $this->on->git( 'status', '--porcelain' ) );
	}

	/**
	 * Core has every line of a change already. The commit is made all the same, and even when it is empty: it records that the
	 * pull request is dealt with, and `list` knows it.
	 */
	public function test_a_change_that_core_has(): void {
		$this->tool( ExitCode::OK, 'port', '4' );
		$this->on->set( 'released_in_core', true );
		$this->merge_in_the_extension( 8, array( 'client/index.js' => "// The same.\n" ) );
		$this->on->commit( $this->on->core, 'The same in core', array( 'plugins/woocommerce/client/woopayments/client/index.js' => "// The same.\n" ) );
		$before = $this->on->git( 'rev-parse', 'HEAD^{tree}' );
		$this->tool( ExitCode::OK, 'port', '8' );
		$this->assertSame( $before, $this->on->git( 'rev-parse', 'HEAD^{tree}' ) );
		$this->assertSame( 2, $this->facts( ExitCode::OK, 'list' )['ported'] );
		$this->assertSame( array( 'plugins/woocommerce/client/woopayments/client/index.js' ), $this->stage( $this->facts( ExitCode::OK, 'verify', 'HEAD' ), 'Compare' )['the_extensions'] );
	}

	/**
	 * A hook of the engineer refuses the commit. No file collided, so the tool passes on what git says, and git goes on from there.
	 */
	public function test_a_commit_that_git_cannot_make(): void {
		$hook = "{$this->on->core}/.git/hooks/prepare-commit-msg";
		Folders::write( dirname( $hook ), array( basename( $hook ) => "#!/bin/sh\necho 'Not today.' >&2\nexit 1\n" ) );
		chmod( $hook, 0755 );
		$output = $this->tool( ExitCode::NEEDS_A_PERSON, 'port', '3' );
		$this->assertStringContainsString( "3 Apply    stop  git applied the change and could not make the commit\n   git says:\n   Not today.\n", $output );
		$this->assertStringContainsString( 'Next: correct what git says, then: git cherry-pick --continue, then: tools/woopayments-port/bin/woopayments-port verify HEAD', $output );
		unlink( $hook );
		$this->finish();
		$this->tool( ExitCode::OK, 'verify', 'HEAD' );
	}

	/**
	 * A file that git does not track is in the way. Git does not start, so the tool stops with its message and nothing has changed.
	 */
	public function test_a_file_in_the_way(): void {
		$path = 'plugins/woocommerce/changelog/woopayments-3';
		Folders::write( $this->on->core, array( $path => "Mine.\n" ) );
		$head   = $this->on->git( 'rev-parse', 'HEAD' );
		$output = $this->tool( ExitCode::STOPPED, 'port', '3' );
		$this->assertStringContainsString( '3 Apply    stop  git could not start the cherry-pick, and there is none under way. It says:', $output );
		$this->assertStringContainsString( $path, $output );
		$this->assertSame( array( $head, "?? $path", 'Mine.' ), array( $this->on->git( 'rev-parse', 'HEAD' ), $this->on->git( 'status', '--porcelain', '--untracked-files=all' ), trim( $this->content( $path ) ) ) );
	}

	/**
	 * A dry run converts and asks git, and changes nothing that anyone can see: only objects that nothing uses are new.
	 */
	public function test_a_dry_run(): void {
		$this->edit_the_account_in_core();
		$seen   = fn(): array => array_filter( Folders::read( $this->on->core ), static fn( string $path ): bool => ! str_starts_with( $path, '.git/objects/' ), ARRAY_FILTER_USE_KEY );
		$before = $seen();
		$output = $this->tool( ExitCode::OK, 'port', '4', '--dry-run' );
		$this->assertStringContainsString( '3 Apply    ok    dry run, nothing changed here: the change would apply', $output );
		$this->assertStringNotContainsString( 'Next:', $output );
		$apply = $this->stage( $this->facts( ExitCode::NEEDS_A_PERSON, 'port', '7', '--dry-run' ), 'Apply' );
		$this->assertSame( array( 'dry run, nothing changed here: 1 of 2 files would collide with core\'s own changes', array( self::ACCOUNT ) ), array( $apply['headline'], $apply['collided'] ) );
		$this->assertSame( $before, $seen() );
	}

	/**
	 * Every object of a port is core's own: a clone of core has all of them, also the images that no rule changes.
	 */
	public function test_core_has_every_object(): void {
		$image = "\x89PNG\0\1new";
		$this->merge_in_the_extension( 8, array( 'assets/images/new.png' => $image ) );
		$this->tool( ExitCode::OK, 'port', '8' );
		rename( $this->on->clone, $this->on->clone . '-gone' );
		$this->assertSame( '', $this->on->git( 'fsck', '--connectivity-only', '--no-dangling' ) );
		$this->assertSame( $image, $this->content( 'plugins/woocommerce/assets/images/woopayments/new.png' ) );
		$this->assertFileDoesNotExist( "{$this->on->core}/.git/objects/info/alternates" );
	}

	/**
	 * The text for the pull request: core's template, no reference that GitHub would link to core, the notes, and at its end the
	 * trailers of the commit, line by line.
	 */
	public function test_the_text_for_the_pull_request(): void {
		$this->edit_the_account_in_core();
		$this->on->commit( $this->on->extension, 'Undo #3 for now (#10)', array( 'includes/class-wc-payments-account.php' => (string) $this->on->git_in( $this->on->extension, 'show', "{$this->on->commits['base']}:includes/class-wc-payments-account.php" ) . "\n// Undone.\n" ) );
		$this->merge_in_the_extension( 11, array( 'client/new.js' => "1;\n" ) );
		foreach ( array(
			'10' => '- These files collided with core\'s own changes, and a person resolved them: `' . self::ACCOUNT . '`. Review them line by line.',
			'11' => '- No file collided with core\'s own changes.',
		) as $number => $says ) {
			$file = $this->stage( $this->facts( '10' === (string) $number ? ExitCode::NEEDS_A_PERSON : ExitCode::OK, 'port', (string) $number ), 'Report' )['pull_request_text'];
			$this->assertIsString( $file );
			if ( 10 === $number ) {
				$this->on->git( 'add', self::ACCOUNT );
				$this->finish();
			}
			$text = (string) file_get_contents( $file );
			$this->assertStringContainsString( $says, $text );
			$this->assertStringNotContainsString( '#3', $text );
			preg_match_all( '/^### .*$/m', $text, $headings );
			$this->assertSame( array( '### Changes proposed in this Pull Request:', '### How to test the changes in this Pull Request:', '### Milestone', '### Changelog entry', '### Use of AI Tools' ), $headings[0] );
			preg_match_all( '/^WooPayments-.*$/m', $this->on->git( 'log', '-1', '--format=%B' ), $trailers );
			$this->assertCount( 3, $trailers[0] );
			$this->assertStringEndsWith( "\nPorted from:\n\n" . implode( "\n", $trailers[0] ) . "\n", $text );
			$this->assertSame( '', $this->on->git( 'status', '--porcelain' ), 'The text is no part of the checkout.' );
		}
	}
}
