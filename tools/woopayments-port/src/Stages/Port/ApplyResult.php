<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Stages\Port;

use Automattic\WooCommerce\WooPaymentsPort\Stages\StageResult;

/**
 * What git made of the converted change on core.
 */
final class ApplyResult extends StageResult {

	/**
	 * Holds the result.
	 *
	 * @param string       $status     Whether git could do it alone.
	 * @param string       $headline   What happened.
	 * @param string       $converted  The commit that holds the converted change, for `git show`.
	 * @param string|null  $commit     The core commit, once there is one.
	 * @param list<string> $collided   Files that git left to a person.
	 * @param bool         $is_dry_run Whether git was only asked.
	 * @param list<string> $details    What git says, when it could not make the commit.
	 */
	public function __construct( string $status, string $headline, public readonly string $converted, public readonly ?string $commit = null, public readonly array $collided = array(), public readonly bool $is_dry_run = false, array $details = array() ) {
		$facts = array(
			'dry_run'          => $is_dry_run,
			'commit'           => $commit,
			'collided'         => $collided,
			'converted_change' => $converted,
		);
		parent::__construct( $status, $headline, $details, $facts );
	}
}
