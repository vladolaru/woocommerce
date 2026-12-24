<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rules;

use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Context;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Edit;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\FileReferences;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\FileScope;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\PhpName;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\SourceFile;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Use_;

/**
 * Updates the `use` statements and adds the missing ones.
 */
final class Imports implements Rule {

	/** {@inheritdoc} */
	public static function id(): string {
		return 'imports';
	}

	/** {@inheritdoc} */
	public static function purpose(): string {
		return 'Changes `use` statements to the new names, and adds one for each class that is now in another namespace than the file. When two classes would get the same short name in a file, the import keeps the old short name with `as`.';
	}

	/** {@inheritdoc} */
	public function edits( SourceFile $file, FileReferences $names, Context $context ): array {
		$edits = array();
		foreach ( $names->scopes as $scope ) {
			foreach ( $scope->block->uses as $statement ) {
				array_push( $edits, ...$this->changed( $file, $scope, $statement, $context ) );
			}
			$added = $scope->added;
			uasort( $added, 'strcasecmp' );
			if ( ! $added ) {
				continue;
			}
			$lines    = 'use ' . implode( ";\nuse ", $added ) . ';';
			$last_use = $scope->block->uses ? $scope->block->uses[ count( $scope->block->uses ) - 1 ] : null;
			if ( $last_use ) {
				$position = $last_use->getEndFilePos() + 1;
				$edits[]  = new Edit( $position, $position, "\n$lines", self::id() );
			} elseif ( $scope->block->node?->name ) {
				$position = $scope->block->node->name->getEndFilePos() + 2;
				$edits[]  = new Edit( $position, $position, "\n\n$lines", self::id() );
			} else {
				$edits[] = $names->header_edit( $lines, self::id() );
			}
		}
		return $edits;
	}

	/**
	 * The changes to one `use` statement that is already there.
	 *
	 * @param SourceFile              $file      The file.
	 * @param FileScope               $scope     The block it is in.
	 * @param Stmt\Use_|Stmt\GroupUse $statement The statement.
	 * @param Context                 $context The extension, its new names and paths, and the settings.
	 * @return list<Edit>
	 */
	private function changed( SourceFile $file, FileScope $scope, Stmt\Use_|Stmt\GroupUse $statement, Context $context ): array {
		$edits      = array();
		$old_prefix = '';
		$new_prefix = '';
		if ( $statement instanceof Stmt\GroupUse ) {
			$old_prefix = $statement->prefix->toString();
			$new_prefix = $context->names->space( $old_prefix );
			if ( $new_prefix !== $old_prefix ) {
				$edits[] = new Edit( $statement->prefix->getStartFilePos(), $statement->prefix->getEndFilePos() + 1, $new_prefix, self::id() );
			}
		}
		foreach ( $statement->uses as $item ) {
			$old = PhpName::join( $old_prefix, $item->name->toString() );
			$new = match ( Use_::TYPE_UNKNOWN === $statement->type ? $item->type : $statement->type ) {
				Use_::TYPE_NORMAL   => $context->names->class_name( $old ),
				Use_::TYPE_FUNCTION => $context->names->function_name( $old ),
				default             => $old, // A constant. One in a namespace of the extension stops the run where it is declared.
			};
			if ( '' !== $new_prefix ) {
				if ( 0 !== strncasecmp( $new, "$new_prefix\\", strlen( $new_prefix ) + 1 ) ) {
					throw new Stopped( "$file->path line {$item->getStartLine()}: $old moves away from the rest of its `use` group. Import it on its own line in the extension." );
				}
				$new = substr( $new, strlen( $new_prefix ) + 1 );
			}
			$alias = isset( $scope->aliases[ $old ] ) ? " as {$scope->aliases[ $old ]}" : '';
			if ( $new . $alias !== $item->name->toString() ) {
				$edits[] = new Edit( $item->name->getStartFilePos(), $item->name->getEndFilePos() + 1, $new . $alias, self::id() );
			}
		}
		return $edits;
	}
}
