<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

/**
 * The extension at one commit, as it belongs in core.
 */
final class Rewritten {

	/**
	 * Holds the result.
	 *
	 * @param array<string, string>                                           $paths        Core path keyed by extension path.
	 * @param array<string, array{mode: string, id: string}>                  $kept         Files whose content did not change, keyed by core path.
	 * @param array<string, array{mode: string, text: string}>                $written      Files with new content, keyed by core path.
	 * @param array<string, list<Edit>>                                       $edits        The changes, keyed by extension path.
	 * @param list<string>                                                    $classes      The old names of its classes.
	 * @param array<string, array{name: string, file: string, how: string}>   $proposed     Name table rows for the classes that had none, keyed by old name.
	 * @param list<array{file: string, line: int, code: string, why: string}> $broken       Places that a person must correct: paths in scripts and stylesheets, class names in heredocs and unknown doc tags, and addresses in tests.
	 */
	public function __construct(
		public readonly array $paths,
		public readonly array $kept,
		public readonly array $written,
		public readonly array $edits,
		public readonly array $classes,
		public readonly array $proposed,
		public readonly array $broken,
	) {
	}
}
