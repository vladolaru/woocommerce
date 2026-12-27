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
	private const BEFORE = "This check makes the whole import again. The first one after an update of the tool, of PHP or of TypeScript converts everything again, which takes about 20 minutes. After that it takes seconds.\n";

	/** How many files the text names. */
	private const SHOWN = 20;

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
			$this->stop_at_a_merge_around_the_import( $commit, $parents );
			return null;
		}
		$workshop = new Workshop( $this->tool );

		[ $tree, $checked, $problems, $notes, $conflicts, $others ] = null === $part ? $this->merge( $workshop, $parents ) : array(
			( new ImportPlanner( $this->tool, $this->tool->names() ) )->tree( ...$part ),
			"It is the part \"$part[0]\" of the import. Checked: all of its files, against the whole extension at $part[1]. Not checked: its message and its place in the history. The check of the merge of the import does that.",
			$this->is_practice( $commit ) ? array( self::FOR_PRACTICE ) : array(),
			array(),
			array(),
			array(),
		);

		$text        = 'Core commit ' . substr( $commit, 0, 12 ) . ". $checked\n" . implode( '', array_map( static fn( string $problem ): string => "Problem: $problem\n", $problems ) );
		$differences = array_map( 'strval', array_keys( $workshop->git->changes( $tree, $commit ) ) );
		if ( $conflicts ) {
			$text .= 'These files had a conflict. Read them: ' . implode( ', ', $conflicts ) . "\n";
		} elseif ( $differences ) {
			$text .= count( $differences ) . " files differ from the tool's output (-), as a person changed them (+):\n\n" . $workshop->git->run( array( 'diff', '--no-renames', '--unified=0', $tree, $commit ) ) . "\n";
		} elseif ( $others ) {
			$text .= "The merge adds nothing of its own, but what it brings in is not what this tool makes: see the problem above.\n";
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
			'other_files'  => $others,
			'for_a_person' => $notes,
		);
		return new Result( $facts['identical'] ? ExitCode::OK : ExitCode::FINDINGS, $text, $facts );
	}

	/**
	 * The merge of a pull request, or of a long-lived branch into trunk, can bring in the merge of the import, however deep it lies.
	 * Only that one can be checked, so this names it.
	 *
	 * @param string       $commit  Core commit.
	 * @param list<string> $parents Its parents.
	 */
	private function stop_at_a_merge_around_the_import( string $commit, array $parents ): void {
		if ( 2 !== count( $parents ) ) {
			return;
		}
		$found = fn( string ...$options ): array => $this->tool->core->git->items( array( 'log', '--no-show-signature', ...array_values( $options ), "$parents[0]..$parents[1]" ) );
		$last  = $found( '--format=%H', '--grep=^' . Trailers::IMPORT . ': removals ' );
		foreach ( $found( '--merges', '--format=%H %P' ) as $merge ) {
			$ids = explode( ' ', $merge );
			if ( in_array( $ids[2], $last, true ) ) {
				throw new Stopped( substr( $commit, 0, 12 ) . ' merges a branch, and the import came in with it. Check the merge of the import itself: tools/woopayments-port/bin/woopayments-port verify ' . substr( $ids[0], 0, 12 ) );
			}
		}
	}

	/**
	 * What the merge must be: core as it was, and the import that the tool makes, put together by git and by nobody else.
	 *
	 * @param Workshop     $workshop The workshop.
	 * @param list<string> $parents  Core before the merge, and the import.
	 * @return array{string, string, list<string>, list<string>, list<string>, list<string>} The tree, what was checked, what is wrong, what a person must do, the files with a conflict, and the files of the import that the tool makes in another way.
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
		$others = array_map( 'strval', array_keys( $workshop->git->changes( $plan->result, $parents[1] ) ) );
		if ( $plan->result !== $parents[1] ) {
			$problems[] = $this->another_import( $workshop, $parents[1], $plan->result, $others );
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
		return array( $tree, "It merges the import into core. Checked: every commit of the import up to $plan->result, and that the merge adds nothing to core commit $parents[0] and the import.", $problems, $notes, $conflicts, $others );
	}

	/**
	 * What to say when the tool makes another import than the one that was merged. The tool cannot know why, so it says how to
	 * find out: the merge has the version of the tool that was there when it was made.
	 *
	 * @param Workshop     $workshop The workshop.
	 * @param string       $merged   Last commit of the import that was merged.
	 * @param string       $made     Last commit of the one that the tool makes.
	 * @param list<string> $files    The files that differ.
	 */
	private function another_import( Workshop $workshop, string $merged, string $made, array $files ): string {
		$by    = Trailers::values( $this->tool->core->git->run( array( 'log', '-1', '--no-show-signature', '--format=%B', $merged ) ), Trailers::TOOL )[0] ?? 'no tool that it names';
		$shown = count( $files ) > self::SHOWN ? array( ...array_slice( $files, 0, self::SHOWN ), 'and ' . ( count( $files ) - self::SHOWN ) . ' more; --json lists all' ) : $files;
		return "The import that was merged ends with $merged, made by $by. The tool in this checkout, " . Toolkit::VERSION . ", makes $made.\n"
			. ( $files ? 'Files that differ: ' . count( $files ) . "\n  " . implode( "\n  ", $shown ) . "\nWhat differs, from this tool (-) to the import (+): git -C " . escapeshellarg( $workshop->folder ) . ' diff ' . substr( $made, 0, 12 ) . ' ' . substr( $merged, 0, 12 ) . "\n" : "No file differs at the end of the two. A message, an author, a date or an earlier commit does.\n" )
			. 'Either the tool, its settings or its names changed after the import, also when the version is the same, or the import is not what the tool made. To find out, check out the merge, run `composer install --working-dir=tools/woopayments-port` and then `verify HEAD`: that uses the tool as it was then.';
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
