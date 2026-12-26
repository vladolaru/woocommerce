<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rules;

use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Context;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Edit;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\FileReferences;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\SourceFile;

/**
 * One kind of change the rewriter makes to PHP files. A rule only looks at the source and lists edits; it changes nothing.
 */
interface Rule {

	/**
	 * The rule's name in reports, in `explain` and in docs/RULES.md.
	 *
	 * @var string
	 */
	public const ID = '';

	/**
	 * What the rule does and why, in a sentence or two, for docs/RULES.md.
	 */
	public static function purpose(): string;

	/**
	 * The changes this rule makes to a file.
	 *
	 * @param SourceFile     $file  The file.
	 * @param FileReferences $names What the names in the file mean, and their new form.
	 * @param Context        $context The whole extension, its new names and paths, and the settings.
	 * @return list<Edit>
	 */
	public function edits( SourceFile $file, FileReferences $names, Context $context ): array;
}
