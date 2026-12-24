<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rules;

use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Context;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\DeletedLines;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\FilePaths;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\FileReferences;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\SourceFile;
use PhpParser\Node\Expr;
use PhpParser\Node\Stmt;

/**
 * Deletes the includes of class files.
 */
final class ClassFileIncludes implements Rule {

	/** {@inheritdoc} */
	public static function id(): string {
		return 'class-file-includes';
	}

	/** {@inheritdoc} */
	public static function purpose(): string {
		return 'Deletes `include` and `require` statements of files that only declare one class, because core\'s autoloader now loads them. An `if` that held nothing else goes too when its condition is on the reviewed list in config/exceptions.json. An include the tool cannot work out stops the run, and so does a class file that includes something else when it loads.';
	}

	/** {@inheritdoc} */
	public function edits( SourceFile $file, FileReferences $names, Context $context ): array {
		if ( null === $context->layout->class_folder( $file->path ) && $file->path !== $context->config->text( 'main_file' ) ) {
			return array();
		}
		$paths   = new FilePaths( $file, $context );
		$removed = array();
		foreach ( $file->nodes( Expr\Include_::class ) as $include ) {
			$statement = SourceFile::parent( $include );
			if ( $this->is_class_file( $file, $include, $paths, $context ) && $statement instanceof Stmt\Expression ) {
				$removed[] = $statement;
			}
		}
		$lines = new DeletedLines( $file );
		foreach ( $this->with_emptied_conditions( $file, $removed, $context ) as $statement ) {
			$start = $statement->getStartFilePos();
			if ( $statement instanceof Stmt\If_ && $statement->getComments() ) {
				$start = $statement->getComments()[0]->getStartFilePos();
			}
			$lines->delete( $start, $statement->getEndFilePos() );
		}
		foreach ( $context->tree->unclear->exceptions->rows( 'leftover_comments' ) as $row ) {
			if ( $row->text( 'file' ) === $file->path ) {
				$lines->delete_leftover_comment( $row->text( 'line' ) );
			}
		}
		return $lines->edits( self::id() );
	}

	/**
	 * Whether an include loads a file that only declares a class.
	 *
	 * @param SourceFile    $file    The file.
	 * @param Expr\Include_ $loader  The include.
	 * @param FilePaths     $paths   What path expressions in the file mean.
	 * @param Context       $context The extension, its new names and paths, and the settings.
	 */
	private function is_class_file( SourceFile $file, Expr\Include_ $loader, FilePaths $paths, Context $context ): bool {
		$target = $paths->target( $loader->expr );
		if ( null !== $target && isset( $context->tree->class_files[ $target ] ) ) {
			return true;
		}
		$is_from_wordpress = $loader->expr instanceof Expr\BinaryOp\Concat && 'ABSPATH' === $file->text( $loader->expr->left );
		$runs_on_load      = isset( $context->tree->class_files[ $file->path ] ) && in_array( SourceFile::parent( $loader ), $file->top_level(), true );
		if ( $runs_on_load ) {
			$context->tree->unclear->is_judged( 'includes', $file, $loader, 'This class file includes a file that is not a class file. The class will load only when something uses it, so the included file would load later than now.' );
		} elseif ( null === $target && ! $is_from_wordpress ) {
			$context->tree->unclear->is_judged( 'includes', $file, $loader, 'The tool cannot work out which file this includes.' );
		}
		return false;
	}

	/**
	 * Adds each `if` that holds nothing but removed statements. Any other block that would be left empty is unclear.
	 *
	 * @param SourceFile $file    The file.
	 * @param list<Stmt> $removed The removed statements.
	 * @param Context    $context The extension, its new names and paths, and the settings.
	 * @return list<Stmt>
	 */
	private function with_emptied_conditions( SourceFile $file, array $removed, Context $context ): array {
		$conditions = array_map( static fn( $row ): string => $row->text( 'condition' ), $context->tree->unclear->exceptions->rows( 'removable_conditions' ) );
		$to_check   = $removed;
		while ( $to_check ) {
			$statement = array_shift( $to_check );
			$around    = SourceFile::parent( $statement );
			$block     = null === $around ? $file->statements : ( $around->stmts ?? array() );
			$left      = array_filter( (array) $block, static fn( $inner ): bool => ! $inner instanceof Stmt\Nop && ! in_array( $inner, $removed, true ) );
			if ( $left || in_array( $around, $removed, true ) ) {
				continue;
			}
			if ( ! $around instanceof Stmt\If_ || $around->elseifs || $around->else || ! in_array( $file->text( $around->cond ), $conditions, true ) ) {
				$context->tree->unclear->add( $file, $statement, 'Without its includes, the code around this line would be empty.', 'If it is an `if` whose condition has no side effects, add the condition to "removable_conditions" in config/exceptions.json.' );
				continue;
			}
			$removed[]  = $around;
			$to_check[] = $around;
		}
		return $removed;
	}
}
