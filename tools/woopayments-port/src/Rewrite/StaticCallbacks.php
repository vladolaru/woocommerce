<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar;
use PhpParser\Node\Stmt;

/**
 * Tells what a `[ class, 'method' ]` pair in a file is for. WordPress identifies a static hook callback by its class name,
 * so the pairs that reach a hook function must keep the old name.
 *
 * A pair is a hook callback when it is given to a hook function, or kept in a class constant or property to be given to
 * one later. It is not one when it is returned, or given to a function that uses it on the spot. Any other pair is unclear,
 * and so is `X::class . '::method'`, which means the same as a pair.
 */
final class StaticCallbacks {

	/** WordPress functions that identify a callback by its class name. A method with the same name counts too. */
	private const HOOK_FUNCTIONS = array(
		'add_action',
		'add_filter',
		'remove_action',
		'remove_filter',
		'has_action',
		'has_filter',
		'register_deactivation_hook',
		'spl_autoload_register',
	);

	/** Functions and methods that use a callback on the spot. `array_map_recursive` is a helper of the extension, not of PHP. */
	private const USED_ON_THE_SPOT = array( 'array_map', 'array_map_recursive', 'assertsame', 'call_user_func', 'is_callable' );

	/**
	 * Takes the file.
	 *
	 * @param SourceFile  $file       The file.
	 * @param RenameMap   $names      Old name to new name.
	 * @param bool        $is_product Whether the file is product code. A class of another file has no old name to keep.
	 * @param UnclearCode $unclear    Where unclear places go.
	 */
	public function __construct( private readonly SourceFile $file, private readonly RenameMap $names, private readonly bool $is_product, private readonly UnclearCode $unclear ) {
	}

	/**
	 * The hook callbacks that name a class of the extension in code, for example as `X::class`.
	 *
	 * @return list<array{Expr, string}> The expression that names the class, and the old name of that class.
	 */
	public function in_code(): array {
		$callbacks = array();
		foreach ( $this->file->nodes( Expr\Array_::class ) as $pair ) {
			if ( ! self::is_pair( $pair ) || self::is_used_on_the_spot( $pair ) ) {
				continue;
			}
			$class = $pair->items[0]->value;
			$old   = $this->class_of( $class );
			if ( null !== $old && $this->names->has_class( $old ) && $this->is_hook_callback( $pair ) ) {
				$callbacks[] = array( $class, $this->names->classes[ strtolower( $old ) ]['old'] );
			}
		}
		$this->require_visible_callbacks();
		$this->require_plain_callbacks();
		return $callbacks;
	}

	/**
	 * Whether a pair is a hook callback. A pair whose use is not known counts as unclear.
	 *
	 * @param Expr\Array_ $pair An array that is_pair() accepts.
	 */
	public function is_hook_callback( Expr\Array_ $pair ): bool {
		if ( self::is_used_on_the_spot( $pair ) ) {
			return false;
		}
		return self::reaches_a_hook( $pair )
			|| $this->unclear->is_judged( 'hook_callbacks', $this->file, $pair, 'This may be a hook callback, which must keep the old class name, or not. The tool sees only where it is stored, not where it is used.' );
	}

	/**
	 * Whether an array has the form `[ class, 'method' ]`.
	 *
	 * @param Expr\Array_ $candidate The array.
	 */
	public static function is_pair( Expr\Array_ $candidate ): bool {
		return 2 === count( $candidate->items ) && ! $candidate->items[0]->key && ! $candidate->items[1]->key && $candidate->items[1]->value instanceof Scalar\String_;
	}

	/**
	 * Whether a node calls a hook function, or a method with the name of one.
	 *
	 * @param Node|null $node The node.
	 */
	public static function is_hook_call( ?Node $node ): bool {
		return in_array( self::called( $node ), self::HOOK_FUNCTIONS, true );
	}

	/**
	 * The lowercase name of the function or method a node calls, or nothing.
	 *
	 * @param Node|null $node The node.
	 */
	public static function called( ?Node $node ): string {
		$name = $node instanceof Expr\FuncCall || $node instanceof Expr\MethodCall || $node instanceof Expr\NullsafeMethodCall || $node instanceof Expr\StaticCall ? $node->name : null;
		return $name instanceof Name || $name instanceof Node\Identifier ? $name->toLowerString() : '';
	}

