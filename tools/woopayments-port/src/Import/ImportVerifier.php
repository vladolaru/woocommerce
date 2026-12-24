<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Import;

use Automattic\WooCommerce\WooPaymentsPort\Git\Trailers;
use Automattic\WooCommerce\WooPaymentsPort\Port\Expected;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * What a commit of the import must be: one of its own commits, or the merge that brings it into core.
 */
final class ImportVerifier {

	/**
	 * Takes the tool's parts.
	 *
	 * @param Toolkit $tool The tool's parts.
	 */
	public function __construct( private readonly Toolkit $tool ) {
	}

	/**
	 * What the tool makes for a commit, or null when the commit does not belong to the import.
	 *
	 * @param string       $commit  Core commit.
	 * @param list<string> $parents Its parents.
	 */
	public function expected( string $commit, array $parents ): ?Expected {
		$part = $this->part( $commit );
		if ( null === $part ) {
			return 2 === count( $parents ) && 'removals' === ( $this->part( $parents[1] )[0] ?? '' ) ? $this->merge( $parents ) : null;
		}
		return new Expected( ( new ImportPlanner( $this->tool, $this->tool->names() ) )->tree( ...$part ), $part[1], "It is the part \"$part[0]\" of the import. Checked: all of its files, against the whole extension at $part[1]." );
	}

	/**
	 * What the merge must be: core as it was, and the import that the tool makes, put together by git and by nobody else.
	 *
	 * @param list<string> $parents Core before the merge, and the import.
	 */
	private function merge( array $parents ): Expected {
		$git         = $this->tool->workshop->git;
		$is_practice = str_starts_with( $git->run( array( 'log', '-1', '--format=%s', $parents[1] ) ), ImportPlanner::PRACTICE );
		$plan        = ( new ImportPlanner( $this->tool, $this->tool->names(), $is_practice ) )->plan();
		$merged      = $git->attempt( array( 'merge-tree', '--write-tree', '--allow-unrelated-histories', ...$parents ) );
		$problems    = array();
		if ( $plan->result !== $parents[1] ) {
			$problems[] = "The import that was merged ends with $parents[1]. The tool makes $plan->result.";
		}
		if ( $is_practice ) {
			$problems[] = 'This import is for practice. It must not get into core.';
		}
		$reasons = ( new ImportCheck( $this->tool ) )->problems();
		if ( '' !== $reasons ) {
			$problems[] = "The tool would not make this import for real, whatever its last commit says.\n\n$reasons\n";
		}
		return new Expected( explode( "\n", $merged->output )[0], $plan->tip, "It merges the import into core. Checked: every commit of the import up to $plan->result, and that the merge adds nothing to core commit $parents[0] and the import.", $problems );
	}

	/**
	 * Which part of the import a commit says it is, and the extension commit it is made from.
	 *
	 * @param string $commit Core commit.
	 * @return array{string, string}|null
	 */
	private function part( string $commit ): ?array {
		$message = $this->tool->workshop->git->run( array( 'log', '-1', '--format=%B', $commit ) );
		$part    = explode( ' ', Trailers::values( $message, Trailers::IMPORT )[0] ?? '', 2 );
		return '' === $part[0] ? null : array( $part[0], $part[1] ?? Trailers::values( $message, Trailers::COMMIT )[0] ?? '' );
	}
}
