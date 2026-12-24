<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rules;

use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Context;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Edit;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\FileReferences;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\PhpName;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\SourceFile;

/**
 * Keeps every old class name working.
 */
final class OldNameAliases implements Rule {

	/** {@inheritdoc} */
	public static function id(): string {
		return 'old-name-aliases';
	}

	/** {@inheritdoc} */
	public static function purpose(): string {
		return 'Adds a line below each class that makes its old name an alias, so plugins that use the old name keep working. The line does nothing unless the built-in\'s start-up code has turned old names on, or when the old name already exists.';
	}

	/** {@inheritdoc} */
	public function edits( SourceFile $file, FileReferences $names, Context $context ): array {
		if ( null === $context->layout->class_folder( $file->path ) ) {
			return array();
		}
		$edits   = array();
		$runtime = $context->config->text( 'old_names_runtime_constant' );
		foreach ( $names->scopes as $scope ) {
			foreach ( $file->classes( $scope->block ) as $class ) {
				$old      = "'" . str_replace( '\\', '\\\\', $class->name ) . "'";
				$new      = PhpName::short( $context->names->class_name( $class->name ) );
				$exists   = $class->exists_function();
				$declared = $class->statement === $class->node ? '' : " || ! \\$exists( $new::class, false )";
				$line     = "! \\defined( '$runtime' ) || \\$exists( $old, false )$declared || \\class_alias( $new::class, $old, false );";
				$rest     = substr( $file->code, $class->statement->getEndFilePos() + 1, strcspn( $file->code, "\n", $class->statement->getEndFilePos() + 1 ) );
				if ( 1 !== preg_match( '~^\s*((//|#).*)?$~D', $rest ) || str_contains( $rest, '?>' ) ) {
					$context->tree->unclear->add( $file, $class->statement, 'The line that ends this class has more code on it, so the alias line cannot go below it.', 'Put what follows the class on a line of its own in the extension.' );
					continue;
				}
				$break    = strpos( $file->code, "\n", $class->statement->getEndFilePos() );
				$position = false === $break ? strlen( $file->code ) : $break + 1;
				$edits[]  = new Edit( $position, $position, ( false === $break ? "\n" : '' ) . "\n$line\n", self::id() );
			}
		}
		return $edits;
	}
}
