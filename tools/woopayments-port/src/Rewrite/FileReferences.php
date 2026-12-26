<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Use_;
use PhpParser\Node\UseItem;

/**
 * Decides, for one file, what every class name in it means and how it is written afterwards.
 *
 * The namespace line, the imports and the references depend on each other, so they are decided here together. The rules
 * NamespaceLines, Imports and ClassNames then only write the decision down.
 */
final class FileReferences {

	/**
	 * One scope for each namespace block, in order.
	 *
	 * @var non-empty-list<FileScope>
	 */
	public readonly array $scopes;

	/**
	 * Every class name in code and doc comments, in source order.
	 *
	 * @var list<ClassReference>
	 */
	public readonly array $references;

	/**
	 * Tells what the file's `[ class, 'method' ]` pairs are for.
	 *
	 * @var StaticCallbacks
	 */
	public readonly StaticCallbacks $callback_reader;

	/**
	 * Expressions that name a class in a hook callback, each with the old class name. They become texts, so they need no import.
	 *
	 * @var list<array{Expr, string}>
	 */
	public readonly array $callbacks;

	/**
	 * Reads the file and decides.
	 *
	 * @param SourceFile  $file       The file.
	 * @param RenameMap   $names      Old name to new name.
	 * @param bool        $is_product Whether the file is product code, whose classes all get a namespace.
	 * @param UnclearCode $unclear    Where unclear places go.
	 */
	public function __construct( private readonly SourceFile $file, private readonly RenameMap $names, bool $is_product, UnclearCode $unclear ) {
		$this->callback_reader = new StaticCallbacks( $file, $names, $is_product, $unclear );
		$this->callbacks       = $this->callback_reader->in_code();
		$scopes                = array();
		foreach ( $file->blocks as $block ) {
			$classes = $file->classes( $block );
			$space   = $names->block_space( $file->path, $block->name );
			if ( '' === $block->name && $is_product && $classes ) {
				$space = PhpName::space( $names->class_name( $classes[0]->name ) );
			}
			$scope = new FileScope( $block, $space );
			foreach ( $classes as $class ) {
				$new = $names->class_name( $class->name );

				$scope->declared[ strtolower( PhpName::short( $new ) ) ] = $new;
			}
			$this->read_imports( $scope );
			$scopes[] = $scope;
		}
		$this->scopes = $scopes;

		$references = array_merge( $this->in_code( array_column( $this->callbacks, 0 ) ), $this->in_docs() );
		usort( $references, static fn( ClassReference $a, ClassReference $b ): int => $a->start <=> $b->start );
		$this->references = $references;
		foreach ( $references as $reference ) {
			$new = $names->class_name( $reference->old );
			if ( ! str_contains( $reference->text, '\\' ) && ! $reference->scope->means( $reference->text, $new ) && ! $this->is_left_alone( $reference ) ) {
				$reference->scope->import( $new );
			}
		}
	}

	/**
	 * How a reference is written afterwards: unchanged if it still means the same class, else as short as the imports allow.
	 *
	 * @param ClassReference $reference The reference.
	 */
	public function written( ClassReference $reference ): string {
		$new = $this->names->class_name( $reference->old );
		if ( $reference->scope->means( $reference->text, $new ) || $this->is_left_alone( $reference ) ) {
			return $reference->text;
		}
		if ( '\\' !== $reference->text[0] ) {
			$text = PhpName::join( PhpName::space( $reference->text ), PhpName::short( $new ) );
			if ( $reference->scope->means( $text, $new ) ) {
				return $text;
			}
		}
		return "\\$new";
	}

	/**
	 * How to write a class at a place where the file does not use it yet: short, with an import, when the short name is free.
	 *
	 * @param Node   $place Where it is used.
	 * @param string $old   Its full old name.
	 */
	public function imported( Node $place, string $old ): string {
		$new   = $this->names->class_name( $old );
		$short = PhpName::short( $new );
		$scope = $this->scopes[ (int) array_search( $this->file->block_at( $place->getStartFilePos() ), $this->file->blocks, true ) ];
		$scope->import( $new );
		return $scope->means( $short, $new ) ? $short : "\\$new";
	}

	/**
	 * Puts a namespace line or the first imports at the top of a file that has neither: below the file comment or the
	 * declare line if there is one, else right after the opening tag.
	 *
	 * @param string $lines The lines to add.
	 * @param string $rule  Id of the rule that adds them.
	 */
	public function header_edit( string $lines, string $rule ): Edit {
		[ $position, $is_below_comment ] = $this->header();
		return new Edit( $position, $position, $is_below_comment ? "\n$lines\n" : "$lines\n\n", $rule );
	}

	/**
	 * A tag such as @see that names a class outside the extension stays as written: it is only text.
	 *
	 * @param ClassReference $reference The reference.
	 */
	private function is_left_alone( ClassReference $reference ): bool {
		return $reference->is_link && ! $this->names->has_class( $reference->old );
	}

