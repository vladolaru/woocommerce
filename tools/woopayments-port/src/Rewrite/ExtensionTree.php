<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

use Automattic\WooCommerce\WooPaymentsPort\Config;
use Automattic\WooCommerce\WooPaymentsPort\Git\Git;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Name;
use PhpParser\Node\Stmt;
use PhpParser\ParserFactory;

/**
 * The extension at one commit: the files that come into core, the PHP ones parsed.
 */
final class ExtensionTree {

	/** Functions that a guard at the top of a class file may call: they only answer a question. */
	private const QUESTIONS = array( 'defined', 'class_exists', 'interface_exists', 'trait_exists', 'function_exists' );

	/**
	 * Every path in the commit, the left-out ones included, as keys.
	 *
	 * @var array<string, true>
	 */
	public readonly array $all_paths;

	/**
	 * Files that come into core.
	 *
	 * @var array<string, array{mode: string, id: string}>
	 */
	public readonly array $files;

	/**
	 * The folders those files are in, as keys.
	 *
	 * @var array<string, true>
	 */
	public readonly array $folders;

	/**
	 * The PHP files among them.
	 *
	 * @var array<string, SourceFile>
	 */
	public readonly array $sources;

	/**
	 * The text of the scripts and stylesheets among them.
	 *
	 * @var array<string, string>
	 */
	public readonly array $other_code;

	/**
	 * Product classes, interfaces and traits that come into core, keyed by lowercase name.
	 *
	 * @var array<string, ClassDeclaration>
	 */
	public readonly array $classes;

	/**
	 * Product classes that core leaves out with their file, keyed by lowercase name. They get no new name.
	 *
	 * @var array<string, ClassDeclaration>
	 */
	public readonly array $left_out;

	/**
	 * The classes of each test file that gets a new place, keyed by path.
	 *
	 * @var array<string, non-empty-list<ClassDeclaration>>
	 */
	public readonly array $tests;

	/**
	 * Files that hold one class and nothing that runs when the file loads, as path => class name.
	 *
	 * @var array<string, string>
	 */
	public readonly array $class_files;

	/**
	 * Places in the code that no rule covers. The rules add theirs, and the rewriter stops at the end if there are any.
	 *
	 * @var UnclearCode
	 */
	public readonly UnclearCode $unclear;

	/**
	 * Reads and parses the commit. The whole extension is needed: several rules look across files.
	 *
	 * @param Git    $git       Repository that holds the commit.
	 * @param string $tree      Extension commit or tree.
	 * @param Layout $layout    Which paths come into core.
	 * @param string $main_file  The extension's main file, whose presence proves this is an extension tree.
	 * @param Config $exceptions The config/exceptions.json file.
	 */
	public function __construct( Git $git, string $tree, Layout $layout, string $main_file, Config $exceptions ) {
		$this->unclear = new UnclearCode( $exceptions );
		$all           = $git->files( $tree );
		if ( ! isset( $all[ $main_file ] ) ) {
			throw new Stopped( "$tree is not a commit of the extension: it has no $main_file." );
		}
		$folders         = array();
		$this->all_paths = array_fill_keys( array_keys( $all ), true );
		$this->files     = array_filter( $all, static fn( string $path ): bool => ! $layout->is_left_out( $path ), ARRAY_FILTER_USE_KEY );
		foreach ( array_keys( $this->files ) as $path ) {
			for ( $folder = dirname( $path ); '.' !== $folder; $folder = dirname( $folder ) ) {
				$folders[ $folder ] = true;
			}
		}
		$this->folders = $folders;
		$php           = array_filter( $this->files, static fn( array $file, string $path ): bool => str_ends_with( $path, '.php' ) && '120000' !== $file['mode'], ARRAY_FILTER_USE_BOTH );
		$other         = array_filter( $this->files, static fn( array $file, string $path ): bool => OtherFiles::reads( $path ) && '120000' !== $file['mode'], ARRAY_FILTER_USE_BOTH );
		$contents      = $git->blobs( array_values( array_unique( array_column( $php + $other, 'id' ) ) ) );
		$parser        = ( new ParserFactory() )->createForNewestSupportedVersion();
		$sources       = array();
		$classes       = array();
		$left_out      = array();
		$class_files   = array();
		$tests         = array();
		foreach ( $php as $path => $file ) {
			$source           = new SourceFile( $path, $contents[ $file['id'] ], $parser );
			$sources[ $path ] = $source;
			$is_product       = null !== $layout->class_folder( $path );
			$declared         = array_merge( ...array_map( $source->classes( ... ), $source->blocks ) );
			if ( $layout->is_removed( $path ) ) {
				// Nothing in it can be unclear, because core gets none of it. Code that core does get can still name its class or include it.
				$left_out += $is_product ? array_column( array_map( static fn( ClassDeclaration $one ): array => array( strtolower( $one->name ), $one ), $declared ), 1, 0 ) : array();
				if ( $is_product && 1 === count( $declared ) && ! $source->functions() && ! self::running_code( $source, $declared[0] ) ) {
					$class_files[ $path ] = $declared[0]->name;
				}
				continue;
			}
			foreach ( $source->hidden_declarations() as $node ) {
				if ( $is_product || '' !== $source->block_at( $node->getStartFilePos() )->name ) {
					$this->unclear->add( $source, $node, 'This declares a class or function in a place where the rules do not look, such as an `else` or a function.', 'Declare it at the top level of a file of its own in the extension.' );
				}
			}
			foreach ( $source->nodes( Stmt\Enum_::class ) as $node ) {
				$this->unclear->add( $source, $node, 'This is an enum, and there is no rule for enums.', 'Write it as a class with constants in the extension.' );
			}
			foreach ( $source->nodes( Stmt\Const_::class ) as $node ) {
				if ( '' !== $source->block_at( $node->getStartFilePos() )->name ) {
					$this->unclear->add( $source, $node, 'This constant is in a namespace that changes, and there is no rule for that.', 'Put it in a class in the extension.' );
				}
			}
			if ( $declared && $layout->has_test_classes( $path ) ) {
				$tests[ $path ] = $declared;
			}
			if ( ! $is_product ) {
				foreach ( $layout->is_test( $path ) ? array() : $declared as $class ) {
					$this->unclear->add( $source, $class->node, 'This class is outside the folders under "class_folders" in config/layout.json, so it would get no reviewed name, and core\'s autoloader would not find it.', 'Move it to one of those folders in the extension, or add its folder to that list.' );
				}
				continue;
			}
			foreach ( $declared as $class ) {
				$key = strtolower( $class->name );
				if ( isset( $classes[ $key ] ) ) {
					throw new Stopped( "$class->name is declared twice: in {$classes[ $key ]->path} and in $path." );
				}
				$classes[ $key ] = $class;
			}
			if ( $declared && $source->functions() ) {
				throw new Stopped( "$path declares a class and a function. The class needs a namespace and the function must keep its name, so split the file in the extension first." );
			}
			if ( count( $declared ) > 1 ) {
				$this->unclear->add( $source, $declared[1]->node, 'The file declares more than one class, and core\'s autoloader finds only one in each file.', 'Give the class a file of its own in the extension.' );
			} elseif ( $declared ) {
				$running = self::running_code( $source, $declared[0] );
				foreach ( $running as $statement ) {
					$this->unclear->is_judged( 'code_in_class_files', $source, $statement, 'This code runs when the class file loads. If the class loads only when something uses it, the code runs at another time or not at all.' );
				}
				if ( ! $running ) {
					$class_files[ $path ] = $declared[0]->name;
				}
			}
		}
		ksort( $classes, SORT_STRING );
		$this->sources     = $sources;
		$this->other_code  = array_map( static fn( array $file ): string => $contents[ $file['id'] ], $other );
		$this->classes     = $classes;
		$this->left_out    = array_diff_key( $left_out, $classes );
		$this->class_files = $class_files;
		$this->tests       = $tests;
	}

