<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Port;

use Automattic\WooCommerce\WooPaymentsPort\Git\Workshop;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;

/**
 * An extension commit and the change it made.
 */
final class SourceCommit {

	/**
	 * Holds the facts.
	 *
	 * @param string                                    $commit       The commit.
	 * @param string                                    $before       The state its change is measured against: its parent, or where its branch started.
	 * @param bool                                      $is_branch    Whether it stands for a whole unmerged branch.
	 * @param string                                    $message      Commit message, exactly as stored.
	 * @param int|null                                  $pull_request Number of its pull request, from the end of the subject.
	 * @param array<string, string>                     $author       The GIT_AUTHOR_* variables.
	 * @param array<string, string>                     $committer    The GIT_COMMITTER_* variables.
	 * @param list<array{status: string, path: string}> $changes      Changed extension paths; the status is A, M, D or T.
	 */
	private function __construct(
		public readonly string $commit,
		public readonly string $before,
		public readonly bool $is_branch,
		public readonly string $message,
		public readonly ?int $pull_request,
		public readonly array $author,
		public readonly array $committer,
		public readonly array $changes,
	) {
	}

	/**
	 * Reads a commit.
	 *
	 * @param Workshop    $workshop The workshop.
	 * @param string      $commit   Full commit id.
	 * @param string|null $since    For a whole branch: the commit it started from.
	 */
	public static function read( Workshop $workshop, string $commit, ?string $since = null ): self {
		$fields   = explode( "\0", $workshop->git->run( array( 'log', '-1', '--no-show-signature', '--date=raw', '--format=%P%x00%an%x00%ae%x00%ad%x00%cn%x00%ce%x00%cd%x00', $commit ) ) );
		$message  = explode( "\n\n", $workshop->git->run( array( 'cat-file', 'commit', $commit ) ), 2 )[1] ?? '';
		$parents  = explode( ' ', $fields[0] );
		$is_merge = isset( $parents[1] );
		if ( null === $since && $is_merge ) {
			throw new Stopped( substr( $commit, 0, 12 ) . ' is a merge commit, so its change cannot be told apart from what it merged. Port its branch as one commit instead: bin/woopayments-port port --branch-of <last commit of the branch>' );
		}
		$before  = $since ?? $parents[0];
		$changes = array();
		$parts   = $workshop->git->items( array( 'diff-tree', '-r', '-z', '--name-status', '--no-renames', $before, $commit ), "\0" );
		foreach ( array_chunk( $parts, 2 ) as $pair ) {
			$changes[] = array(
				'status' => $pair[0],
				'path'   => $pair[1] ?? '',
			);
		}
		preg_match( '/^[^\n]*\(#(\d+)\)[ \t\r]*(?:\n|$)/D', $message, $number );
		return new self(
			$commit,
			$before,
			null !== $since,
			$message,
			isset( $number[1] ) ? (int) $number[1] : null,
			array(
				'GIT_AUTHOR_NAME'  => $fields[1],
				'GIT_AUTHOR_EMAIL' => $fields[2],
				'GIT_AUTHOR_DATE'  => $fields[3],
			),
			array(
				'GIT_COMMITTER_NAME'  => $fields[4],
				'GIT_COMMITTER_EMAIL' => $fields[5],
				'GIT_COMMITTER_DATE'  => $fields[6],
			),
			$changes
		);
	}

	/**
	 * Where the change of a commit starts: null for a commit of the extension's main line, whose change is counted from its
	 * parent. Any other commit stands for all commits of its branch, which starts where it left the main line.
	 *
	 * @param Workshop $workshop The workshop.
	 * @param string   $commit   Full commit id.
	 */
	public static function branch_start( Workshop $workshop, string $commit ): ?string {
		$main = $workshop->git->items( array( 'rev-list', '--first-parent', Workshop::EXTENSION ) );
		if ( in_array( $commit, $main, true ) ) {
			return null;
		}
		$onto = Workshop::EXTENSION;
		if ( $workshop->is_merged( $commit ) ) {
			// The oldest commit of the main line that has the branch is its merge. Its first parent is the main line before it.
			$later  = array_intersect( $main, $workshop->git->items( array( 'rev-list', '--ancestry-path', "$commit.." . Workshop::EXTENSION ) ) );
			$merges = array_reverse( $later );
			$onto   = "$merges[0]^1";
		}
		return trim( $workshop->git->run( array( 'merge-base', $commit, $onto ) ) );
	}

	/**
	 * A short name for files and branches: the pull request number, or the start of the commit id.
	 */
	public function short_name(): string {
		return (string) ( $this->pull_request ?? substr( $this->commit, 0, 8 ) );
	}

	/**
	 * Changed paths that pass a test.
	 *
	 * @param callable(string): bool $test The test.
	 * @return list<string>
	 */
	public function paths( callable $test ): array {
		return array_values( array_filter( array_column( $this->changes, 'path' ), $test ) );
	}
}
