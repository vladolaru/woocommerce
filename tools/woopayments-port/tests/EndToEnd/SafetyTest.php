<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\EndToEnd;

use Automattic\WooCommerce\WooPaymentsPort\ExitCode;
use Automattic\WooCommerce\WooPaymentsPort\Git\Core;
use Automattic\WooCommerce\WooPaymentsPort\Git\Extension;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\Folders;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\TinyExtension;

/**
 * What the tool never does, one test for each line of that list in the README, and what every command may leave behind.
 */
final class SafetyTest extends ScenarioTestCase {

	/**
	 * It never pushes: the origin is as it was after a port, and git refuses to be asked.
	 */
	public function test_it_never_pushes(): void {
		$origin = $this->on->git( 'ls-remote', 'origin' );
		$this->tool( ExitCode::OK, 'port', '3' );
		$this->assertSame( $origin, $this->on->git( 'ls-remote', 'origin' ) );
		$this->never_runs( 'push', 'send-pack' );
	}

	/**
	 * It never opens a pull request: it runs no program but git, PHP itself, and Node with the script in src/Scripts/.
	 */
	public function test_it_never_opens_a_pull_request(): void {
		$found = array();
		foreach ( Folders::read( TinyExtension::PACKAGE . '/src' ) as $path => $code ) {
			if ( 1 === preg_match( '/\b(?:proc_open|shell_exec|exec|system|passthru|popen|pcntl_exec)\(/', $code ) || 1 === preg_match( '/(?:=|\(|\s)`[^`\n]*`(?:;|\))/', (string) preg_replace( '~^\s*(?:\*|//|/\*).*$|\'[^\'\n]*\'|"[^"\n]*"~m', '', $code ) ) ) {
				$found[] = $path;
			}
		}
		$known = array( 'Git/Git.php', 'Scripts/ScriptParser.php' );
		$this->assertSame( $known, array_values( array_filter( $found, static fn( string $path ): bool => ! str_starts_with( $path, 'Import/' ) ) ), 'A new place that starts programs needs a review.' );
	}

	/**
	 * It never contacts a server. No code can open a connection, the only web addresses are in texts, and git runs no command
	 * that reads or writes a remote. The one `fetch` of the import reads a folder on this machine.
	 */
	public function test_it_never_contacts_a_server(): void {
		$found = array();
		foreach ( array( 'src', 'bin', 'templates' ) as $folder ) {
			foreach ( Folders::read( TinyExtension::PACKAGE . "/$folder" ) as $path => $code ) {
				if ( 1 === preg_match( '~\b(?:curl_\w+|fsockopen|pfsockopen|stream_(?:socket|context)_\w+|socket_\w+|get_headers|gethostbyname|dns_\w+|SoapClient|fetch|XMLHttpRequest)\s*\(|\b(?:fopen|file|file_get_contents|copy|readfile)\(\s*[\'"](?:https?|ftp)|require\(\s*[\'"](?:node:)?(?:https?|net|tls|dns|dgram)[\'"]|api\.github\.com~', $code ) ) {
					$found[] = "$folder/$path";
				}
			}
		}
		$this->assertSame( array(), $found );
		$this->never_runs( 'fetch', 'pull', 'clone', 'ls-remote', 'remote', 'submodule' );
	}

	/**
	 * It never makes or switches a branch, whatever the port ends in.
	 */
	public function test_it_never_makes_or_switches_a_branch(): void {
		$branches = fn(): array => array( $this->on->git( 'for-each-ref', '--format=%(refname)' ), $this->on->git( 'branch', '--show-current' ) );
		$this->edit_the_account_in_core();
		$before   = $branches();
		$this->tool( ExitCode::OK, 'port', '4' );
		$this->tool( ExitCode::OK, 'port', '6' );
		$this->tool( ExitCode::NEEDS_A_PERSON, 'port', '7' );
		$this->assertSame( $before, $branches() );
		$this->never_runs( 'branch', 'checkout', 'switch', 'update-ref', 'symbolic-ref', 'worktree' );
	}

	/**
	 * It never rewrites history: a port is one new commit on top of the one that was there, and no other branch moves.
	 */
	public function test_it_never_rewrites_history(): void {
		$before = $this->on->git( 'for-each-ref', '--exclude=refs/heads/work' );
		$head   = $this->on->git( 'rev-parse', 'HEAD' );
		$this->tool( ExitCode::OK, 'port', '3' );
		$this->assertSame( $before, $this->on->git( 'for-each-ref', '--exclude=refs/heads/work' ) );
		$this->assertSame( $head, $this->on->git( 'rev-parse', 'HEAD^' ) );
		$this->never_runs( 'rebase', 'reset', 'filter-branch', 'commit', 'replace' );
	}

