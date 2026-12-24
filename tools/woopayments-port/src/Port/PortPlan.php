<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Port;

/**
 * Everything a port will do, worked out before anything is written to the core checkout.
 */
final class PortPlan {

	/**
	 * Holds the plan.
	 *
	 * @param SourceCommit                                                                                $source    The extension commit.
	 * @param string                                                                                      $base      The core commit it is applied to.
	 * @param string                                                                                      $tree      The resulting tree. Files in conflict hold both sides, between conflict marks.
	 * @param string                                                                                      $message   Commit message with trailers.
	 * @param string                                                                                      $title     Its first line, without the pull request.
	 * @param bool                                                                                        $is_merged Whether the extension commit is on the extension's main branch.
	 * @param array<string, string>                                                                       $conflicts Kind of conflict, keyed by core path.
	 * @param array{string, string}                                                                       $rewritten The rewritten extension before and after the change, as trees without the removed files.
	 * @param array<string, string>                                                                       $added     Files the tool adds itself (changelog entry, name table rows), keyed by core path.
	 * @param list<array{change: string, core: string, core_before: string|null, extension: string|null}> $files     Changed files.
	 * @param array<string, list<string>>                                                                 $skipped   Extension paths that were not ported, keyed by the reason.
	 * @param array<string, array{name: string, file: string, how: string}>                               $names     New name table rows, for the classes this change adds.
	 * @param list<string>                                                                                $notes     What a person must look at.
	 * @param list<array{file: string, line: int, code: string, why: string}>                             $broken    Places in this change that a person must correct: paths in scripts and stylesheets, and class names in heredocs.
	 */
	public function __construct(
		public readonly SourceCommit $source,
		public readonly string $base,
		public readonly string $tree,
		public readonly string $message,
		public readonly string $title,
		public readonly bool $is_merged,
		public readonly array $conflicts,
		public readonly array $rewritten,
		public readonly array $added,
		public readonly array $files,
		public readonly array $skipped,
		public readonly array $names,
		public readonly array $notes,
		public readonly array $broken,
	) {
	}

	/**
	 * Whether there is nothing to commit.
	 */
	public function is_empty(): bool {
		return ! $this->files && ! $this->conflicts;
	}
}