	/**
	 * Whether a pair is given to a hook function, or kept in a class constant or property.
	 *
	 * @param Expr\Array_ $pair The pair.
	 */
	private static function reaches_a_hook( Expr\Array_ $pair ): bool {
		$around = SourceFile::parent( $pair );
		if ( $around instanceof Node\Arg ) {
			return self::is_hook_call( SourceFile::parent( $around ) );
		}
		$around = self::around_arrays( $pair );
		return $around instanceof Node\PropertyItem || ( $around instanceof Node\Const_ && SourceFile::parent( $around ) instanceof Stmt\ClassConst );
	}

	/**
	 * Whether a pair is returned, or given to a function that uses it on the spot.
	 *
	 * @param Expr\Array_ $pair The pair.
	 */
	private static function is_used_on_the_spot( Expr\Array_ $pair ): bool {
		$around = SourceFile::parent( $pair );
		return ( $around instanceof Node\Arg && in_array( self::called( SourceFile::parent( $around ) ), self::USED_ON_THE_SPOT, true ) )
			|| self::around_arrays( $pair ) instanceof Stmt\Return_;
	}

	/**
	 * The first node around an array that is not an array itself.
	 *
	 * @param Expr\Array_ $inner The array.
	 */
	private static function around_arrays( Expr\Array_ $inner ): ?Node {
		$around = SourceFile::parent( $inner );
		while ( $around instanceof Node\ArrayItem || $around instanceof Expr\Array_ ) {
			$around = SourceFile::parent( $around );
		}
		return $around;
	}

	/**
	 * Notes each hook function whose callback the rules cannot read: the result of a call, or an expression that names a class
	 * in another form than `[ class, 'method' ]`.
	 */
	private function require_visible_callbacks(): void {
		foreach ( $this->file->nodes( Expr\FuncCall::class ) as $call ) {
			$unusual = self::is_hook_call( $call ) ? array_filter( $call->getRawArgs(), static fn( $any ): bool => $any instanceof Node\Arg && ( null !== $any->name || $any->unpack ) ) : array();
			if ( $unusual ) {
				$this->unclear->add( $this->file, $call, 'This hook function gets its arguments by name or from a list, so the tool cannot tell which one is the callback.', 'Write the arguments in their usual order in the extension.' );
				continue;
			}
			$position = str_starts_with( self::called( $call ), 'spl_' ) ? 0 : 1;
			$callback = self::is_hook_call( $call ) ? $call->getRawArgs()[ $position ] ?? null : null;
			if ( $callback instanceof Node\Arg && $callback->value instanceof Expr\CallLike && '' !== self::called( $callback->value ) && ! $callback->value->isFirstClassCallable() ) {
				$this->unclear->add( $this->file, $callback, 'The callback is the result of a call, so the tool cannot see whether it names a class.', 'Write the callback out here in the extension.' );
			} elseif ( $callback instanceof Node\Arg && $this->names_a_class( $callback->value ) ) {
				$this->unclear->add( $this->file, $callback, 'This hook callback names a class in a form that the rules do not know, so the old name would be lost.', "Write it as `[ X::class, 'method' ]` in the extension." );
			}
		}
	}

	/**
	 * Notes each other form of a callback that names a class of the extension in code: a pair whose method is not a plain text,
	 * unless it is used on the spot, and a class name with `::` glued to it.
	 */
	private function require_plain_callbacks(): void {
		foreach ( $this->file->nodes( Expr\Array_::class ) as $pair ) {
			$items = $pair->items;
			if ( 2 === count( $items ) && ! $items[0]->key && ! $items[1]->key && ! self::is_pair( $pair ) && $this->is_own_class( $items[0]->value ) && ! $this->is_own_class( $items[1]->value ) && ! self::is_used_on_the_spot( $pair ) ) {
				$this->unclear->add( $this->file, $pair, 'This may be a hook callback, which must keep the old class name. The tool knows only pairs whose method is a plain text.', "Write it as `[ X::class, 'method' ]` in the extension." );
			}
		}
		foreach ( $this->file->nodes( Expr\BinaryOp\Concat::class ) as $text ) {
			$right = $text->right instanceof Scalar\InterpolatedString ? $text->right->parts[0] : $text->right;
			if ( $this->is_own_class( $text->left ) && ( $right instanceof Scalar\String_ || $right instanceof Node\InterpolatedStringPart ) && str_starts_with( $right->value, '::' ) ) {
				$this->unclear->is_judged( 'plain_texts', $this->file, $text, 'This glues `::` to a class name. If it is a hook callback, it must have the old class name, and it would get the new one.' );
			}
		}
	}

