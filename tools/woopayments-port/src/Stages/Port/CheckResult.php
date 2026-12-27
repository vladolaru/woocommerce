<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Stages\Port;

use Automattic\WooCommerce\WooPaymentsPort\Stages\Change;
use Automattic\WooCommerce\WooPaymentsPort\Stages\StageResult;

/**
 * A port that can start: which change goes where.
 */
final class CheckResult extends StageResult {

	/**
	 * Holds the result.
	 *
	 * @param Change $change    The extension's change.
	 * @param string $extension Where in the extension it is, for people.
	 * @param string $base      The core commit that is checked out.
	 * @param string $branch    The branch it is on.
	 */
	public function __construct( public readonly Change $change, string $extension, public readonly string $base, public readonly string $branch ) {
		$facts = array(
			'extension_commit' => $change->commit,
			'extension_before' => $change->before,
			'is_merged'        => $change->is_merged,
			'pull_request'     => $change->number,
			'core_commit'      => $base,
			'branch'           => $branch,
			'commit_message'   => $change->message,
		);
		parent::__construct( self::OK, 'extension ' . substr( $change->commit, 0, 12 ) . " ($extension), onto core " . substr( $base, 0, 12 ) . " on branch $branch", array(), $facts );
	}
}
