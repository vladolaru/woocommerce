<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

use Automattic\WooCommerce\WooPaymentsPort\Stopped;

/**
 * The lines a rule deletes from a file, and the blank lines that must go with them so no gap is left behind.
 */
final class DeletedLines {

	/**
	 * The file's lines, each with its line break.
	 *
	 * @var list<string>
	 */
	private readonly array $lines;

	/**
	 * Line numbers, counted from 0, as keys.
	 *
	 * @var array<int, true>
	 */
	private array $deleted = array();

	/**
	 * Splits the file into lines.
	 *
	 * @param SourceFile $file The file.
	 */
	public function __construct( private readonly SourceFile $file ) {
		preg_match_all( '/[^\n]*\n|[^\n]+/', $file->code, $found );
		$this->lines = $found[0];
	}

	/**
	 * Deletes the lines from one byte position to another. Nothing else may be on them, except a comment at the end.
	 *
	 * @param int $start First byte.
	 * @param int $end   Last byte.
	 */
	public function delete( int $start, int $end ): void {
		$code   = $this->file->code;
		$first  = substr_count( $code, "\n", 0, $start );
		$last   = substr_count( $code, "\n", 0, $end );
		$before = substr( (string) strrchr( "\n" . substr( $code, 0, $start ), "\n" ), 1 );
		$after  = substr( $code, $end + 1, strcspn( $code, "\n", $end + 1 ) );
		if ( '' !== trim( $before ) || 1 !== preg_match( '~^\s*((//|#).*)?$~', $after ) ) {
			throw new Stopped( "{$this->file->path} line " . ( $first + 1 ) . ': this line cannot be deleted, because other code shares it.' );
		}
		foreach ( range( $first, $last ) as $number ) {
			$this->deleted[ $number ] = true;
		}
	}

	/**
	 * Deletes a comment line when everything it stood above is deleted.
	 *
	 * @param string $comment The comment, as written.
	 */
	public function delete_leftover_comment( string $comment ): void {
		foreach ( $this->lines as $number => $line ) {
			if ( trim( $line ) !== $comment || ! isset( $this->deleted[ $number + 1 ] ) ) {
				continue;
			}
			$below = $number + 1;
			while ( isset( $this->deleted[ $below ] ) ) {
				++$below;
			}
			$text = ltrim( $this->lines[ $below ] ?? '' );
			if ( '' === $text || '}' === $text[0] ) {
				$this->deleted[ $number ] = true;
			}
		}
	}

	/**
	 * The deletions as edits, one for each run of lines, blank lines included.
	 *
	 * @param string $rule Id of the rule that deletes.
	 * @return list<Edit>
	 */
	public function edits( string $rule ): array {
		$deleted  = $this->deleted + $this->blank_lines_left_double() + $this->blank_lines_left_at_braces();
		$edits    = array();
		$position = 0;
		$start    = null;
		// The empty text at the end closes a run that goes to the end of the file.
		foreach ( array( ...$this->lines, '' ) as $number => $line ) {
			if ( isset( $deleted[ $number ] ) ) {
				$start ??= $position;
			} elseif ( null !== $start ) {
				$edits[] = new Edit( $start, $position, '', $rule );
				$start   = null;
			}
			$position += strlen( $line );
		}
		return $edits;
	}

	/**
	 * Blank lines that would now follow another blank line.
	 *
	 * @return array<int, true>
	 */
	private function blank_lines_left_double(): array {
		$found = array();
		$above = null;
		foreach ( array_keys( array_diff_key( $this->lines, $this->deleted ) ) as $number ) {
			if ( null !== $above && $number > $above + 1 && $this->is_blank( $above ) && $this->is_blank( $number ) ) {
				$found[ $number ] = true;
			}
			$above = $number;
		}
		return $found;
	}

	/**
	 * Blank lines that would now follow an opening brace or stand before a closing one.
	 *
	 * @return array<int, true>
	 */
	private function blank_lines_left_at_braces(): array {
		$found = array();
		foreach ( array_diff_key( $this->lines, $this->deleted ) as $number => $line ) {
			foreach ( array(
				1  => str_ends_with( rtrim( $line ), '{' ),
				-1 => str_starts_with( ltrim( $line ), '}' ),
			) as $step => $has_brace ) {
				if ( ! $has_brace || ! isset( $this->deleted[ $number + $step ] ) ) {
					continue;
				}
				$next = $number + $step;
				while ( isset( $this->deleted[ $next ] ) || $this->is_blank( $next ) ) {
					$found[ $next ] = true;
					$next          += $step;
				}
			}
		}
		return $found;
	}

	/**
	 * Whether a line exists and holds only white space.
	 *
	 * @param int $number Line number, counted from 0.
	 */
	private function is_blank( int $number ): bool {
		return isset( $this->lines[ $number ] ) && '' === trim( $this->lines[ $number ] );
	}
}