	/**
	 * It never changes the clone of the extension, and never fetches there: content, branches, settings and working files are as
	 * they were after every command. ImportTest has the same for the import.
	 */
	public function test_it_never_changes_the_clone_of_the_extension(): void {
		$this->edit_the_account_in_core();
		$before = Folders::read( $this->on->clone );
		foreach ( array( array( 'doctor' ), array( 'list' ), array( 'port', '4' ), array( 'verify', 'HEAD' ), array( 'port', '6' ), array( 'explain', self::ACCOUNT, $this->on->commits['base'] ), array( 'rewrite', $this->on->commits['base'] ) ) as $command ) {
			$this->tool( ExitCode::OK, ...$command );
		}
		$this->tool( ExitCode::NEEDS_A_PERSON, 'port', '7' );
		$this->assertSame( array(), $this->changed( $before, Folders::read( $this->on->clone ) ) );
		$this->never_runs( 'fetch', 'pull', 'clone' );
		preg_match( '/ALLOWED = array\((.*)\);/', (string) file_get_contents( TinyExtension::PACKAGE . '/src/Git/Extension.php' ), $list );
		$this->assertSame( " 'cat-file', 'diff-tree', 'log', 'ls-tree', 'merge-base', 'rev-list', 'rev-parse' ", $list[1] ?? '', 'Only commands that read may run there.' );
	}

