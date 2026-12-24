<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\EndToEnd;

use Automattic\WooCommerce\WooPaymentsPort\ExitCode;
use Automattic\WooCommerce\WooPaymentsPort\Git\Checkout;
use Automattic\WooCommerce\WooPaymentsPort\Git\Workshop;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\Folders;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\TinyExtension;
use Automattic\WooCommerce\WooPaymentsPort\ToolVersion;

/**
 * One test for each of the safety rails listed in src/Git/Checkout.php, and for what could get around them.
 */
final class SafetyTest extends ScenarioTestCase {

	/**
	 * The tool never pushes: no part of it may run `git push`, and the origin is as it was after a port.
	 */
	public function test_it_never_pushes(): void {
		$origin = $this->on->git( 'ls-remote', 'origin' );
		$this->tool( ExitCode::OK, 'port', '3' );
		$this->assertSame( $origin, $this->on->git( 'ls-remote', 'origin' ) );

		$checkout = new Checkout( $this->on->core );
		$workshop = new Workshop( Folders::make() . '/workshop', $checkout->objects() );
		foreach ( array( $checkout->git, $workshop->git ) as $git ) {
			foreach ( array( 'push', 'send-pack', 'rebase', 'reset', 'filter-branch', 'branch', 'remote' ) as $command ) {
				try {
					$git->run( array( $command ) );
					$this->fail( "git $command must be refused." );
				} catch ( Stopped $e ) {
					$this->assertStringContainsString( "never runs \"git $command\"", $e->getMessage() );
				}
			}
		}
	}

	/**
	 * The tool never opens a pull request: it runs no program but git, PHP itself and getconf.
	 */
	public function test_it_starts_no_other_program(): void {
		$found = array();
		foreach ( Folders::read( TinyExtension::PACKAGE . '/src' ) as $path => $code ) {
			if ( 1 === preg_match( '/\b(?:proc_open|shell_exec|exec|system|passthru|popen|pcntl_exec)\(/', $code ) || 1 === preg_match( '/(?:=|\(|\s)`[^`\n]*`(?:;|\))/', (string) preg_replace( '~^\s*(?:\*|//|/\*).*$|\'[^\'\n]*\'|"[^"\n]*"~m', '', $code ) ) ) {
				$found[] = $path;
			}
		}
		$this->assertSame( array( 'Cli/Commands/Doctor.php', 'Git/Git.php', 'Trees/TreeStore.php' ), $found, 'A new place that starts programs needs a review.' );
	}

	/**
	 * Few places write files, and each is known: the checkout, the workshop with its cache, and the commands named here.
	 */
	public function test_few_places_write_files(): void {
		$found = array();
		foreach ( Folders::read( TinyExtension::PACKAGE . '/src' ) as $path => $code ) {
			if ( 1 === preg_match( '/(?<![\w>:])(?:file_put_contents|fopen|mkdir|rename|unlink|rmdir|copy|touch|symlink|link|tempnam)\(/', $code ) ) {
				$found[] = $path;
			}
		}
		$known = array( 'Cli/Commands/Port.php', 'Cli/Commands/PullRequests.php', 'Cli/Commands/Rewrite.php', 'Git/Checkout.php', 'Git/Workshop.php', 'Import/ImportCheck.php', 'Trees/TreeStore.php' );
		$this->assertSame( $known, $found, 'A new place that writes files needs a review. Cli/Commands/Port.php writes only to the workshop.' );
	}

	/**
	 * The tool never rewrites history: every ref there was is where it was, and the new commit is on top of the old one.
	 */
	public function test_it_never_moves_existing_refs(): void {
		$before = explode( "\n", $this->on->git( 'for-each-ref' ) );
		$head   = $this->on->git( 'rev-parse', 'HEAD' );
		$this->tool( ExitCode::OK, 'port', '3' );
		$after = explode( "\n", $this->on->git( 'for-each-ref' ) );
		$this->assertSame( array(), array_diff( $before, $after ) );
		$this->assertCount( 1, array_diff( $after, $before ) );
		$this->assertSame( $head, $this->on->git( 'rev-parse', 'HEAD^' ) );
		$this->on->git( 'switch', '-q', 'trunk' );
		$this->assertStringContainsString( 'pass --branch <another name>', $this->tool( ExitCode::STOPPED, 'port', '3' ) );
	}

