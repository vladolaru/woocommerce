<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Cli;

/**
 * What a command found or did: one set of facts, and the same facts as text.
 */
final class Result {

	/**
	 * Holds the result.
	 *
	 * @param int                  $status   One of the ExitCode constants.
	 * @param string               $text     For the terminal.
	 * @param array<string, mixed> $facts    For --json.
	 * @param string|null          $markdown For --markdown, on commands that have it.
	 */
	public function __construct(
		public readonly int $status,
		public readonly string $text,
		public readonly array $facts,
		public readonly ?string $markdown = null,
	) {
	}
}
