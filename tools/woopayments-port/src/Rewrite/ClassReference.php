<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

/**
 * A place in a file where a class is named, in code or in a doc comment.
 */
final class ClassReference {

	/**
	 * Holds the place.
	 *
	 * @param int       $start   First byte of the name.
	 * @param string    $text    The name as written.
	 * @param string    $old     The full old name it means.
	 * @param FileScope $scope   The namespace block it is in.
	 * @param bool      $in_doc  Whether it is in a doc comment.
	 * @param bool      $is_link Whether it is in a tag that only points somewhere, such as @see.
	 */
	public function __construct(
		public readonly int $start,
		public readonly string $text,
		public readonly string $old,
		public readonly FileScope $scope,
		public readonly bool $in_doc,
		public readonly bool $is_link,
	) {
	}
}