	/**
	 * Works out the block's imports after the rewrite.
	 *
	 * Two classes can end up with the same new short name in one file. The import then keeps its old short name as an alias.
	 *
	 * @param FileScope $scope The block; its imports and aliases are filled in.
	 */
	private function read_imports( FileScope $scope ): void {
		$items = array();
		$count = array_count_values( array_keys( $scope->declared ) );
		foreach ( $scope->block->uses as $statement ) {
			$prefix = $statement instanceof Stmt\GroupUse ? $statement->prefix->toString() : '';
			foreach ( $statement->uses as $item ) {
				if ( Use_::TYPE_NORMAL === ( Use_::TYPE_UNKNOWN === $statement->type ? $item->type : $statement->type ) ) {
					$old             = PhpName::join( $prefix, $item->name->toString() );
					$alias           = strtolower( $this->alias( $item, $old ) );
					$items[]         = array( $item, $old );
					$count[ $alias ] = ( $count[ $alias ] ?? 0 ) + 1;
				}
			}
		}
		foreach ( $items as [ $item, $old ] ) {
			$alias = $this->alias( $item, $old );
			$new   = $this->names->class_name( $old );
			if ( null === $item->alias && $count[ strtolower( $alias ) ] > 1 && ! PhpName::same( $alias, PhpName::short( $old ) ) ) {
				$alias                  = PhpName::short( $old );
				$scope->aliases[ $old ] = $alias;
			}
			$key = strtolower( $alias );
			if ( isset( $scope->imports[ $key ] ) || isset( $scope->declared[ $key ] ) ) {
				throw new Stopped( "{$this->file->path}: the short name $alias would mean two classes. Give one import an alias in the extension." );
			}
			$scope->imports[ $key ] = $new;
		}
	}

	/**
	 * The short name an import gives its class after the rewrite.
	 *
	 * @param UseItem $item The import.
	 * @param string  $old  Full old name.
	 */
	private function alias( UseItem $item, string $old ): string {
		return $item->alias?->toString() ?? PhpName::short( $this->names->class_name( $old ) );
	}

	/**
	 * Class names in code. Names of functions, constants, namespaces and imports are not classes.
	 *
	 * @param list<Node> $callbacks Expressions to leave out.
	 * @return list<ClassReference>
	 */
	private function in_code( array $callbacks ): array {
		$references = array();
		foreach ( array( Name::class, Name\FullyQualified::class, Name\Relative::class ) as $type ) {
			foreach ( $this->file->nodes( $type ) as $name ) {
				$around   = SourceFile::parent( $name );
				$no_class = $around instanceof Expr\FuncCall || $around instanceof Expr\ConstFetch || $around instanceof Stmt\Namespace_
					|| $around instanceof UseItem || $around instanceof Stmt\GroupUse;
				if ( ! $no_class && ! in_array( $around, $callbacks, true ) ) {
					$references[] = $this->reference( $name->getStartFilePos(), $this->file->text( $name ), false, false );
				}
			}
		}
		return array_values( array_filter( $references ) );
	}

	/**
	 * Class names in doc comments.
	 *
	 * @return list<ClassReference>
	 */
	private function in_docs(): array {
		$references = array();
		foreach ( DocCommentReader::read( $this->file->tokens ) as [ $start, $text, $is_link ] ) {
			$references[] = $this->reference( $start, $text, true, $is_link );
		}
		return array_values( array_filter( $references ) );
	}

	/**
	 * Builds a reference, or null for self, static and parent.
	 *
	 * @param int    $start   First byte of the name.
	 * @param string $text    The name as written.
	 * @param bool   $in_doc  Whether it is in a doc comment.
	 * @param bool   $is_link Whether it is in a tag that only points somewhere.
	 */
	private function reference( int $start, string $text, bool $in_doc, bool $is_link ): ?ClassReference {
		$block = $this->file->block_at( $start );
		$old   = $block->class_name( $text );
		$scope = $this->scopes[ (int) array_search( $block, $this->file->blocks, true ) ];
		return null === $old ? null : new ClassReference( $start, $text, $old, $scope, $in_doc, $is_link );
	}

	/**
	 * The place described at header_edit().
	 *
	 * @return array{int, bool} Byte position, and whether the text above it is a comment or declare line.
	 */
	private function header(): array {
		$code  = $this->file->code;
		$open  = $this->file->tokens[0];
		$first = $this->file->statements[0] ?? null;
		if ( T_OPEN_TAG !== $open->id || null === $first ) {
			throw new Stopped( "{$this->file->path}: there is no place for a namespace or import, because the file does not start with PHP code." );
		}
		if ( $first instanceof Stmt\Declare_ ) {
			return array( (int) strpos( $code, "\n", $first->getEndFilePos() ) + 1, true );
		}
		$comments = $first->getComments();
		if ( $comments ) {
			$end   = $comments[0]->getEndFilePos();
			$below = substr( $code, $end + 1, $first->getStartFilePos() - $end - 1 );
			// A comment that touches the first statement belongs to that statement, not to the file.
			if ( substr_count( $below, "\n" ) > 1 ) {
				return array( (int) strpos( $code, "\n", $end ) + 1, true );
			}
		}
		return array( strlen( $open->text ), false );
	}
}
