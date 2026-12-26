<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Import;

use Automattic\WooCommerce\WooPaymentsPort\Cli\Result;
use Automattic\WooCommerce\WooPaymentsPort\ExitCode;
use Automattic\WooCommerce\WooPaymentsPort\Git\Trailers;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\OtherFiles;
use Automattic\WooCommerce\WooPaymentsPort\Stages\ConvertResult;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * Checks a commit of the import: one of its own commits, or the merge that brings it into core. It makes the import again and
 * compares, so nobody has to read those files.
 */
final class ImportVerifier {

	/** Said before the check of the merge starts, because it can take long. */
	private const BEFORE = "This check makes the whole import again. The first one after an update of the tool converts everything again, which takes about 20 minutes. After that it takes seconds.\n";

	private const FOR_PRACTICE = 'This import is for practice. It must not get into core.';

	/**
	 * Takes the tool's parts.
	 *
	 * @param Toolkit $tool The tool's parts.
	 */
	public function __construct( private readonly Toolkit $tool ) {
	}

	/**
	 * What the check finds, or null when the commit does not belong to the import.
	 *
	 * @param string $wanted Core commit.
	 */
	public function result( string $wanted ): ?Result {
		$git     = $this->tool->core->git;
		$commit  = (string) $git->id( "$wanted^{commit}" );
		$parents = '' === $commit ? array() : $git->items( array( 'rev-parse', "$commit^@" ) );
		$part    = '' === $commit ? null : $this->part( $commit );
		if ( null === $part && ( 2 !== count( $parents ) || 'removals' !== ( $this->part( $parents[1] )[0] ?? '' ) ) ) {
			$this->stop_at_the_merge_of_the_pull_request( $commit, $parents );
			return null;
		}
		$workshop = new Workshop( $this->tool );

		[ $tree, $checked, $problems, $notes, $conflicts ] = null === $part ? $this->merge( $workshop, $parents ) : array(
			( new ImportPlanner( $this->tool, $this->tool->names() ) )->tree( ...$part ),
			"It is the part \"$part[0]\" of the import. Checked: all of its files, against the whole extension at $part[1]. Not checked: its message and its place in the history. The check of the merge of the import does that.",
			$this->is_practice( $commit ) ? array( self::FOR_PRACTICE ) : array(),
			array(),
			array(),
		);

		$text        = 'Core commit ' . substr( $commit, 0, 12 ) . ". $checked\n" . implode( '', array_map( static fn( string $problem ): string => "Problem: $problem\n", $problems ) );
		$differences = array_map( 'strval', array_keys( $workshop->git->changes( $tree, $commit ) ) );
		if ( $conflicts ) {
			$text .= 'These files had a conflict. Read them: ' . implode( ', ', $conflicts ) . "\n";
		} elseif ( $differences ) {
			$text .= count( $differences ) . " files differ from the tool's output (-), as a person changed them (+):\n\n" . $workshop->git->run( array( 'diff', '--no-renames', '--unified=0', $tree, $commit ) ) . "\n";
		} else {
			$text .= $problems ? "The files are the tool's output, but this commit is not in order: see the problem above.\n" : "Identical to the tool's output, file by file.\n";
		}
		$text .= implode( '', array_map( static fn( string $note ): string => "For a person: $note\n", $notes ) );
		$facts = array(
			'commit'       => $commit,
			'checked'      => $checked,
			'identical'    => ! $differences && ! $problems,
			'problems'     => $problems,
			'conflicts'    => $conflicts,
			'differences'  => $differences,
			'for_a_person' => $notes,
		);
		return new Result( $facts['identical'] ? ExitCode::OK : ExitCode::FINDINGS, $text, $facts );
	}