	/**
	 * The tool refuses a checkout with uncommitted changes.
	 */
	public function test_it_refuses_a_dirty_checkout(): void {
		file_put_contents( "{$this->on->core}/plugins/woocommerce/woocommerce.php", "<?php\n// Changed.\n" );
		$this->assertStringContainsString( 'uncommitted changes', $this->tool( ExitCode::STOPPED, 'port', '3' ) );
	}

	/**
	 * All work happens in one folder outside the checkout. It can be moved, and the first run says where it is, apart from the
	 * command's own output.
	 */
	public function test_the_work_folder(): void {
		$folder  = dirname( $this->on->core );
		$printed = array();
		foreach (
			array(
				"$folder/a"                         => array( 'WOOPAYMENTS_PORT_WORKSHOP' => "$folder/a" ),
				"$folder/b/woopayments-port"        => array(
					'WOOPAYMENTS_PORT_WORKSHOP' => '',
					'XDG_CACHE_HOME'            => "$folder/b",
				),
				"$folder/c/.cache/woopayments-port" => array(
					'WOOPAYMENTS_PORT_WORKSHOP' => '',
					'XDG_CACHE_HOME'            => '',
					'HOME'                      => "$folder/c",
				),
			) as $place => $settings
		) {
			$this->on->environment = $settings + $this->on->environment;
			$this->assertDirectoryDoesNotExist( $place );
			[ $status, $all, $printed[] ] = $this->on->tool( 'list' );
			$this->assertSame( ExitCode::OK, $status, $all );
			$this->assertStringContainsString( "First run here: the tool made its work folder, $place/", $all );
			$this->assertStringContainsString( "Downloading the extension's whole history from {$this->on->extension}, ", $all );
			$this->assertSame( $this->on->tool( 'list' )[1], $printed[0], 'Only the first run says it, and not where the result goes.' );
			$this->assertDirectoryExists( $place );
		}
		// An empty setting is no setting. PHP leaves empty ones out when it starts a program, so env adds them.
		$this->assertStringContainsString( "Work folder: $folder/c/.cache/woopayments-port/", $this->on->process( array( 'env', 'WOOPAYMENTS_PORT_WORKSHOP=', 'XDG_CACHE_HOME=', PHP_BINARY, "{$this->on->core}/tools/woopayments-port/bin/woopayments-port", 'doctor' ) )[1] );
		$this->on->environment['WOOPAYMENTS_PORT_WORKSHOP'] = 'here';
		$this->assertStringContainsString( 'must be given as a full path', $this->tool( ExitCode::STOPPED, 'list' ) );
	}

	/**
	 * `rewrite --export` writes every file of the tree that it prints, with its mode, and only into a new folder.
	 */
	public function test_the_export(): void {
		chmod( "{$this->on->extension}/includes/wcpay-functions.php", 0755 );
		$commit = $this->on->commit( $this->on->extension, 'Make a file executable', array() );
		$folder = Folders::make() . '/export';
		$output = $this->tool( ExitCode::OK, 'rewrite', $commit, '--export', $folder );
		$this->on->git_in( $folder, 'init', '-q' );
		$this->on->git_in( $folder, 'add', '-A' );
		$this->assertStringContainsString( ' becomes tree ' . $this->on->git_in( $folder, 'write-tree' ), $output );
		$this->assertStringContainsString( "Written to $folder\n", $output );
		$this->assertStringContainsString( '100755 ', $this->on->git_in( $folder, 'ls-files', '-s' ) );
		$this->assertStringContainsString( "$folder already exists", $this->tool( ExitCode::STOPPED, 'rewrite', $commit, '--export', $folder ) );
	}

