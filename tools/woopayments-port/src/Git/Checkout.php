<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Git;

use Automattic\WooCommerce\WooPaymentsPort\Stopped;

/**
 * The core checkout the tool sits in. Every branch and commit the tool can add to it is made by a method of this class.
 *
 * The safety rails, each with a test in tests/EndToEnd/SafetyTest.php:
 *
 * - It never pushes and never opens a pull request. The commands to do so are printed for the developer.
 * - It never rewrites existing history: it only adds a new branch, and commits on top of it.
 * - It refuses a checkout with uncommitted changes.
 * - It refuses to port the same extension commit twice, unless forced.
 * - A dry run calls none of the methods under "Changes to the repository".
 *
 * Outside this class, two commands write files, and nothing else does: `pull-requests` updates data/pull-numbers.json, and
 * `rewrite --export` fills a new folder that you name.
 */
final class Checkout {

	private const ALLOWED = array(
		// These only read.
		'diff',
		'log',
		'rev-parse',
		'status',
		'var',
		// These add to the repository. None of them can move or drop an existing commit the way the methods below call them.
		'add',
		'cherry-pick',
		'commit',
		'fetch',
		'switch',
	);

	/**
	 * Git access to the checkout.
	 *
	 * @var Git
	 */
	public readonly Git $git;

	/**
	 * Opens the checkout.
	 *
	 * @param string $folder Root of the core checkout.
	 */
	public function __construct( public readonly string $folder ) {
		// Git 2.54 and newer also run hooks that are written in the settings, each with a name. They are turned off one by one.
		preg_match_all( '/^hook\.(.+)\.[^.]+$/m', ( new Git( $folder, array( 'config' ) ) )->attempt( array( 'config', '--name-only', '--get-regexp', '^hook\.' ) )->output, $found );
		$this->git = new Git( $folder, self::ALLOWED, array(), array_map( static fn( string $name ): string => "hook.$name.enabled=false", array_values( array_unique( $found[1] ) ) ) );
	}

	/**
	 * The folder that holds the checkout's git objects, shared by all its worktrees.
	 */
	public function objects(): string {
		return trim( $this->git->run( array( 'rev-parse', '--path-format=absolute', '--git-path', 'objects' ) ) );
	}

	/**
	 * Whether a branch exists.
	 *
	 * @param string $name Branch name.
	 */
	public function has_branch( string $name ): bool {
		return null !== $this->git->id( "refs/heads/$name" );
	}

	/**
	 * The commit that is checked out.
	 */
	public function head(): string {
		return $this->git->id( 'HEAD' ) ?? throw new Stopped( "$this->folder has no commit checked out." );
	}

	/**
	 * The name of the current branch, or `HEAD` when none is checked out.
	 */
	public function branch(): string {
		return trim( $this->git->run( array( 'rev-parse', '--abbrev-ref', 'HEAD' ) ) );
	}

	/**
	 * Changes to tracked files that are not committed.
	 *
	 * @return list<string>
	 */
	public function uncommitted(): array {
		return $this->git->items( array( 'status', '--porcelain', '--untracked-files=no' ) );
	}

	/**
	 * Files with conflicts that are not resolved yet.
	 *
	 * @return list<string>
	 */
	public function unresolved(): array {
		return $this->git->items( array( 'diff', '--name-only', '--diff-filter=U', '-z' ), "\0" );
	}

	/**
	 * Tracked files with changes that are not staged.
	 *
	 * @return list<string>
	 */
	public function unstaged(): array {
		return $this->git->items( array( 'diff', '--name-only', '-z' ), "\0" );
	}

	/**
	 * Files whose staged content still has conflict marks in it.
	 *
	 * @param list<string> $paths The files to look at.
	 * @return list<string>
	 */
	public function with_conflict_marks( array $paths ): array {
		if ( ! $paths ) {
			return array();
		}
		$result = $this->git->attempt( array( 'diff', '--cached', '--check', '--', ...$paths ) );
		preg_match_all( '/^(.+):\d+: leftover conflict marker$/m', $result->output, $found );
		return array_values( array_unique( $found[1] ) );
	}

	/**
	 * The person who runs the tool, as git knows them.
	 *
	 * @return array<string, string> The GIT_COMMITTER_* variables.
	 */
	public function committer(): array {
		if ( 1 !== preg_match( '/^(.*) <(.*)> (\d+ [+-]\d+)$/D', trim( $this->git->run( array( 'var', 'GIT_COMMITTER_IDENT' ) ) ), $parts ) ) {
			throw new Stopped( 'git does not know who you are. Set user.name and user.email.' );
		}
		return array(
			'GIT_COMMITTER_NAME'  => $parts[1],
			'GIT_COMMITTER_EMAIL' => $parts[2],
			'GIT_COMMITTER_DATE'  => $parts[3],
		);
	}