	/**
	 * The merge that GitHub makes for the import's pull request brings in the merge of the import, and only that one can be
	 * checked. It is on the main line of the branch, with core's own history beside it.
	 *
	 * @param string       $commit  Core commit.
	 * @param list<string> $parents Its parents.
	 */
	private function stop_at_the_merge_of_the_pull_request( string $commit, array $parents ): void {
		$merges = 2 !== count( $parents ) ? array() : $this->tool->core->git->items( array( 'log', '--first-parent', '--merges', '--no-show-signature', '--format=%H', "$parents[0]..$parents[1]" ) );
		foreach ( $merges as $merge ) {
			if ( 'removals' === ( $this->part( "$merge^2" )[0] ?? '' ) ) {
				throw new Stopped( substr( $commit, 0, 12 ) . ' merges a pull request, and the import came in with it. Check the merge of the import itself: tools/woopayments-port/bin/woopayments-port verify ' . substr( $merge, 0, 12 ) );
			}
		}
	}

	/**
	 * What the merge must be: core as it was, and the import that the tool makes, put together by git and by nobody else.
	 *
	 * @param Workshop     $workshop The workshop.
	 * @param list<string> $parents  Core before the merge, and the import.
	 * @return array{string, string, list<string>, list<string>, list<string>} The tree, what was checked, what is wrong, what a person must do, and the files with a conflict.
	 */
	private function merge( Workshop $workshop, array $parents ): array {
		fwrite( STDERR, self::BEFORE );
		$is_practice = $this->is_practice( $parents[1] );
		$names       = $this->tool->names_at( $parents[0] );
		$plan        = ( new ImportPlanner( $this->tool, $names, $is_practice ) )->plan();
		$problems    = array();

		[ , $output ] = $workshop->git->attempt( array( 'merge-tree', '--write-tree', '--name-only', '--no-messages', '-z', '--allow-unrelated-histories', $parents[0], $parents[1] ), array( 0, 1 ) );
		$conflicts    = explode( "\0", rtrim( $output, "\0" ) );
		$tree         = array_shift( $conflicts );
		if ( $conflicts ) {
			$problems[] = 'The merge of the import must have no conflict, and this one has. Core has something of its own at a path of the import. Move or remove it in core first, and merge again.';
		}
		if ( $plan->result !== $parents[1] ) {
			$problems[] = "The import that was merged ends with $parents[1]. The tool makes $plan->result.";
		}
		if ( $is_practice ) {
			$problems[] = self::FOR_PRACTICE;
		}
		$check   = new ImportCheck( $this->tool );
		$reasons = $check->problems( $names );
		$repairs = $check->known_to_be_wrong( $plan->tip );
		if ( '' !== $reasons ) {
			$problems[] = "The tool would not make this import for real, whatever its last commit says.\n\n$reasons\n";
		}
		$notes = array();
		if ( $repairs ) {
			$notes[] = ImportCheck::REPAIRS . "\n" . rtrim( ImportCheck::lines( $repairs ) );
		}
		if ( $plan->broken ) {
			$notes[] = ConvertResult::BROKEN . "\n" . rtrim( OtherFiles::text( $plan->broken ) );
		}
		return array( $tree, "It merges the import into core. Checked: every commit of the import up to $plan->result, and that the merge adds nothing to core commit $parents[0] and the import.", $problems, $notes, $conflicts );
	}

	/**
	 * Whether a commit is the last one of an import for practice.
	 *
	 * @param string $commit Core commit.
	 */
	private function is_practice( string $commit ): bool {
		return str_starts_with( $this->tool->core->git->run( array( 'log', '-1', '--no-show-signature', '--format=%s', $commit ) ), ImportPlanner::PRACTICE );
	}

	/**
	 * Which part of the import a commit says it is, and the extension commit it is made from.
	 *
	 * @param string $commit Core commit.
	 * @return array{string, string}|null
	 */
	private function part( string $commit ): ?array {
		$message = $this->tool->core->git->run( array( 'log', '-1', '--no-show-signature', '--format=%B', $commit ) );
		$part    = explode( ' ', Trailers::values( $message, Trailers::IMPORT )[0] ?? '', 2 );
		return '' === $part[0] ? null : array( $part[0], $part[1] ?? Trailers::values( $message, Trailers::COMMIT )[0] ?? '' );
	}
}