	/**
	 * Checks that git commands are refused in both clones.
	 *
	 * @param string ...$commands The commands.
	 */
	private function never_runs( string ...$commands ): void {
		foreach ( array( ( new Core( $this->on->core ) )->git, ( new Extension( $this->on->clone, 'the clone', 'develop', '' ) )->git ) as $git ) {
			foreach ( $commands as $command ) {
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
	 * The lists of allowed git commands are not longer than they need to be.
	 */
	public function test_every_allowed_git_command_is_used(): void {
		$sources = array_filter( Folders::read( TinyExtension::PACKAGE . '/src' ), static fn( string $path ): bool => ! str_starts_with( $path, 'Import/' ), ARRAY_FILTER_USE_KEY );
		$code    = (string) preg_replace( '/const (?:ALLOWED|COMMANDS) = array\(.*?\);/s', '', implode( "\n", $sources ) );
		preg_match_all( '/const (?:ALLOWED|COMMANDS) = array\((.*?)\);/s', $sources['Git/Core.php'] . $sources['Git/Extension.php'] . $sources['Git/Objects.php'], $lists );
		preg_match_all( "/'([a-z-]+)'/", implode( "\n", $lists[1] ), $listed );
		$this->assertCount( 3, $lists[1] );
		foreach ( array_unique( $listed[1] ) as $command ) {
			$this->assertSame( 1, preg_match( "/array(?:_merge)?\(\s*(?:array\(\s*)?'$command',?\s/", $code ), "git $command is allowed and not used." );
		}
	}

	/**
	 * Few places write files, and each is known.
	 */
	public function test_few_places_write_files(): void {
		$found = array();
		foreach ( Folders::read( TinyExtension::PACKAGE . '/src' ) as $path => $code ) {
			if ( ! str_starts_with( $path, 'Import/' ) && 1 === preg_match( '/(?<![\w>:])(?:file_put_contents|fopen|mkdir|rename|unlink|rmdir|copy|touch|symlink|link|tempnam)\(|Files::write\(/', $code ) ) {
				$found[] = $path;
			}
		}
		$this->assertSame( array( 'Cli/Commands/Rewrite.php', 'Files.php', 'Git/Objects.php', 'Stages/Port/Report.php' ), $found, 'A new place that writes files needs a review.' );
	}

	/**
	 * Commands that only look change nothing in core. Some write git objects that nothing uses, and none leaves a temporary file.
	 */
	public function test_commands_that_look_change_nothing(): void {
		$this->tool( ExitCode::OK, 'port', '4' );
		$folder                          = Folders::make();
		$this->on->environment['TMPDIR'] = $folder;
		$before                          = Folders::read( $this->on->core );
		$this->tool( ExitCode::OK, 'list' );
		$this->tool( ExitCode::OK, 'explain', self::ACCOUNT, $this->on->commits['base'] );
		$this->tool( ExitCode::OK, 'doctor' );
		$this->assertSame( array(), $this->changed( $before, Folders::read( $this->on->core ) ) );
		$this->tool( ExitCode::OK, 'verify', 'HEAD' );
		$this->tool( ExitCode::OK, 'rewrite', $this->on->commits['base'] );
		$this->assertSame( array(), array_filter( $this->changed( $before, Folders::read( $this->on->core ) ), static fn( string $path ): bool => ! str_starts_with( $path, '.git/objects/' ) ) );
		$this->assertSame( array(), Folders::read( $folder ) );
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
	 * `doctor` notices a git that is too old. The stand-in only says another version.
	 */
	public function test_an_old_git(): void {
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
	 * The engineer's own git settings and variables do not change what the tool reads: not the converted files, not the list, and
	 * not the check of a port. They do count for the cherry-pick, as for any other.
	 */
	public function test_own_git_settings_do_not_change_what_is_read(): void {
		$this->tool( ExitCode::OK, 'port', '4' );
		$this->on->commit( $this->on->extension, 'Open a café (#8)', array( 'client/index.js' => "// Café.\n" ) );
		$look     = fn(): array => array( $this->facts( ExitCode::OK, 'verify', 'HEAD' ), $this->facts( ExitCode::OK, 'list' ), $this->facts( ExitCode::OK, 'port', '8', '--dry-run' ) );
		$expected = $look();
		$folder   = dirname( $this->on->core );
		Folders::write(
			$folder,
			array(
				'gitattributes' => "* merge=ours -diff\n*.php merge=union\n",
				'gitconfig'     => "[core]\n\tattributesFile = $folder/gitattributes\n\tquotePath = true\n\tautocrlf = true\n[merge]\n\trenormalize = true\n\tconflictStyle = zdiff3\n[diff]\n\talgorithm = patience\n\trenames = copies\n\tnoprefix = true\n[status]\n\tbranch = true\n\tshort = false\n[i18n]\n\tlogOutputEncoding = ISO-8859-1\n[grep]\n\tpatternType = fixed\n[log]\n\tshowSignature = true\n[color]\n\tui = always\n",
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
		$this->assertSame( $expected, $look() );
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
		$this->assertSame( 'Ext Author <author@example.invalid> 1700000180 +0100, Only Here <here@example.invalid> 1800000000 +0000', $this->people( 'HEAD' ) );
	}

	/**
	 * `list` counts every merged pull request once: ported, not ported, in code that core removed, or without code for core. A
	 * change that is in core twice is named, because someone must look at it.
	 */
	public function test_the_list(): void {
		$count = fn( array $facts ): array => array( $facts['ported'], array_keys( (array) $facts['not_ported'] ), array_keys( (array) $facts['removed_code'] ), $facts['without_code'] );
		$of    = $this->on->commits;
		$this->assertSame( array( 0, array( $of['account'], $of['new-class'], $of['conflict'] ), array( $of['removed-only'] ), 1 ), $count( $this->facts( ExitCode::OK, 'list' ) ) );
		$this->tool( ExitCode::OK, 'port', '3' );
		$facts = $this->facts( ExitCode::OK, 'list' );
		$this->assertSame( array( 1, array( $of['new-class'], $of['conflict'] ), array( $of['removed-only'] ), 1 ), $count( $facts ) );
		$this->assertSame(
			array(
				'main_line'  => 'origin/develop of ../woocommerce-payments',
				'commit'     => $of['conflict'],
				'newest_day' => gmdate( 'Y-m-d', 1700000421 + 7200 ),
			),
			$facts['extension']
		);
		$first = $this->on->git( 'rev-parse', 'HEAD' );
		$this->tool( ExitCode::OK, 'port', '3', '--force' );
		$this->assertSame( array( $of['account'] => array( $this->on->git( 'rev-parse', 'HEAD' ), $first ) ), $this->facts( ExitCode::FINDINGS, 'list' )['twice'] );
	}

	/**
	 * A branch that was ported and is merged later. A merge commit counts as ported, because it names the branch's last commit. A
	 * squashed one does not: its port by number brings what is new since, and here that is only the changelog entry.
	 */
	public function test_the_list_after_a_branch_is_merged(): void {
		$this->tool( ExitCode::OK, 'port', '4' );
		$this->branch_in_the_extension( 'develop', array( 'includes/class-wc-payments-refunds.php' => "<?php\n/**\n * Refunds.\n */\n\nclass WC_Payments_Refunds {\n}\n" ) );
		$this->assertSame( array(), $this->facts( ExitCode::OK, 'list' )['branches'] );
		$this->tool( ExitCode::OK, 'port', 'origin/fix/thing' );
		$waiting = fn(): array => array_keys( (array) $this->facts( ExitCode::OK, 'list' )['not_ported'] );
		$before  = $waiting();
		$last    = $this->on->git_in( $this->on->extension, 'rev-parse', 'fix/thing' );
		$port    = $this->on->git( 'rev-parse', 'HEAD' );
		$this->assertSame( array( $last => array( $port ) ), $this->facts( ExitCode::OK, 'list' )['branches'] );
		$this->assertStringContainsString( "not on the extension's main line, 1. Their pull requests may still be open. If one was squashed, port it by its number too: that brings what is new since.\n  branch      " . substr( $last, 0, 12 ) . " in core as $port\n", $this->tool( ExitCode::OK, 'list' ) );
		$develop = $this->on->git_in( $this->on->extension, 'rev-parse', 'develop' );
		$this->merge_the_branch( '--no-ff' );
		$this->assertSame( $before, $waiting() );
		$this->assertStringNotContainsString( 'Ports of branches', $this->tool( ExitCode::OK, 'list' ) );

		$this->on->git_in( $this->on->extension, 'reset', '-q', '--hard', $develop );
		$merged = $this->merge_the_branch( '--squash' );
		$this->assertSame( array( ...$before, $merged ), $waiting() );
		$this->assertSame( array( $last => array( $port ) ), $this->facts( ExitCode::OK, 'list' )['branches'] );
		$this->tool( ExitCode::OK, 'port', '8' );
		$this->assertSame( 'plugins/woocommerce/changelog/woopayments-8', $this->on->git( 'diff', '--name-only', 'HEAD^' ) );
		$this->assertSame( $before, $waiting() );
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
