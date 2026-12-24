<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Port;

/**
 * What the tool makes for a core commit that is being checked.
 */
final class Expected {

	/**
	 * Holds the facts.
	 *
	 * @param string                $tree      The tree the commit must have.
	 * @param string                $source    The extension commit it is made from.
	 * @param string                $checked   What was compared with what, as a sentence.
	 * @param list<string>          $problems  What is wrong with the commit besides its files.
	 * @param array<string, string> $conflicts Kind of each conflict that a person had to resolve, keyed by core path.
	 * @param array<string, string> $names     Names that the rules give to new classes, keyed by old name.
	 */
	public function __construct(
		public readonly string $tree,
		public readonly string $source,
		public readonly string $checked,
		public readonly array $problems = array(),
		public readonly array $conflicts = array(),
		public readonly array $names = array(),
	) {
	}
}