	/**
	 * `doctor` says when the tool gives another result than the documented one, and when a data file cannot be read.
	 */
	public function test_what_doctor_finds(): void {
		$base = $this->on->commits['base'];
		$this->tool( ExitCode::OK, 'doctor' );
		preg_match( '/ becomes tree ([0-9a-f]{40}),/', $this->tool( ExitCode::OK, 'rewrite', $base ), $found );
		$tree  = $found[1] ?? 'none';
		$other = str_repeat( '1', 40 );
		$this->on->set(
			'known_result',
			array(
				'commit' => $base,
				'tree'   => $other,
			)
		);
		$this->assertStringContainsString( "problem  the known result comes out again\n         The extension commit $base becomes tree $tree, and the known result is $other. ", $this->tool( ExitCode::FINDINGS, 'doctor' ) );
		foreach ( array( 'name-table', 'reference-exceptions' ) as $name ) {
			$file = "tools/woopayments-port/data/$name.json";
			$good = $this->content( $file );
			$this->on->commit( $this->on->core, 'Break a file', array( $file => '{' ) );
			$output = $this->tool( ExitCode::FINDINGS, 'doctor' );
			$this->assertStringContainsString( 'problem  the tooling folder is complete', $output );
			$this->assertStringContainsString( "$name.json", $output );
			$this->on->commit( $this->on->core, 'Repair it', array( $file => $good ) );
		}
	}

	/**
	 * Commands that read the extension fetch it first, unless they are told not to.
	 */
	public function test_fetching(): void {
		$this->tool( ExitCode::OK, 'list' );
		$file   = 'includes/newest.php';
		$commit = $this->on->commit( $this->on->extension, 'Add the newest file (#9)', array( $file => "<?php\n" ) );
		foreach ( array( array( 'explain', $file ), array( 'rewrite', $commit ), array( 'port', '9', '--dry-run' ) ) as $words ) {
			$this->tool( ExitCode::STOPPED, ...array( ...$words, '--offline' ) );
		}
		$this->assertStringNotContainsString( 'newest file', $this->tool( ExitCode::OK, 'list', '--offline' ) );
		$this->assertStringContainsString( 'newest file', $this->tool( ExitCode::OK, 'list' ) );
		foreach ( array( array( 'explain' ), array( 'rewrite' ), array( 'port', '--dry-run' ) ) as $i => $words ) {
			$commit = $this->on->commit( $this->on->extension, "Add another file (#1$i)", array( "includes/newest-$i.php" => "<?php\n" ) );
			$this->tool( ExitCode::OK, ...array( ...$words, array( "includes/newest-$i.php", $commit, "1$i" )[ $i ] ) );
		}
	}

	/**
	 * `doctor` notices a git that is too old. The stand-in only says another version.
	 */
	public function test_an_old_git(): void {
		$this->tool( ExitCode::OK, 'list' );
		$real = trim( (string) shell_exec( 'command -v git' ) );
		$path = $this->on->environment['PATH'];
		foreach ( array(
			'2.44.9' => ExitCode::FINDINGS,
			'2.45.0' => ExitCode::OK,
			'2.100'  => ExitCode::OK,
		) as $version => $status ) {
			$folder = Folders::make();
			file_put_contents( "$folder/git", "#!/bin/sh\n[ \"\$1\" = --version ] && echo 'git version $version (Stand-in 9.9)' && exit\nexec '$real' \"\$@\"\n" );
			chmod( "$folder/git", 0755 );
			$this->on->environment['PATH'] = "$folder:$path";
			$output                        = $this->tool( $status, 'doctor' );
			$this->assertSame( ExitCode::FINDINGS === $status, str_contains( $output, "This is git $version. Update git." ) );
		}
	}

	/**
	 * In a clone with only the newest commits, the tool cannot see what was ported before, so it does not answer.
	 */
	public function test_it_refuses_a_shallow_checkout(): void {
		$this->tool( ExitCode::OK, 'port', '3' );
		$this->on->git( 'push', '-q', 'origin', 'HEAD:trunk' );
		$folder = dirname( $this->on->core );
		$this->on->git( 'clone', '-q', '--depth', '1', '--branch', 'trunk', "file://$folder/origin.git", "$folder/shallow" );
		symlink( (string) realpath( TinyExtension::PACKAGE . '/vendor' ), "$folder/shallow/tools/woopayments-port/vendor" );
		foreach ( array( 'list', 'port' ) as $command ) {
			[ $status, $output ] = $this->on->process( array( PHP_BINARY, "$folder/shallow/tools/woopayments-port/bin/woopayments-port", ...array_filter( array( $command, 'port' === $command ? '4' : '' ) ) ) );
			$this->assertSame( ExitCode::STOPPED, $status, $output );
			$this->assertStringContainsString( 'git fetch --unshallow', $output );
		}
	}

