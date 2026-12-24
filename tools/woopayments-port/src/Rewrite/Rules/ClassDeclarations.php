<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rules;

use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Context;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Edit;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\FileReferences;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\PhpName;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\SourceFile;

/**
 * Renames classes where they are declared.
 */
final class ClassDeclarations implements Rule {

	/** {@inheritdoc} */
	public static function id(): string {
		return 'class-declarations';
	}

	/** {@inheritdoc} */
	public static function purpose(): string {
		return 'Gives a class, interface or trait its new short name from the name table where it is declared.';
	}

	/** {@inheritdoc} */
	public function edits( SourceFile $file, FileReferences $names, Context $context ): array {
		$edits = array();
		foreach ( $names->scopes as $scope ) {
			foreach ( $file->classes( $scope->block ) as $class ) {
				$new = PhpName::short( $context->names->class_name( $class->name ) );
				if ( $new !== $class->identifier->toString() ) {
					$edits[] = new Edit( $class->identifier->getStartFilePos(), $class->identifier->getEndFilePos() + 1, $new, self::id() );
				}
			}
		}
		return $edits;
	}
}