	/**
	 * Whether an expression is `X::class` or `__CLASS__` for a class of the extension. In product code `self` and the like are one.
	 *
	 * @param Expr $expression The expression.
	 */
	private function is_own_class( Expr $expression ): bool {
		if ( $expression instanceof Scalar\MagicConst\Class_ ) {
			return $this->is_product;
		}
		if ( ! $expression instanceof Expr\ClassConstFetch || ! $expression->name instanceof Node\Identifier || 'class' !== $expression->name->toLowerString() ) {
			return false;
		}
		$old = $expression->class instanceof Name ? $this->file->block_at( $expression->getStartFilePos() )->class_name( $this->file->text( $expression->class ) ) : null;
		return null === $old ? $this->is_product : $this->names->has_class( $old );
	}

	/**
	 * Whether a class of the extension is named somewhere in an expression, outside the pairs that the rules know and
	 * outside functions, which hold code and not names.
	 *
	 * @param Expr $expression The expression.
	 */
	private function names_a_class( Expr $expression ): bool {
		if ( $expression instanceof Expr\Closure || $expression instanceof Expr\ArrowFunction ) {
			return false;
		}
		if ( $expression instanceof Expr\Array_ && self::is_pair( $expression ) ) {
			$class = $expression->items[0]->value;
			return ! $class instanceof Expr\ClassConstFetch && ! $class instanceof Scalar\MagicConst\Class_ && $this->names_a_class( $class );
		}
		if ( $expression instanceof Expr\ClassConstFetch || $expression instanceof Scalar\MagicConst\Class_ ) {
			return $this->names->has_class( $this->class_of( $expression ) ?? '' );
		}
		foreach ( $expression->getSubNodeNames() as $name ) {
			foreach ( is_array( $expression->$name ) ? $expression->$name : array( $expression->$name ) as $part ) {
				$part = $part instanceof Node\ArrayItem ? $part->value : $part;
				if ( $part instanceof Expr && $this->names_a_class( $part ) ) {
					return true;
				}
			}
		}
		return false;
	}

	/**
	 * The full old name of the class in a pair, or null when it is an object, a text, or not a product class.
	 *
	 * @param Expr $expression The first item of the pair.
	 */
	private function class_of( Expr $expression ): ?string {
		$is_call = ( $expression instanceof Expr\FuncCall && in_array( self::called( $expression ), array( 'get_class', 'get_called_class' ), true ) )
			|| ( $expression instanceof Expr\ClassConstFetch && $expression->class instanceof Expr );
		if ( $expression instanceof Expr\ClassConstFetch && ( ! $expression->name instanceof Node\Identifier || 'class' !== $expression->name->toLowerString() ) ) {
			return null;
		}
		if ( $expression instanceof Expr\ClassConstFetch && $expression->class instanceof Name ) {
			$old = $this->file->block_at( $expression->getStartFilePos() )->class_name( $this->file->text( $expression->class ) );
			if ( null !== $old ) {
				return $old;
			}
		} elseif ( ! $expression instanceof Scalar\MagicConst\Class_ && ! $is_call ) {
			return null;
		}
		$around = $expression;
		while ( null !== $around && ! $around instanceof Stmt\ClassLike ) {
			$around = SourceFile::parent( $around );
		}
		if ( null === $around?->name || ! $this->is_product ) {
			return null;
		}
		$word = $expression instanceof Expr\ClassConstFetch && $expression->class instanceof Name ? $expression->class->toLowerString() : '';
		if ( $is_call || 'parent' === $word || $around instanceof Stmt\Trait_ || ( 'static' === $word && ! ( $around instanceof Stmt\Class_ && $around->isFinal() ) ) ) {
			$this->unclear->add( $this->file, $expression, 'The class of this hook callback is known only when the code runs, so its old name cannot be kept.', 'Write the class name out in the extension.' );
			return null;
		}
		return PhpName::join( $this->file->block_at( $around->getStartFilePos() )->name, $around->name->toString() );
	}
}
