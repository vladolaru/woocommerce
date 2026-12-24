<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Git;

/**
 * What one git command returned.
 */
final class GitResult {

	/**
	 * Holds the result.
	 *
	 * @param int    $status   Exit code.
	 * @param string $output Standard output.
	 * @param string $error  Standard error.
	 */
	public function __construct(
		public readonly int $status,
		public readonly string $output,
		public readonly string $error,
	) {
	}
}
