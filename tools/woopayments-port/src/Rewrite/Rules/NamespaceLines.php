<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rules;

use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Context;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Edit;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\FileReferences;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\SourceFile;

/**
 * Gives every file its new namespace line.
 */
final class NamespaceLines implements Rule {

	/** {@inheritdoc} */
	public static function id(): string {
		return 'namespace-lines';
	}

	/** {@inheritdoc} */
	public static function purpose(): string {
		return 'Changes the namespace line to the new namespace, and adds one to a file whose classes had none. A file that only declares functions keeps its namespace, because PHP has no alias for a function.';
	}

	/** {@inheritdoc} */
	public function edits( SourceFile $file, FileReferences $names, Context $context ): array {
		$edits = array();
		foreach ( $names->scopes as $scope ) {
			$name = $scope->block->node?->name;
			if ( $name && $scope->space !== $scope->block->name ) {
				$edits[] = new Edit( $name->getStartFilePos(), $name->getEndFilePos() + 1, $scope->space, self::id() );
			} elseif ( '' === $scope->block->name && '' !== $scope->space ) {
				$edits[] = $names->header_edit( "namespace $scope->space;", self::id() );
			}
		}
		return $edits;
	}
}
