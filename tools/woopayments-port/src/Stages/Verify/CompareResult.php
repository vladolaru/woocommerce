<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Stages\Verify;

use Automattic\WooCommerce\WooPaymentsPort\Stages\StageResult;

/**
 * Where each file of a port comes from.
 */
final class CompareResult extends StageResult {

	/**
	 * Holds the result.
	 *
	 * @param list<string>          $extensions Files that are exactly the converted ones.
	 * @param list<string>          $merged     Files that are exactly what git makes of core's file and the extension's change.
	 * @param array<string, string> $to_read    All other files, each with the reason.
	 * @param list<string>          $tables     Files of the tool's own tables and settings that the commit changes.
	 */
	public function __construct( array $extensions, array $merged, public readonly array $to_read, public readonly array $tables ) {
		$facts = array(
			'the_extensions' => $extensions,
			'merged'         => $merged,
			'to_read'        => $to_read,
			'tables'         => $tables,
		);
		parent::__construct( $to_read ? self::READ : self::OK, self::counted( count( $extensions ) + count( $merged ) + count( $to_read ), 'file' ) . ': ' . count( $extensions ) . ' the extension\'s, ' . count( $merged ) . ' merged, ' . count( $to_read ) . ' to read', array(), $facts );
	}
}