	/**
	 * The tool refuses to port a commit twice, unless forced.
	 */
	public function test_it_refuses_to_port_twice(): void {
		$this->tool( ExitCode::OK, 'port', '3' );
		$output = $this->tool( ExitCode::STOPPED, 'port', '3', '--branch', 'again' );
		$this->assertStringContainsString( 'already in this core history', $output );
		$this->assertStringContainsString( $this->on->git( 'rev-parse', 'HEAD' ), $output );
		foreach ( array( '--dry-run', '--offline' ) as $option ) {
			$this->assertStringContainsString( 'already in this core history', $this->tool( ExitCode::STOPPED, 'port', '3', '--branch', 'again', $option ) );
		}
	}

	/**
	 * A dry run leaves the checkout byte for byte as it was, the .git folder included, and shows what the real run does.
	 */
	public function test_a_dry_run_writes_nothing(): void {
		$this->edit_the_account_in_core();
		$before = Folders::read( $this->on->core );
		$dry    = $this->facts( ExitCode::OK, 'port', '4', '--dry-run' );
		$this->facts( ExitCode::NEEDS_A_PERSON, 'port', '7', '--dry-run' );
		$this->assertSame( array(), $this->changed( $before, Folders::read( $this->on->core ) ) );

		$real = $this->facts( ExitCode::OK, 'port', '4' );
		foreach ( array( 'files', 'added_by_tool', 'not_ported', 'proposed_names', 'commit_message' ) as $fact ) {
			$this->assertSame( $dry[ $fact ], $real[ $fact ] );
		}
		$this->assertSame( array(), glob( dirname( $this->on->core ) . '/workshops/*/index-*' ), 'The work folder keeps no temporary file.' );
		$this->on->git( 'switch', '-q', '--orphan', 'nothing-yet' );
		$this->on->git( 'checkout', '-q', 'trunk', '--', '.' );
		$this->assertStringContainsString( 'has no commit checked out', $this->tool( ExitCode::STOPPED, 'list' ) );
	}

	/**
	 * Commands that only read leave the checkout as it was too.
	 */
	public function test_reading_commands_write_nothing(): void {
		$before = Folders::read( $this->on->core );
		$this->tool( ExitCode::OK, 'list' );
		$this->tool( ExitCode::OK, 'doctor' );
		$this->tool( ExitCode::STOPPED, 'verify', 'HEAD' );
		$this->tool( ExitCode::OK, 'explain', self::ACCOUNT, $this->on->commits['base'] );
		$this->tool( ExitCode::OK, 'rewrite', $this->on->commits['base'] );
		$this->assertSame( array(), $this->changed( $before, Folders::read( $this->on->core ) ) );
	}

	/**
	 * A port gives the same files when it runs again from the start.
	 */
	public function test_the_same_input_gives_the_same_commits(): void {
		$this->tool( ExitCode::OK, 'port', '3' );
		$port = $this->on->git( 'rev-parse', 'HEAD^{tree}' );
		$this->on->git( 'switch', '-q', 'trunk' );
		$this->tool( ExitCode::OK, 'port', '3', '--branch', 'other' );
		$this->assertSame( $port, $this->on->git( 'rev-parse', 'HEAD^{tree}' ) );
	}

