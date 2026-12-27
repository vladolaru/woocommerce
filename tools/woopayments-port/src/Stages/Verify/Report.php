<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Stages\Verify;

use Automattic\WooCommerce\WooPaymentsPort\Stages\Convert;
use Automattic\WooCommerce\WooPaymentsPort\Stages\ConvertResult;
use Automattic\WooCommerce\WooPaymentsPort\Stages\StageResult;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * Says what a reviewer must read, and what this check does not tell.
 */
final class Report {

	/** What no result of this check means. */
	private const NOT_CHECKED = 'Not checked: whether the change works in core, and anything about the tool in this checkout.';

	/**
	 * Takes the tool's parts.
	 *
	 * @param Toolkit $tool The tool's parts.
	 */
	public function __construct( private readonly Toolkit $tool ) {
	}

	/**
	 * Makes the report.
	 *
	 * @param ReadResult    $read      The commit.
	 * @param ConvertResult $converted The extension's change in core's shape.
	 * @param CompareResult $compared  Where each file comes from.
	 */
	public function run( ReadResult $read, ConvertResult $converted, CompareResult $compared ): StageResult {
		$details = array();
		if ( $compared->to_read ) {
			$details[] = StageResult::listed( 'Read', array_map( static fn( string $path, string $why ): string => "$path ($why)", array_keys( $compared->to_read ), $compared->to_read ) );
		}
		if ( $read->previous ) {
			$details[] = StageResult::listed( 'Read why this change is ported again; it was in core already, as', $read->previous );
		}
		$names = $compared->tables ? $this->changed_rows( $read ) : array();
		foreach ( $converted->names as $old => $row ) {
			$names[ $old ] ??= "$old -> {$row['name']}";
		}
		foreach ( $converted->unnamed as $old => $name ) {
			$names[ $old ] = ( isset( $names[ $old ] ) ? "$names[$old]; " : "$old -> " ) . "$name here, by the rules: the name table of this commit has no row for it";
		}
		if ( $compared->tables ) {
			$details[] = StageResult::listed( 'The commit also changes the tool\'s own tables or settings', $compared->tables );
		}
		if ( $names ) {
			$details[] = StageResult::listed( 'Names', $names );
		}
		array_push( $details, ...$converted->for_a_person() );
		if ( ! $read->change->is_merged ) {
			$details[] = 'The extension commit is not merged into ' . $this->tool->clone_of_the_extension()->name . '. Its pull request may still be open. If it was squashed, the change is there as another commit.';
		}
		$details[] = self::NOT_CHECKED;
		return new StageResult( '', '', $details, array( 'names' => array_values( $names ) ) );
	}

	/**
	 * The rows of the name table that the commit changes.
	 *
	 * @param ReadResult $read The commit.
	 * @return array<string, string> One line for each, keyed by old name.
	 */
	private function changed_rows( ReadResult $read ): array {
		$before = $this->tool->names_at( $read->base )->rows;
		$after  = $this->tool->names_at( $read->commit )->rows;
		$lines  = array();
		$full   = fn( string $name ): string => Convert::full_name( $this->tool->settings->text( 'namespace' ), $name );
		foreach ( array_keys( array_diff_assoc( $before, $after ) + array_diff_assoc( $after, $before ) ) as $old ) {
			$lines[ $old ] = "$old -> " . ( isset( $after[ $old ] ) ? $full( $after[ $old ] ) : '(no name any more)' ) . ( isset( $before[ $old ] ) ? " (was {$full( $before[ $old ] )})" : '' );
		}
		return $lines;
	}
}
