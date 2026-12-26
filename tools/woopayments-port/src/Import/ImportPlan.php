<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Import;

/**
 * The finished import in the workshop, before any of it is in the core checkout.
 */
final class ImportPlan {

	/**
	 * Holds the facts.
	 *
	 * @param string                                                          $base    The import base.
	 * @param string                                                          $tip     The last extension commit imported.
	 * @param string                                                          $history Last commit of the history.
	 * @param string                                                          $rules   The commit that applies the rules.
	 * @param string                                                          $line    Last commit made from the extension commits after the base.
	 * @param string                                                          $result  The last commit of all, which removes the files core does not carry, if any.
	 * @param int                                                             $commits Number of commits in the history.
	 * @param int                                                             $later   Number of commits after the base.
	 * @param list<string>                                                    $removed Core paths the last commit removes.
	 * @param list<array{file: string, line: int, code: string, why: string}> $broken Places that a person must correct: paths in scripts and stylesheets, class names in heredocs and unknown doc tags, and addresses in tests.
	 */
	public function __construct(
		public readonly string $base,
		public readonly string $tip,
		public readonly string $history,
		public readonly string $rules,
		public readonly string $line,
		public readonly string $result,
		public readonly int $commits,
		public readonly int $later,
		public readonly array $removed,
		public readonly array $broken,
	) {
	}
}