	/**
	 * The statements of a class file that do something when the file loads, besides declaring the class. A class file without
	 * any can load on demand instead.
	 *
	 * @param SourceFile       $source   The file.
	 * @param ClassDeclaration $declared Its class.
	 * @return list<Stmt>
	 */
	private static function running_code( SourceFile $source, ClassDeclaration $declared ): array {
		return array_values(
			array_filter(
				$source->top_level(),
				static fn( Stmt $statement ): bool => ! ( $statement === $declared->statement
					|| $statement instanceof Stmt\Use_ || $statement instanceof Stmt\GroupUse
					|| $statement instanceof Stmt\Declare_ || $statement instanceof Stmt\Nop
					|| ( $statement instanceof Stmt\Expression && $statement->expr instanceof Expr\Include_ )
					|| self::is_guard( $statement ) )
			)
		);
	}

	/**
	 * Whether a statement can only stop the file early: `defined( 'ABSPATH' ) || exit;`, or an `if` that only asks something
	 * and then returns, exits or dies.
	 *
	 * @param Stmt $statement A top-level statement.
	 */
	private static function is_guard( Stmt $statement ): bool {
		if ( $statement instanceof Stmt\Expression && $statement->expr instanceof Expr\BinaryOp\BooleanOr ) {
			return self::only_asks( $statement->expr->left ) && self::only_stops( $statement->expr->right );
		}
		if ( ! $statement instanceof Stmt\If_ || $statement->elseifs || $statement->else || ! self::only_asks( $statement->cond ) ) {
			return false;
		}
		foreach ( $statement->stmts as $inner ) {
			$stops = $inner instanceof Stmt\Nop
				|| ( $inner instanceof Stmt\Return_ && null === $inner->expr )
				|| ( $inner instanceof Stmt\Expression && self::only_stops( $inner->expr ) );
			if ( ! $stops ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether an expression is `exit`, `die` or `wp_die()`, with nothing in it that runs first.
	 *
	 * @param Expr $expression The expression.
	 */
	private static function only_stops( Expr $expression ): bool {
		if ( $expression instanceof Expr\Exit_ ) {
			return null === $expression->expr || self::only_asks( $expression->expr );
		}
		return 'wp_die' === StaticCallbacks::called( $expression ) && $expression instanceof Expr\FuncCall && ! $expression->args;
	}

	/**
	 * Whether an expression only reads: comparisons, constants, variables and texts, and the functions listed in QUESTIONS.
	 *
	 * @param Node $node The expression, or a part of it.
	 */
	private static function only_asks( Node $node ): bool {
		$is_known = $node instanceof Expr\BinaryOp || $node instanceof Expr\BooleanNot || $node instanceof Expr\Isset_
			|| $node instanceof Expr\Variable || $node instanceof Expr\ArrayDimFetch || $node instanceof Expr\ConstFetch || $node instanceof Expr\ClassConstFetch
			|| $node instanceof Node\Scalar || $node instanceof Node\InterpolatedStringPart || $node instanceof Name || $node instanceof Node\Identifier || $node instanceof Node\Arg
			|| ( $node instanceof Expr\FuncCall && in_array( StaticCallbacks::called( $node ), self::QUESTIONS, true ) );
		if ( ! $is_known ) {
			return false;
		}
		foreach ( $node->getSubNodeNames() as $name ) {
			foreach ( is_array( $node->$name ) ? $node->$name : array( $node->$name ) as $part ) {
				if ( $part instanceof Node && ! self::only_asks( $part ) ) {
					return false;
				}
			}
		}
		return true;
	}
}
