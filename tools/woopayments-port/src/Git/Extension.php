<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Git;

use Automattic\WooCommerce\WooPaymentsPort\Stopped;

/**
 * The engineer's clone of the extension. The tool changes nothing there, and never fetches: a commit that is missing is for
 * the engineer to fetch.
 */
final class Extension {

	/** What the tool may run here. All of these only read. */
	private const ALLOWED = array( 'cat-file', 'diff-tree', 'log', 'ls-tree', 'merge-base', 'rev-list', 'rev-parse' );

	/**
	 * Git in this clone.
	 *
	 * @var Git
	 */
	public readonly Git $git;

	/**
	 * What to call the clone's main line, for people.
	 *
	 * @var string
	 */
	public readonly string $name;

	/**
	 * Opens the clone.
	 *
	 * @param string $folder Its folder.
	 * @param string $shown  The same, for people.
	 * @param string $branch The extension's main branch.
	 * @param string $url    Where the extension can be cloned from.
	 */
	public function __construct( string $folder, private readonly string $shown, private readonly string $branch, string $url ) {
		if ( ! file_exists( "$folder/.git" ) ) {
			throw new Stopped( "There is no clone of the extension at $shown. Clone $url there, or say where yours is, with --extension=<folder> or the environment variable WOOPAYMENTS_PORT_EXTENSION." );
		}
		$this->git  = new Git( $folder, self::ALLOWED );
		$this->name = "origin/$branch of $shown";
	}

	/**
	 * The newest commit of the extension's main branch, as last fetched.
	 */
	public function main(): string {
		return $this->git->id( "refs/remotes/origin/$this->branch" ) ?? throw new Stopped( "The clone of the extension at $this->shown has no origin/$this->branch. Run `git fetch origin` there." );
	}

	/**
	 * The day of that commit.
	 */
	public function newest_day(): string {
		return trim( $this->git->run( array( 'log', '-1', '--no-show-signature', '--format=%cs', $this->main() ) ) );
	}

	/**
	 * The extension's main line, newest first: one commit for each merged pull request.
	 *
	 * @param string|null $after Leave out this commit and all before it.
	 * @param string|null $to    The commit to look back from, if it is not the newest.
	 * @return array<string, string> Commit messages keyed by commit.
	 */
	public function main_line( ?string $after = null, ?string $to = null ): array {
		return $this->git->messages( '--first-parent', $to ?? $this->main(), ...( null === $after ? array() : array( "^$after" ) ) );
	}

	/**
	 * The full id of any commit in the clone.
	 *
	 * @param string $wanted A commit.
	 */
	public function commit( string $wanted ): string {
		return $this->git->id( "$wanted^{commit}" ) ?? throw new Stopped( "The clone of the extension at $this->shown does not have the commit $wanted. Run `git fetch origin` there. A branch that you did not check out there is origin/<branch>, and the commit of a deleted branch needs: git fetch origin <its full id>" );
	}

	/**
	 * The commit to port.
	 *
	 * @param string $wanted The number of a merged pull request, or any commit or branch.
	 */
	public function find( string $wanted ): string {
		if ( 1 !== preg_match( '/^#?(\d{1,6})$/D', $wanted, $number ) ) {
			return $this->commit( $wanted );
		}
		foreach ( $this->main_line() as $commit => $message ) {
			if ( self::number( $message ) === (int) $number[1] ) {
				return $commit;
			}
		}
		throw new Stopped( "No commit of $this->name ends its subject with (#$number[1]). If the pull request is merged, run `git fetch origin` there. If it is not, give its branch instead of the number." );
	}

	/**
	 * Whether the extension's main branch has a commit, on its main line or through a merge.
	 *
	 * @param string $commit Full commit id.
	 */
	public function has_merged( string $commit ): bool {
		return 0 === $this->git->attempt( array( 'merge-base', '--is-ancestor', $commit, $this->main() ), array( 0, 1 ) )[0];
	}

	/**
	 * Those of some commits that the extension's main branch does not have. A commit that is not in the clone is one of them.
	 *
	 * @param list<string> $commits Commit ids.
	 * @return list<string>
	 */
	public function not_merged( array $commits ): array {
		return array_values( array_diff( $commits, $this->git->items( array( 'rev-list', $this->main() ) ) ) );
	}

	/**
	 * Where the branch of a commit left the main line, or null for a commit of the main line itself.
	 *
	 * @param string $commit Full commit id.
	 */
	public function branch_start( string $commit ): ?string {
		$main = $this->main();
		$line = $this->git->items( array( 'rev-list', '--first-parent', $main ) );
		if ( in_array( $commit, $line, true ) ) {
			return null;
		}
		// When the branch is merged, the oldest commit of the main line that has it is its merge. The main line before that counts.
		$with               = array_intersect( $line, $this->git->items( array( 'rev-list', '--ancestry-path', "$commit..$main" ) ) );
		[ $status, $start ] = $this->git->attempt( array( 'merge-base', $commit, $with ? end( $with ) . '^1' : $main ), array( 0, 1 ) );
		return 0 === $status ? trim( $start ) : throw new Stopped( "The extension commit $commit shares no history with $this->name." );
	}

	/**
	 * The pull request that a message names at the end of its first line, as GitHub writes it, or null.
	 *
	 * @param string $message Commit message.
	 */
	public static function number( string $message ): ?int {
		return 1 === preg_match( '/^[^\n]*\(#(\d+)\)[ \t\r]*(?:\n|$)/D', $message, $number ) ? (int) $number[1] : null;
	}
}
