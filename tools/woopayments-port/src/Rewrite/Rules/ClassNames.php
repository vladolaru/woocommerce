<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rules;

use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Context;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Edit;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\FileReferences;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\PhpName;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\SourceFile;
use PhpParser\Node\Expr;
use PhpParser\Node\Name;

/**
 * Renames classes where code uses them.
 */
final class ClassNames implements Rule {

	/** {@inheritdoc} */
	public static function id(): string {
		return 'class-names';
	}

	/** {@inheritdoc} */
	public static function purpose(): string {
		return 'Writes the new name wherever code uses a class, as short as the file\'s imports allow. A name that still means the same class is left alone. A class without a namespace, such as WC_Order, is imported or gets a leading backslash once the file has a namespace.';
	}

	/** {@inheritdoc} */
	public function edits( SourceFile $file, FileReferences $names, Context $context ): array {
		$this->require_known_functions( $file, $context );
		$edits = array();
		foreach ( $names->references as $reference ) {
			$text = $names->written( $reference );
			if ( ! $reference->in_doc && $text !== $reference->text ) {
				$edits[] = new Edit( $reference->start, $reference->start + strlen( $reference->text ), $text, self::id() );
			}
		}
		return $edits;
	}

	/**
	 * Notes each function of the extension that would not be found from the file's new namespace, and each use by a qualified
	 * name. There is no rule for either. An import with `use function` works.
	 *
	 * @param SourceFile $file The file.
	 * @param Context    $context The extension, its new names and paths, and the settings.
	 */
	private function require_known_functions( SourceFile $file, Context $context ): void {
		foreach ( array_merge( $file->nodes( Expr\FuncCall::class ), $file->nodes( Expr\ConstFetch::class ) ) as $node ) {
			if ( ! $node->name instanceof Name ) {
				continue;
			}
			$block    = $file->block_at( $node->getStartFilePos() );
			$text     = $file->text( $node->name );
			$is_short = $node->name->isUnqualified();
			$old      = $block->function_or_constant( $text, $node instanceof Expr\FuncCall )[0];
			$new      = $context->names->function_name( $old );
			if ( $is_short ) {
				// A short name that is imported with `use function` is right, because the rule Imports changes the import.
				$is_unclear = $context->names->has_function( $old ) && PhpName::join( $block->name, $text ) === $old && PhpName::join( $context->names->block_space( $file->path, $block->name ), $text ) !== $new;
			} else {
				$is_unclear = $new !== $old || ( $context->names->has_function( $old ) && ! $node->name->isFullyQualified() );
			}
			if ( $is_unclear ) {
				$context->tree->unclear->add( $file, $node, "This uses $old. The namespace of this file changes, and there is no rule for a function or constant that is not imported.", 'Import it with `use function` or `use const` in the extension.' );
			}
		}
	}
}
