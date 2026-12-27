<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

use Automattic\WooCommerce\WooPaymentsPort\Stopped;

/**
 * One change to a file: the bytes from start up to end become the text. The rule that made it is on record.
 */
final class Edit {

	/**
	 * Holds the change.
	 *
	 * @param int    $start First byte that changes.
	 * @param int    $end   First byte after the change; the same as start for an insertion.
	 * @param string $text  The new text.
	 * @param string $rule  Id of the rule that made the change.
	 * @param bool   $is_final Whether the text is what core has there, whatever other rules make of the old text.
	 */
	public function __construct(
		public readonly int $start,
		public readonly int $end,
		public readonly string $text,
		public readonly string $rule,
		public readonly bool $is_final = false,
	) {
	}

	/**
	 * Leaves out each change that is strictly inside text that another change deletes or replaces for good. This is the only
	 * case where two rules may touch the same text: the path in an include is corrected, and the include is deleted. apply()
	 * stops at any other.
	 *
	 * @param list<Edit> $edits The changes.
	 * @return list<Edit>
	 */
	public static function without_covered( array $edits ): array {
		foreach ( array_filter( $edits, static fn( Edit $edit ): bool => '' === $edit->text || $edit->is_final ) as $cover ) {
			$edits = array_filter( $edits, static fn( Edit $edit ): bool => $edit === $cover || $edit->start <= $cover->start || $edit->end >= $cover->end );
		}
		return array_values( $edits );
	}

	/**
	 * Puts changes in source order; at the same place an insertion comes first, then the order the rules ran in.
	 *
	 * @param list<Edit> $edits The changes.
	 * @return list<Edit>
	 */
	public static function in_order( array $edits ): array {
		usort( $edits, static fn( Edit $a, Edit $b ): int => array( $a->start, $a->end > $a->start ) <=> array( $b->start, $b->end > $b->start ) );
		return $edits;
	}

	/**
	 * Applies changes to a text. Everything outside them stays byte for byte as it was.
	 *
	 * @param string     $code  The source text.
	 * @param list<Edit> $edits The changes, sorted.
	 * @param string     $path  The file, for the error message.
	 */
	public static function apply( string $code, array $edits, string $path ): string {
		$result   = '';
		$position = 0;
		foreach ( $edits as $edit ) {
			if ( $edit->start < $position ) {
				throw new Stopped( "$path: the rule $edit->rule changes text that another rule already changed, near \"" . substr( $code, $edit->start, 60 ) . '".' );
			}
			$result  .= substr( $code, $position, $edit->start - $position ) . $edit->text;
			$position = $edit->end;
		}
		return $result . substr( $code, $position );
	}
}
