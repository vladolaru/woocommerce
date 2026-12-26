<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Stages\Verify;

use Automattic\WooCommerce\WooPaymentsPort\Stages\Change;
use Automattic\WooCommerce\WooPaymentsPort\Stages\StageResult;

/**
 * A core commit that says it is a port, and the extension's change that it names.
 */
final class ReadResult extends StageResult {

	/**
	 * Holds the result.
	 *
	 * @param string       $commit   The core commit.
	 * @param string       $base     Its parent.
	 * @param Change       $change   The extension's change.
	 * @param list<string> $previous Core commits below it that name the same change.
	 */
	public function __construct( public readonly string $commit, public readonly string $base, public readonly Change $change, public readonly array $previous ) {
		$facts = array(
			'core_commit'      => $commit,
			'extension_commit' => $change->commit,
			'is_merged'        => $change->is_merged,
			'pull_request'     => $change->number,
			'ported_before'    => $previous,
		);
		parent::__construct( self::OK, 'core ' . substr( $commit, 0, 12 ) . ' says it is the port of extension ' . substr( $change->commit, 0, 12 ), array(), $facts );
	}
}
