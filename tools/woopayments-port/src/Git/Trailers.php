<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Git;

use Automattic\WooCommerce\WooPaymentsPort\Stopped;

/**
 * The lines at the end of a commit message that say where the commit comes from.
 */
final class Trailers {

	/** The extension's pull request, as an address that leaves no mark on GitHub. */
	public const PULL_REQUEST = 'WooPayments-PR';

	/** The extension commit. */
	public const COMMIT = 'WooPayments-Commit';

	/** For a port of an unmerged branch as one commit: the commit the branch started from. */
	public const SINCE = 'WooPayments-Since';

	/** The tool that made the commit. */
	public const TOOL = 'WooPayments-Tool';

	/** For commits of the first import: which part of the import the commit is. */
	public const IMPORT = 'WooPayments-Import';

	/**
	 * Adds trailers to a message. They join a trailer block the message already ends in, so Co-authored-by keeps working. A
	 * message that has such a line already stops the run, because it would say something else about where the commit is from.
	 *
	 * @param string                     $message  The message.
	 * @param array<string, string|null> $trailers Values keyed by trailer name; null values are left out.
	 */
	public static function add( string $message, array $trailers ): string {
		$message = rtrim( $message );
		if ( 1 === preg_match( '/^WooPayments-(?:PR|Commit|Since|Tool|Import): .*$/m', $message, $found ) ) {
			throw new Stopped( "The extension's commit message has a line that only this tool may write: \"$found[0]\". Add a row for this commit to data/reference-exceptions.json that replaces it." );
		}
		$blocks = explode( "\n\n", $message );
		$last   = count( $blocks ) > 1 ? (string) end( $blocks ) : '';
		$joins  = '' !== $last && 1 === preg_match( '/\A(?:[A-Za-z][A-Za-z0-9-]*: .+(?:\n|\z))+\z/', $last );
		$lines  = array();
		foreach ( $trailers as $name => $value ) {
			if ( null !== $value ) {
				$lines[] = "$name: $value";
			}
		}
		return $message . ( $joins ? "\n" : "\n\n" ) . implode( "\n", $lines ) . "\n";
	}

	/**
	 * The values of a trailer. Whole lines are matched anywhere in the message, because a squash merge can add text below them.
	 *
	 * @param string $message Commit message.
	 * @param string $name    Trailer name.
	 * @return list<string>
	 */
	public static function values( string $message, string $name ): array {
		preg_match_all( '/^' . preg_quote( $name, '/' ) . ': (.+?)\s*$/m', $message, $found );
		return array_values( array_unique( $found[1] ) );
	}
}