	/**
	 * The repository's git hooks do not run, not even for the commit after a conflict. Git 2.54 and newer also run hooks that
	 * are written in the settings.
	 */
	public function test_git_hooks_do_not_run(): void {
		$this->edit_the_account_in_core();
		$mark = "{$this->on->core}/.git/a-hook-ran";
		foreach ( array( 'pre-commit', 'prepare-commit-msg', 'commit-msg', 'post-commit', 'post-checkout', 'reference-transaction' ) as $hook ) {
			Folders::write( "{$this->on->core}/.git/hooks", array( $hook => "#!/bin/sh\necho $hook >> '$mark'\nexit 0\n" ) );
			chmod( "{$this->on->core}/.git/hooks/$hook", 0755 );
		}
		Folders::write( dirname( $this->on->core ), array( 'gitconfig' => "[hook \"my.own hook\"]\n\tcommand = echo own >> '$mark'\n\tevent = pre-commit\n\tevent = commit-msg\n\tevent = post-checkout\n" ) );
		$this->on->environment['GIT_CONFIG_GLOBAL'] = dirname( $this->on->core ) . '/gitconfig';
		$this->tool( ExitCode::OK, 'port', '4', '--branch', 'clean' );
		$this->assertFileDoesNotExist( $mark );
		$this->on->git( 'switch', '-q', 'trunk' );
		$this->assertFileExists( $mark, 'The hooks of this test work.' );
		if ( version_compare( (string) preg_replace( '/[^\d.]/', '', $this->on->git( 'version' ) ), '2.54', '>=' ) ) {
			$this->assertStringContainsString( 'own ', (string) file_get_contents( $mark ), 'And so does the one in the settings.' );
		}
		unlink( $mark );
		$this->tool( ExitCode::NEEDS_A_PERSON, 'port', '7' );
		file_put_contents( "{$this->on->core}/" . self::ACCOUNT, "<?php\n" );
		$this->on->git( 'add', self::ACCOUNT );
		$this->tool( ExitCode::OK, 'port', '--continue' );
		$this->assertFileDoesNotExist( $mark );
	}

	/**
	 * A developer's own git settings and variables change nothing: not the result, and not the repository the tool works on.
	 */
	public function test_own_git_settings_change_nothing(): void {
		$this->edit_the_account_in_core();
		$this->tool( ExitCode::OK, 'port', '4' );
		$expected = array( $this->facts( ExitCode::OK, 'verify', 'HEAD' ), $this->facts( ExitCode::NEEDS_A_PERSON, 'port', '7', '--dry-run' ), $this->facts( ExitCode::OK, 'list' ) );
		$folder   = dirname( $this->on->core );
		Folders::write(
			$folder,
			array(
				'gitattributes' => "* merge=ours -diff\n*.php merge=union\n",
				'gitconfig'     => "[core]\n\tattributesFile = $folder/gitattributes\n\tquotePath = true\n\tautocrlf = true\n[url \"/nowhere/\"]\n\tinsteadOf = {$this->on->extension}\n[rerere]\n\tenabled = true\n\tautoUpdate = true\n[merge]\n\trenormalize = true\n[diff]\n\talgorithm = patience\n\trenames = false\n\tnoprefix = true\n[merge]\n\tconflictStyle = zdiff3\n\trenames = false\n[grep]\n\tpatternType = fixed\n[log]\n\tshowSignature = true\n[color]\n\tui = always\n",
			)
		);
		$this->on->environment = array(
			'GIT_CONFIG_GLOBAL'    => "$folder/gitconfig",
			'GIT_DIR'              => "{$this->on->extension}/.git",
			'GIT_WORK_TREE'        => $this->on->extension,
			'GIT_INDEX_FILE'       => "$folder/no-index",
			'GIT_OBJECT_DIRECTORY' => "$folder/no-objects",
			'GIT_NAMESPACE'        => 'other',
		) + $this->on->environment;
		$actual                = array( $this->facts( ExitCode::OK, 'verify', 'HEAD' ), $this->facts( ExitCode::NEEDS_A_PERSON, 'port', '7', '--dry-run' ), $this->facts( ExitCode::OK, 'list' ) );
		$this->assertSame( $expected, $actual );
		$this->tool( ExitCode::NEEDS_A_PERSON, 'port', '7' );
		$conflict = (string) file_get_contents( "{$this->on->core}/" . self::ACCOUNT );
		$this->assertStringContainsString( '<<<<<<<', $conflict );
		$this->assertStringNotContainsString( '|||||||', $conflict );
		$this->assertStringNotContainsString( "\r", $conflict );
		$this->assertDirectoryDoesNotExist( "{$this->on->core}/.git/rr-cache" );
	}

