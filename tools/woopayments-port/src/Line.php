<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort;

/**
 * What a line of code is for this tool, in the extension and in the rows of config/exceptions.json: the whole line, without the
 * space around it.
 */
final class Line {

	/**
	 * A line of a file.
	 *
	 * @param string $code   The file.
	 * @param int    $number Number of the line.
	 */
	public static function at( string $code, int $number ): string {
		return trim( explode( "\n", $code, $number + 1 )[ $number - 1 ] ?? '' );
	}

	/**
	 * Whether a file has a line.
	 *
	 * @param string $code The file.
	 * @param string $line The line, as `at()` gives it.
	 */
	public static function is_in( string $code, string $line ): bool {
		return in_array( $line, array_map( 'trim', explode( "\n", $code ) ), true );
	}
}
