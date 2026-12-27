<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

use Automattic\WooCommerce\WooPaymentsPort\Line;

/**
 * The text of a script of the extension. `ScriptParser` reads it.
 */
final class ScriptFile {

	/** The scripts, as a pattern for their paths. */
	public const PATHS = '/\.[cm]?[jt]sx?$/D';

	/**
	 * Holds the file.
	 *
	 * @param string $path Extension path.
	 * @param string $code The text.
	 */
	public function __construct( public readonly string $path, public readonly string $code ) {
	}

	/**
	 * A line, without the space around it.
	 *
	 * @param int $number Its number.
	 */
	public function line( int $number ): string {
		return Line::at( $this->code, $number );
	}
}
