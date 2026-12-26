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

	/** For a port of a branch: the commit where the branch left the extension's main line. */
	public const SINCE = 'WooPayments-Since';

	/** The tool that made the commit. */
	public const TOOL = 'WooPayments-Tool';

	/** For commits of the first import: which part of the import the commit is. */
	public const IMPORT = 'WooPayments-Import';

	/** All of them. */
	private const ALL = array( self::PULL_REQUEST, self::COMMIT, self::SINCE, self::TOOL, self::IMPORT );

	/**
	 * Adds trailers to a message. They join a trailer block the message already ends in, so Co-authored-by keeps working. A
	 * message that has such a line already stops the run, because it would say something else about where the commit is from.
	 *
	 * @param string                     $message  The message.
	 * @param array<string, string|null> $trailers Values keyed by trailer name; null values are left out.
	 */
	public static function add( string $message, array $trailers ): string {
		$message = rtrim( $message );
		foreach ( self::ALL as $name ) {
			foreach ( self::values( $message, $name ) as $value ) {
				throw new Stopped( "The extension's commit message has a line that only this tool may write: \"$name: $value\". Add a row for this commit to data/reference-exceptions.json that replaces it." );
			}
		}
		$blocks = explode( "\n\n", $message );
		$last   = count( $blocks ) > 1 ? (string) end( $blocks ) : '';
		$joins  = '' !== $last && 1 === preg_match( '/\A(?:[A-Za-z][A-Za-z0-9-]*: .+(?:\n|\z))+\z/', $last );
		return $message . ( $joins ? "\n" : "\n\n" ) . self::lines( $trailers );
	}

	/**
	 * Trailers as they stand in a message, each on a line.
	 *
	 * @param array<string, string|null> $trailers Values keyed by trailer name; null values are left out.
	 */
	public static function lines( array $trailers ): string {
		$given = array_filter( $trailers, 'is_string' );
		return implode( '', array_map( static fn( string $name, string $value ): string => "$name: $value\n", array_keys( $given ), $given ) );
	}

	/**
	 * The values of a trailer. Whole lines are matched anywhere in the message, because a squash merge can add text below them.
	 * The name counts in any letters and with any space around the colon, as for git, so that no second line is hidden.
	 *
	 * @param string $message Commit message.
	 * @param string $name    Trailer name.
	 * @return list<string>
	 */
	public static function values( string $message, string $name ): array {
		preg_match_all( '/^' . preg_quote( $name, '/' ) . '[ \t]*:[ \t]*(\S.*?)\s*$/mi', $message, $found );
		return array_values( array_unique( $found[1] ) );
	}
}
