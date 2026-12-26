<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar;
use PhpParser\Node\Stmt;

/**
 * Works out which file or folder a path expression means, for expressions that start from a known folder: `__DIR__`,
 * `dirname( __FILE__ )`, `plugin_dir_path( __FILE__ )`, a constant such as WCPAY_ABSPATH, or a variable that holds a path
 * made from one of those.
 */
final class FilePaths {

	/**
	 * The file, in the extension.
	 *
	 * @var string
	 */
	private readonly string $path;

	/**
	 * Its place in core.
	 *
	 * @var string
	 */
	private readonly string $new_path;

	/**
	 * Place in core of the extension's root folder.
	 *
	 * @var string
	 */
	public readonly string $new_root;

	/**
	 * Constants that hold the extension's root folder.
	 *
	 * @var list<string>
	 */
	private readonly array $constants;

	/**
	 * What the variables that hold a path mean; null for one that is set more than once, so its meaning is not certain.
	 *
	 * @var array<string, array{old: string, new: string}|null>
	 */
	private readonly array $variables;

	/**
	 * Variables that hold a known folder as it is, without a text behind it.
	 *
	 * @var array<string, true>
	 */
	private readonly array $bare;

	/**
	 * Reads the file's path variables.
	 *
	 * @param SourceFile $file    The file.
	 * @param Context    $context The extension and its new paths.
	 */
	public function __construct( private readonly SourceFile $file, Context $context ) {
		$this->path      = $file->path;
		$this->new_path  = $context->placement->paths[ $file->path ];
		$this->new_root  = dirname( $context->placement->paths[ $context->config->text( 'main_file' ) ] );
		$this->constants = $context->config->texts( 'root_path_constants' );
		$variables       = array();
		$bare            = array();
		foreach ( $file->nodes( Expr\Assign::class ) as $assignment ) {
			if ( ! $assignment->var instanceof Expr\Variable || ! is_string( $assignment->var->name ) ) {
				continue;
			}
			$value = $assignment->expr;
			$text  = null;
			if ( $value instanceof Expr\BinaryOp\Concat && $value->right instanceof Scalar\String_ ) {
				$text  = $value->right->value;
				$value = $value->left;
			}
			$folder = $this->known_folder( $value );
			if ( ! $folder ) {
				continue;
			}
			$name = $assignment->var->name;
			$old  = self::normalize( "{$folder['old']}/$text" );
			// The rule PathLiterals corrects the text in the assignment, so the variable already leads to the new place.
			$variables[ $name ] = array(
				'old' => $old,
				'new' => $context->placement->of( $old ) ?? self::normalize( "{$folder['new']}/$text" ),
			);
			if ( null === $text ) {
				$bare[ $name ] = true;
			}
		}
		foreach ( $variables ? $this->times_set() : array() as $name => $times ) {
			if ( $times > 1 && isset( $variables[ $name ] ) ) {
				$variables[ $name ] = null;
			}
		}
		$this->variables = $variables;
		$this->bare      = $bare;
	}

	/**
	 * Every place in the file where a path starts: each known folder, and each use of a variable that holds a path.
	 *
	 * @return list<Expr>
	 */
	public function starts(): array {
		$starts = array();
		foreach ( array( Scalar\MagicConst\Dir::class, Expr\ConstFetch::class, Expr\FuncCall::class ) as $type ) {
			foreach ( $this->file->nodes( $type ) as $expression ) {
				$around = SourceFile::parent( SourceFile::parent( $expression ) ?? $expression );
				// In `dirname( __DIR__ )` the path starts at the outer call.
				if ( $this->known_folder( $expression ) && ! ( $around instanceof Expr && $this->known_folder( $around ) ) ) {
					$starts[] = $expression;
				}
			}
		}
		foreach ( $this->file->nodes( Expr\Variable::class ) as $variable ) {
			$around = SourceFile::parent( $variable );
			if ( is_string( $variable->name ) && array_key_exists( $variable->name, $this->variables ) && ! ( $around instanceof Expr\Assign && $around->var === $variable ) ) {
				$starts[] = $variable;
			}
		}
		return $starts;
	}

	/**
	 * Whether an expression can be used as it is, without a text behind it. A known folder cannot, because the files in it
	 * may have gone elsewhere. A variable with a corrected path can, unless `dirname()` goes up from there.
	 *
	 * @param Expr $start One of the starts.
	 */
	public function is_complete( Expr $start ): bool {
		$around = SourceFile::parent( $start );
		if ( $start instanceof Expr\Variable ) {
			$call = $around instanceof Node\Arg ? SourceFile::parent( $around ) : null;
			return ! isset( $this->bare[ is_string( $start->name ) ? $start->name : '' ] ) && 'dirname' !== StaticCallbacks::called( $call );
		}
		return $around instanceof Expr\Assign && $around->expr === $start && $around->var instanceof Expr\Variable && is_string( $around->var->name );
	}

