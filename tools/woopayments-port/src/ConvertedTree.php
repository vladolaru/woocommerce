<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort;

/**
 * One extension commit in core's shape, with every file in it written as a git object.
 */
final class ConvertedTree {

	/**
	 * Holds the facts.
	 *
	 * @param array<string, array{mode: string, id: string}>                  $files    Its files, keyed by core path.
	 * @param array<string, string>                                           $paths    Core path keyed by extension path.
	 * @param list<string>                                                    $classes  The old names of its classes.
	 * @param array<string, array{name: string, file: string, how: string}>   $proposed Name table rows for the classes that had none.
	 * @param list<array{file: string, line: int, code: string, why: string}> $broken   Places that a person must correct: paths in scripts and stylesheets, class names in heredocs and unknown doc tags, and addresses in tests.
	 */
	public function __construct(
		public readonly array $files,
		public readonly array $paths,
		public readonly array $classes,
		public readonly array $proposed,
		public readonly array $broken,
	) {
	}
}
