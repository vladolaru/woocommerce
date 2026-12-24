<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

use Automattic\WooCommerce\WooPaymentsPort\Config;

/**
 * What the rules may look at besides the file itself: the whole extension, the new names, the new paths and the settings.
 */
final class Context {

	/**
	 * Holds the parts.
	 *
	 * @param ExtensionTree $tree      The extension at one commit.
	 * @param RenameMap     $names     Old name to new name.
	 * @param Placement     $placement Extension path to core path.
	 * @param Layout        $layout    The folders.
	 * @param Config        $config    The config/rewriter.json file.
	 */
	public function __construct(
		public readonly ExtensionTree $tree,
		public readonly RenameMap $names,
		public readonly Placement $placement,
		public readonly Layout $layout,
		public readonly Config $config,
	) {
	}
}