	/**
	 * The folder an expression means, in the extension and in core, or null when that is not known.
	 *
	 * @param Expr $expression The expression.
	 * @return array{old: string, new: string}|null
	 */
	public function folder( Expr $expression ): ?array {
		if ( $expression instanceof Expr\Variable && is_string( $expression->name ) ) {
			return $this->variables[ $expression->name ] ?? null;
		}
		return $this->known_folder( $expression );
	}

	/**
	 * The extension path that `<folder> . 'text'` means, or null when the expression has another form.
	 *
	 * @param Expr $expression The expression.
	 */
	public function target( Expr $expression ): ?string {
		if ( ! $expression instanceof Expr\BinaryOp\Concat || ! $expression->right instanceof Scalar\String_ ) {
			return null;
		}
		$folder = $this->folder( $expression->left );
		return $folder ? self::normalize( "{$folder['old']}/{$expression->right->value}" ) : null;
	}

	/**
	 * Removes empty, `.` and `..` parts from a path.
	 *
	 * @param string $path The path.
	 */
	public static function normalize( string $path ): string {
		$parts = array();
		foreach ( explode( '/', $path ) as $part ) {
			if ( '..' === $part && $parts && '..' !== end( $parts ) ) {
				array_pop( $parts );
			} elseif ( '' !== $part && '.' !== $part ) {
				$parts[] = $part;
			}
		}
		return implode( '/', $parts );
	}

	/**
	 * How to get from a folder to a file or folder.
	 *
	 * @param string $folder Where to start.
	 * @param string $target Where to go.
	 */
	public static function relative( string $folder, string $target ): string {
		$from = '' === $folder ? array() : explode( '/', $folder );
		$to   = explode( '/', $target );
		// The last part of the target always stays, so its name is part of the result.
		while ( $from && isset( $to[1] ) && $from[0] === $to[0] ) {
			array_shift( $from );
			array_shift( $to );
		}
		return str_repeat( '../', count( $from ) ) . implode( '/', $to );
	}

	/**
	 * The folder of an expression that is not a variable.
	 *
	 * @param Expr $expression The expression.
	 * @return array{old: string, new: string}|null
	 */
	private function known_folder( Expr $expression ): ?array {
		if ( $expression instanceof Expr\ConstFetch && in_array( $expression->name->toString(), $this->constants, true ) ) {
			return array(
				'old' => '',
				'new' => $this->new_root,
			);
		}
		$levels = $this->levels_up( $expression );
		return null === $levels ? null : array(
			'old' => self::normalize( dirname( $this->path, $levels ) ),
			'new' => self::normalize( dirname( $this->new_path, $levels ) ),
		);
	}

	/**
	 * How often the file gives each variable a value, in any function: a name used twice may mean two things.
	 *
	 * @return array<string, int>
	 */
	private function times_set(): array {
		$times = array();
		foreach ( $this->file->nodes( Expr\Variable::class ) as $variable ) {
			$around = SourceFile::parent( $variable );
			$is_set = ( ( $around instanceof Expr\Assign || $around instanceof Expr\AssignRef || $around instanceof Expr\AssignOp || $around instanceof Node\Param || $around instanceof Node\StaticVar ) && $around->var === $variable )
				|| ( $around instanceof Stmt\Foreach_ && $around->expr !== $variable )
				|| $around instanceof Stmt\Global_;
			if ( $is_set && is_string( $variable->name ) ) {
				$times[ $variable->name ] = ( $times[ $variable->name ] ?? 0 ) + 1;
			}
		}
		return $times;
	}

	/**
	 * How many levels above the file an expression points: 1 for `__DIR__`, 2 for `dirname( __DIR__ )`, null for other expressions.
	 *
	 * @param Expr $expression The expression.
	 * @return int<1, max>|null
	 */
	private function levels_up( Expr $expression ): ?int {
		if ( $expression instanceof Scalar\MagicConst\Dir ) {
			return 1;
		}
		if ( ! $expression instanceof Expr\FuncCall || ! $expression->name instanceof Name || $expression->isFirstClassCallable() ) {
			return null;
		}
		$arguments = $expression->getArgs();
		$start     = $arguments[0]->value ?? null;
		$extra     = $start instanceof Scalar\MagicConst\File ? 0 : ( $start instanceof Scalar\MagicConst\Dir ? 1 : null );
		$function  = $expression->name->toLowerString();
		if ( 'plugin_dir_path' === $function && 0 === $extra ) {
			return 1;
		}
		if ( 'dirname' !== $function || null === $extra ) {
			return null;
		}
		$levels = $arguments[1]->value ?? null;
		if ( null === $levels ) {
			return 1 + $extra;
		}
		return $levels instanceof Scalar\Int_ && $levels->value > 0 ? $levels->value + $extra : null;
	}
}