	/**
	 * The commits that ported or imported an extension commit, read from the trailers in a commit's history.
	 *
	 * @param string $head Core commit to look back from.
	 * @return array<string, list<string>> Core commits keyed by extension commit.
	 */
	public function ported( string $head ): array {
		if ( 'true' === trim( $this->git->run( array( 'rev-parse', '--is-shallow-repository' ) ) ) ) {
			throw new Stopped( 'This checkout has only the newest part of core\'s history (git clone --depth), so earlier ports cannot be seen. Run: git fetch --unshallow' );
		}
		$ported = array();
		$log    = $this->git->items( array( 'log', '-z', '--format=%H%n%B', '--grep=^' . Trailers::COMMIT . ': ', $head ), "\0" );
		foreach ( $log as $entry ) {
			[ $core, $message ] = explode( "\n", $entry, 2 );
			foreach ( Trailers::values( $message, Trailers::COMMIT ) as $source ) {
				$ported[ $source ][] = $core;
			}
		}
		return $ported;
	}

	/**
	 * Stops unless the checkout has no uncommitted changes.
	 */
	public function require_clean(): void {
		$changes = $this->uncommitted();
		if ( $changes ) {
			throw new Stopped( "The checkout has uncommitted changes. Commit or stash them first:\n" . implode( "\n", array_slice( $changes, 0, 10 ) ) );
		}
	}

	/**
	 * Stops when a branch of this name exists, because the tool never moves an existing branch.
	 *
	 * @param string $name Branch name.
	 */
	public function require_new_branch( string $name ): void {
		if ( str_starts_with( $name, '-' ) || 'HEAD' === $name ) {
			throw new Stopped( "$name cannot be the name of a branch." );
		}
		if ( $this->has_branch( $name ) ) {
			throw new Stopped( "The branch $name already exists, perhaps from an earlier attempt. Delete it, or pass --branch <another name>." );
		}
	}

	// Changes to the repository. Nothing outside this section writes to it.

	/**
	 * Copies a commit from the workshop and creates a branch at it, without switching to it. Git refuses when the branch exists.
	 *
	 * @param Workshop $workshop The workshop that holds the commit.
	 * @param string   $commit   The commit.
	 * @param string   $branch   Name of the new branch.
	 */
	public function add_branch( Workshop $workshop, string $commit, string $branch ): void {
		$this->require_new_branch( $branch );
		$this->copy( $workshop, $commit, ":refs/heads/$branch" );
	}

	/**
	 * Copies a commit from the workshop, creates a branch at it and switches to it. When a file is in the way, git does neither.
	 *
	 * @param Workshop $workshop The workshop that holds the commit.
	 * @param string   $commit   The commit.
	 * @param string   $branch   Name of the new branch.
	 */
	public function switch_to_new_branch( Workshop $workshop, string $commit, string $branch ): void {
		$this->copy( $workshop, $commit, '' );
		$this->git->run( array( 'switch', '--quiet', '--create', $branch, $commit ) );
	}

	/**
	 * Creates a branch at the current commit, switches to it and applies a workshop commit, leaving its conflicts in the files.
	 *
	 * @param Workshop     $workshop  The workshop that holds the commit.
	 * @param string       $commit    The commit whose change is applied.
	 * @param string       $branch    Name of the new branch.
	 * @param list<string> $conflicts The files that must be in conflict, as the tool worked out in the workshop.
	 */
	public function start_with_conflicts( Workshop $workshop, string $commit, string $branch, array $conflicts ): void {
		$this->require_clean();
		$this->require_new_branch( $branch );
		$this->copy( $workshop, $commit, '' );
		$this->git->run( array( 'switch', '--quiet', '--create', $branch ) );
		$result = $this->git->attempt( array( 'cherry-pick', '--no-commit', $commit ) );
		$found  = $this->unresolved();
		if ( array_diff( $conflicts, $found ) || array_diff( $found, $conflicts ) ) {
			throw new Stopped( "In this checkout git does not find the same conflicts as the tool. Something here changes how git merges, for example .git/info/attributes. Undo that, delete the new branch $branch and run the command again.\nExpected: " . implode( ', ', $conflicts ) . "\nFound: " . implode( ', ', $found ) . "\n" . trim( $result->error ) );
		}
	}

	/**
	 * Writes a file and stages it.
	 *
	 * @param string $path    Path in the checkout.
	 * @param string $content File content.
	 */
	public function add_file( string $path, string $content ): void {
		$file = "$this->folder/$path";
		if ( ! is_dir( dirname( $file ) ) ) {
			mkdir( dirname( $file ), 0777, true );
		}
		file_put_contents( $file, $content );
		$this->git->run( array( 'add', '--', $path ) );
	}

	/**
	 * Commits what is staged, as the original author.
	 *
	 * @param string                $message Commit message.
	 * @param array<string, string> $author  The GIT_AUTHOR_* variables.
	 * @return string The new commit.
	 */
	public function commit( string $message, array $author ): string {
		$this->git->run( array( 'commit', '--quiet', '--cleanup=verbatim', '--file=-' ), $message, $author );
		return $this->head();
	}

	/**
	 * Copies a commit's objects from the workshop.
	 *
	 * @param Workshop $workshop The workshop.
	 * @param string   $commit   The commit.
	 * @param string   $target   A colon and the new ref, or nothing.
	 */
	private function copy( Workshop $workshop, string $commit, string $target ): void {
		$workshop->git->run( array( 'update-ref', "refs/results/$commit", $commit ) );
		$this->git->run( array( 'fetch', '--quiet', '--no-tags', '--no-write-fetch-head', $workshop->folder, "refs/results/$commit$target" ) );
	}
}