	/**
	 * A resolution that git remembers from an earlier time does not hide a conflict.
	 */
	public function test_git_resolves_no_conflict_by_itself(): void {
		$this->edit_the_account_in_core();
		$this->on->git( 'config', 'rerere.enabled', 'true' );
		$this->on->git( 'config', 'rerere.autoUpdate', 'true' );
		$this->tool( ExitCode::NEEDS_A_PERSON, 'port', '7' );
		$this->on->git( 'rerere' );
		file_put_contents( "{$this->on->core}/" . self::ACCOUNT, "<?php\n// Resolved long ago.\n" );
		$this->on->git( 'add', self::ACCOUNT );
		$this->on->git( 'rerere' );
		$this->on->git( 'switch', '-q', '--discard-changes', 'trunk' );
		$this->tool( ExitCode::NEEDS_A_PERSON, 'port', '7', '--branch', 'again' );
		$this->assertStringContainsString( '<<<<<<<', (string) file_get_contents( "{$this->on->core}/" . self::ACCOUNT ) );
		$this->assertSame( self::ACCOUNT, $this->on->git( 'diff', '--name-only', '--diff-filter=U' ) );
	}

	/**
	 * Attributes in the checkout's own .git folder cannot be turned off. When they change a merge, the tool notices and stops.
	 */
	public function test_other_conflicts_than_expected_stop_the_port(): void {
		$this->edit_the_account_in_core();
		Folders::write( $this->on->core, array( '.git/info/attributes' => "*.php merge=union\n" ) );
		$output = $this->tool( ExitCode::STOPPED, 'port', '7' );
		$this->assertStringContainsString( 'does not find the same conflicts as the tool', $output );
		$this->assertStringContainsString( 'Expected: ' . self::ACCOUNT, $output );
	}

	/**
	 * The same when git finds one more conflict than the tool.
	 */
	public function test_more_conflicts_than_expected_stop_the_port(): void {
		$file = 'client/index.js';
		$core = 'plugins/woocommerce/client/woopayments/index.js';
		$text = implode( "\n", range( 1, 20 ) ) . "\n";
		$this->on->commit( $this->on->extension, 'Many lines (#8)', array( $file => $text ) );
		$this->tool( ExitCode::OK, 'port', '8' );
		$this->edit_the_account_in_core();
		$this->on->commit( $this->on->core, 'The last line in core', array( $core => "{$text}21\n" ) );
		$account = 'includes/class-wc-payments-account.php';
		$code    = (string) file_get_contents( "{$this->on->extension}/$account" );
		$this->on->commit(
			$this->on->extension,
			'Two files (#9)',
			array(
				$account => str_replace( "return 'FR';", "return 'DE';", $code ),
				$file    => "0\n$text",
			)
		);
		$this->assertSame( array( self::ACCOUNT ), array_keys( (array) $this->facts( ExitCode::NEEDS_A_PERSON, 'port', '9', '--dry-run' )['conflicts'] ) );
		Folders::write( $this->on->core, array( '.git/info/attributes' => "$core -merge\n" ) );
		$this->assertStringContainsString( 'Expected: ' . self::ACCOUNT . "\nFound: $core, " . self::ACCOUNT, $this->tool( ExitCode::STOPPED, 'port', '9' ) );
	}

	/**
	 * The committer of a port is the person that the checkout's own settings name.
	 */
	public function test_the_committer(): void {
		foreach ( array( 'GIT_AUTHOR_NAME', 'GIT_AUTHOR_EMAIL', 'GIT_COMMITTER_NAME', 'GIT_COMMITTER_EMAIL' ) as $name ) {
			unset( $this->on->environment[ $name ] );
		}
		$this->on->git( 'config', 'user.name', 'Only Here' );
		$this->on->git( 'config', 'user.email', 'here@example.invalid' );
		$this->tool( ExitCode::OK, 'port', '3' );
		$this->assertStringEndsWith( ', Only Here <here@example.invalid> 1800000000 +0000', $this->people( 'HEAD' ) );
	}

