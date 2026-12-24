<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Port;

use Automattic\WooCommerce\WooPaymentsPort\Git\Trailers;
use Automattic\WooCommerce\WooPaymentsPort\Import\ImportVerifier;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * Makes one core commit again and compares.
 *
 * The commit's trailers only say which extension commit to look at. Where the change starts is worked out here, the same
 * way a port does it, because a commit that chooses its own range could hide or undo other changes.
 */
final class CommitVerifier {

	/**
	 * Takes the tool's parts.
	 *
	 * @param Toolkit $tool The tool's parts.
	 */
	public function __construct( private readonly Toolkit $tool ) {
	}

	/**
	 * Compares a commit with what the tool makes from the same source.
	 *
	 * @param string $commit           Core commit.
	 * @param bool   $is_offline       Whether to stop, and not to fetch, when the extension commit is not known here.
	 * @param bool   $accepts_unmerged Whether the extension commit may be missing from the extension's main branch.
	 * @return array{commit: string, source: string, source_title: string, source_is_merged: bool, main_branch: string, checked: string, made_with: string, checked_with: string, identical: bool, problems: list<string>, conflicts: array<string, string>, new_names: array<string, string>, differences: array<string, string>}
	 */
	public function verify( string $commit, bool $is_offline, bool $accepts_unmerged ): array {
		$git         = $this->tool->workshop->git;
		$message     = $git->run( array( 'log', '-1', '--format=%B', $commit ) );
		$parents     = $git->items( array( 'rev-parse', "$commit^@" ) );
		$expected    = ( new ImportVerifier( $this->tool ) )->expected( $commit, $parents ) // Import only.
			?? $this->port( $commit, $parents, $message, $is_offline );
		$differences = array();
		foreach ( $git->items( array( 'diff-tree', '-r', '-z', '--name-only', '--no-renames', $expected->tree, $commit ), "\0" ) as $path ) {
			$diff                 = $git->run( array( 'diff', '--no-renames', '--unified=0', $expected->tree, $commit, '--', $path ) );
			$differences[ $path ] = (string) preg_replace( '/\Adiff .*\n|^index .*\n/m', '', rtrim( $diff ) );
		}
		$is_merged = $this->tool->workshop->is_merged( $expected->source );
		$problems  = $expected->problems;
		if ( ! $is_merged && ! $accepts_unmerged ) {
			$problems[] = 'The extension commit is not merged, so nobody may have approved the change there. Check again when it is, or pass --unmerged to check only the files.';
		}
		return array(
			'commit'           => $commit,
			'source'           => $expected->source,
			'source_title'     => trim( $git->run( array( 'log', '-1', '--format=%s', $expected->source ) ) ),
			'source_is_merged' => $is_merged,
			'main_branch'      => $this->tool->main_branch(),
			'checked'          => $expected->checked,
			'made_with'        => Trailers::values( $message, Trailers::TOOL )[0] ?? 'the commit does not say',
			'checked_with'     => $this->tool->version(),
			'identical'        => ! $differences && ! $problems,
			'problems'         => $problems,
			'conflicts'        => $expected->conflicts,
			'new_names'        => $expected->names,
			'differences'      => $differences,
		);
	}

	/**
	 * What the tool makes for a port.
	 *
	 * @param string       $commit     Core commit.
	 * @param list<string> $parents    Its parents.
	 * @param string       $message    Its message.
	 * @param bool         $is_offline Whether not to fetch.
	 */
	private function port( string $commit, array $parents, string $message, bool $is_offline ): Expected {
		$workshop = $this->tool->workshop;
		$sources  = Trailers::values( $message, Trailers::COMMIT );
		if ( 1 !== count( $sources ) || 1 !== count( $parents ) ) {
			throw new Stopped( "$commit names " . count( $sources ) . ' extension commits in ' . Trailers::COMMIT . ' trailers and has ' . count( $parents ) . ' parents. Only a commit with exactly one of each can be checked, and the merge of the import.' );
		}
		[ $source ] = $sources;
		[ $parent ] = $parents;
		if ( null === $workshop->git->id( "$source^{commit}" ) && ! $is_offline ) {
			$workshop->fetch_commit( $this->tool->extension_address(), $source );
		}
		$start    = SourceCommit::branch_start( $workshop, $source );
		$plan     = ( new PortPlanner( $this->tool ) )->plan( SourceCommit::read( $workshop, $source, $start ), $parent, $this->tool->names_at( $parent ) );
		$problems = array();
		foreach ( array( Trailers::PULL_REQUEST, Trailers::SINCE ) as $name ) {
			$says  = Trailers::values( $message, $name );
			$right = Trailers::values( $plan->message, $name );
			if ( $says !== $right ) {
				$problems[] = "The trailer $name says " . ( $says ? implode( ' and ', $says ) : 'nothing' ) . ', and a port of this extension commit ' . ( $right ? "says $right[0]" : 'has no such trailer' ) . '. The check does not believe the trailer; people might.';
			}
		}
		return new Expected(
			$plan->tree,
			$source,
			"Checked: the extension's change from {$plan->source->before} to $source" . ( null === $start ? ', one commit of its main branch.' : ', all commits of a branch.' ),
			$problems,
			$plan->conflicts,
			array_map( static fn( array $row ): string => $row['name'], $plan->names )
		);
	}
}
