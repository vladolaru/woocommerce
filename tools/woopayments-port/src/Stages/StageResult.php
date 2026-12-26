<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Stages;

/**
 * What one stage did: everything that a command prints about it, and what `--json` gives.
 */
class StageResult {

	/** The stage did its work. */
	public const OK = 'ok';

	/** The stage stopped, and a person must do something. */
	public const STOP = 'stop';

	/** The stage did its work and found files that a person must read. */
	public const READ = 'read';

	/**
	 * Holds the result.
	 *
	 * @param string               $status   One of the constants above, or nothing for a stage that only reports.
	 * @param string               $headline One line that says what happened.
	 * @param list<string>         $details  What a person needs besides. One text for each thing, with a line for each part of it.
	 * @param array<string, mixed> $facts    The same as data, for `--json`.
	 */
	public function __construct( public readonly string $status, public readonly string $headline, public readonly array $details = array(), public readonly array $facts = array() ) {
	}

	/**
	 * A number of things, in words.
	 *
	 * @param int    $number How many.
	 * @param string $what   What one of them is called.
	 */
	public static function counted( int $number, string $what ): string {
		return "$number $what" . ( 1 === $number ? '' : 's' );
	}

	/**
	 * A detail that is a list: the first item stands behind the label, and the others below it.
	 *
	 * @param string        $label What the items are.
	 * @param array<string> $items The items.
	 */
	public static function listed( string $label, array $items ): string {
		return "$label: " . implode( "\n" . str_repeat( ' ', strlen( $label ) + 2 ), $items );
	}
}