	/**
	 * A file in the tooling folder that git ignores still changes the fingerprint, so it stops a port, and `doctor` names it.
	 */
	public function test_an_ignored_file_in_the_tooling_folder(): void {
		$file = 'tools/woopayments-port/config/.DS_Store';
		Folders::write(
			$this->on->core,
			array(
				$file               => 'x',
				'.git/info/exclude' => ".DS_Store\n",
			)
		);
		foreach ( array( array( ExitCode::STOPPED, 'port', '3' ), array( ExitCode::FINDINGS, 'doctor' ) ) as $call ) {
			$this->assertStringContainsString( '  config/.DS_Store', $this->tool( ...$call ) );
		}
	}

	/**
	 * The class that starts git runs each command it lists somewhere, so the lists are not longer than they need to be.
	 */
	public function test_every_allowed_git_command_is_used(): void {
		$code = implode( "\n", Folders::read( TinyExtension::PACKAGE . '/src' ) );
		preg_match_all( "/^\t\t'([a-z-]+)',(?: \/\/ Import only\.)?$/m", $this->lists_of_git_commands(), $listed );
		$this->assertGreaterThan( 20, count( $listed[1] ) );
		foreach ( $listed[1] as $command ) {
			$this->assertMatchesRegularExpression( "/array(?:_merge)?\(\s*(?:array\(\s*)?'$command',?\s/", $code, "git $command is allowed and not used." );
		}
	}

	/**
	 * A file that git does not know and that is in the way stops the port, and leaves no branch behind.
	 */
	public function test_a_file_in_the_way(): void {
		$path = 'plugins/woocommerce/changelog/woopayments-3';
		Folders::write( $this->on->core, array( $path => "Mine.\n" ) );
		$before = $this->on->git( 'for-each-ref' );
		$this->assertStringContainsString( $path, $this->tool( ExitCode::STOPPED, 'port', '3' ) );
		$this->assertSame( $before, $this->on->git( 'for-each-ref' ) );
		$this->assertSame( 'trunk', $this->on->git( 'branch', '--show-current' ) );
		$this->assertStringEqualsFile( "{$this->on->core}/$path", "Mine.\n" );
	}

	/**
	 * The fingerprint in the trailer covers every file that decides the output, and not the rows that a port adds.
	 */
	public function test_the_fingerprint(): void {
		$tool  = "{$this->on->core}/tools/woopayments-port";
		$first = ToolVersion::fingerprint( $tool );
		foreach ( array( 'src/Stopped.php', 'config/names.json', 'config/exceptions.json', 'templates/OldNames.php.template', 'data/name-table.json', 'data/pull-numbers.json', 'data/reference-exceptions.json', 'composer.lock' ) as $file ) {
			$good = (string) file_get_contents( "$tool/$file" );
			file_put_contents( "$tool/$file", "$good " );
			$this->assertNotSame( $first, ToolVersion::fingerprint( $tool ), $file );
			file_put_contents( "$tool/$file", $good );
		}
		Folders::write( $tool, array( 'data/name-table-pr-3.json' => '{}' ) );
		$this->assertSame( $first, ToolVersion::fingerprint( $tool ) );
	}

	/**
	 * Without the tooling folder in a commit, `doctor` says so and the commands that need it stop.
	 */
	public function test_the_tooling_folder_must_be_committed(): void {
		$this->on->git( 'rm', '-r', '-q', '--cached', 'tools' );
		$this->on->git( 'commit', '-q', '-m', 'Take the tool out' );
		$this->assertStringContainsString( 'These files of tools/woopayments-port are not as the current commit has them.', $this->tool( ExitCode::FINDINGS, 'doctor' ) );
		$this->assertStringContainsString( '  src/SelfCheck.php', $this->tool( ExitCode::STOPPED, 'port', '3' ) );
	}

	/**
	 * The source of the two classes that list git commands.
	 */
	private function lists_of_git_commands(): string {
		return file_get_contents( TinyExtension::PACKAGE . '/src/Git/Checkout.php' ) . file_get_contents( TinyExtension::PACKAGE . '/src/Git/Workshop.php' );
	}

	/**
	 * Paths whose content differs.
	 *
	 * @param array<string, string> $before Files before.
	 * @param array<string, string> $after  Files after.
	 * @return list<string>
	 */
	private function changed( array $before, array $after ): array {
		return array_keys( array_diff_assoc( $before, $after ) + array_diff_assoc( $after, $before ) );
	}
}
