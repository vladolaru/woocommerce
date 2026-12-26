<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Import;

/**
 * One converted extension commit in the workshop: its git tree, and how it came about.
 */
final class StoredTree {

	/**
	 * Holds the facts.
	 *
	 * @param string                                                          $tree     Git tree id.
	 * @param array<string, string>                                           $paths    Core path keyed by extension path.
	 * @param array<string, array{name: string, file: string, how: string}>   $proposed Name table rows for the classes that had none.
	 * @param list<array{file: string, line: int, code: string, why: string}> $broken   Places that a person must correct: paths in scripts and stylesheets, class names in heredocs and unknown doc tags, and addresses in tests.
	 */
	public function __construct(
		public readonly string $tree,
		public readonly array $paths,
		public readonly array $proposed,
		public readonly array $broken,
	) {
	}
}
