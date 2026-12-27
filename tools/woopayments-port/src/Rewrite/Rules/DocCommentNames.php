<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rules;

use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Context;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Edit;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\FileReferences;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\SourceFile;

/**
 * Renames classes in doc comments.
 */
final class DocCommentNames implements Rule {

	public const ID = 'doc-comment-names';

	/** {@inheritdoc} */
	public static function purpose(): string {
		return 'Writes the new name in the types of tags such as `@param`, `@return` and `@template`, and in tags that point to a class, such as `@see`, so static analysis and editors keep working. Free text is left alone. A tag that the rule does not know, with an old class name behind it, is listed for a person.';
	}

	/** {@inheritdoc} */
	public function edits( SourceFile $file, FileReferences $names, Context $context ): array {
		$edits = array();
		foreach ( $names->references as $reference ) {
			$text = $names->written( $reference );
			if ( $reference->in_doc && $text !== $reference->text ) {
				$edits[] = new Edit( $reference->start, $reference->start + strlen( $reference->text ), $text, self::ID );
			}
		}
		return $edits;
	}
}
