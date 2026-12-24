<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use PhpParser\Node;
use PhpParser\Node\Stmt;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitorAbstract;
use PhpParser\Parser;
use PhpParser\Token;

/**
 * One parsed PHP file of the extension. The rules read the syntax tree and answer with byte positions in the source text.
 */
final class SourceFile {

	/**
	 * Top-level statements.
	 *
	 * @var array<Stmt>
	 */
	public readonly array $statements;

	/**
	 * All tokens, comments included.
	 *
	 * @var array<Token>
	 */
	public readonly array $tokens;

	/**
	 * The file's namespace blocks.
	 *
	 * @var non-empty-list<NamespaceBlock>
	 */
	public readonly array $blocks;

	/**
	 * Every node of the file by class, in source order.
	 *
	 * @var array<class-string, list<Node>>
	 */
	private readonly array $nodes;

	/**
	 * Parses the file.
	 *
	 * @param string $path   Extension path.
	 * @param string $code   Source text.
	 * @param Parser $parser The parser.
	 */
	public function __construct( public readonly string $path, public readonly string $code, Parser $parser ) {
		try {
			$this->statements = $parser->parse( $code ) ?? array();
		} catch ( \PhpParser\Error $e ) {
			throw new Stopped( "$path is not valid PHP: " . $e->getMessage() );
		}
		$this->tokens = $parser->getTokens();
		$index        = new class() extends NodeVisitorAbstract {
			/**
			 * Nodes by class.
			 *
			 * @var array<class-string, list<Node>>
			 */
			public array $nodes = array();

			/**
			 * The nodes around the current one.
			 *
			 * @var list<Node>
			 */
			private array $path = array();

			/**
			 * Files the node and notes its parent.
			 *
			 * @param Node $node The node.
			 */
			public function enterNode( Node $node ) {
				$node->setAttribute( 'parent', $this->path ? $this->path[ count( $this->path ) - 1 ] : null );
				$this->path[]                  = $node;
				$this->nodes[ $node::class ][] = $node;
				return null;
			}

			/**
			 * Leaves the node.
			 *
			 * @param Node $node The node.
			 */
			public function leaveNode( Node $node ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.Found -- The parser's interface asks for it.
				array_pop( $this->path );
				return null;
			}
		};
		( new NodeTraverser( $index ) )->traverse( $this->statements );
		$this->nodes  = $index->nodes;
		$this->blocks = $this->read_blocks();
	}

	/**
	 * Every node of a class, in source order.
	 *
	 * @template T of Node
	 * @param class-string<T> $type The node class, exactly.
	 * @return list<T>
	 */
	public function nodes( string $type ): array {
		$nodes = array();
		foreach ( $this->nodes[ $type ] ?? array() as $node ) {
			if ( $node instanceof $type ) {
				$nodes[] = $node;
			}
		}
		return $nodes;
	}

	/**
	 * The node around a node, or null at the top level.
	 *
	 * @param Node $node The node.
	 */
	public static function parent( Node $node ): ?Node {
		$parent = $node->getAttribute( 'parent' );
		return $parent instanceof Node ? $parent : null;
	}

	/**
	 * The source text of a node.
	 *
	 * @param Node $node The node.
	 */
	public function text( Node $node ): string {
		return substr( $this->code, $node->getStartFilePos(), $node->getEndFilePos() - $node->getStartFilePos() + 1 );
	}

	/**
	 * One line of the source, without the space around it.
	 *
	 * @param int $number Line number, counted from 1.
	 */
	public function line( int $number ): string {
		return trim( explode( "\n", $this->code, $number + 1 )[ $number - 1 ] ?? '' );
	}

	/**
	 * The namespace block a position is in.
	 *
	 * @param int $position Byte position.
	 */
	public function block_at( int $position ): NamespaceBlock {
		foreach ( $this->blocks as $block ) {
			if ( $position >= $block->start && $position <= $block->end ) {
				return $block;
			}
		}
		return $this->blocks[0];
	}

	/**
	 * The statements at the top level of the file, inside its namespace blocks.
	 *
	 * @return list<Stmt>
	 */
	public function top_level(): array {
		return array_merge( ...array_map( static fn( NamespaceBlock $block ): array => array_values( $block->statements ), $this->blocks ) );
	}

	/**
	 * Named classes and functions that are declared deeper than classes() and functions() look: in an `else`, in a function,
	 * or in an `if` inside an `if`.
	 *
	 * @return list<Stmt\ClassLike|Stmt\Function_>
	 */
	public function hidden_declarations(): array {
		$known = array();
		foreach ( $this->top_level() as $statement ) {
			array_push( $known, $statement, ...( $statement instanceof Stmt\If_ ? $statement->stmts : array() ) );
		}
		$declared = array_merge( $this->nodes( Stmt\Class_::class ), $this->nodes( Stmt\Interface_::class ), $this->nodes( Stmt\Trait_::class ), $this->nodes( Stmt\Function_::class ) );
		return array_values( array_filter( $declared, static fn( Stmt $node ): bool => null !== $node->name && ! in_array( $node, $known, true ) ) );
	}

	/**
	 * The classes, interfaces and traits a block declares, at its top level or directly inside an `if`.
	 *
	 * @param NamespaceBlock $block One of the file's blocks.
	 * @return list<ClassDeclaration>
	 */
	public function classes( NamespaceBlock $block ): array {
		$classes = array();
		foreach ( $block->statements as $statement ) {
			foreach ( $statement instanceof Stmt\If_ ? $statement->stmts : array( $statement ) as $candidate ) {
				if ( $candidate instanceof Stmt\ClassLike && null !== $candidate->name ) {
					$classes[] = new ClassDeclaration( PhpName::join( $block->name, $candidate->name->toString() ), $this->path, $candidate, $candidate->name, $statement );
				}
			}
		}
		return $classes;
	}

	/**
	 * The full names of the functions the file declares, at the top level or directly inside an `if`.
	 *
	 * @return list<string>
	 */
	public function functions(): array {
		$functions = array();
		foreach ( $this->blocks as $block ) {
			foreach ( $block->statements as $statement ) {
				foreach ( $statement instanceof Stmt\If_ ? $statement->stmts : array( $statement ) as $candidate ) {
					if ( $candidate instanceof Stmt\Function_ ) {
						$functions[] = PhpName::join( $block->name, $candidate->name->toString() );
					}
				}
			}
		}
		return $functions;
	}

	/**
	 * Splits the file at its namespace lines.
	 *
	 * @return non-empty-list<NamespaceBlock>
	 */
	private function read_blocks(): array {
		$blocks = array();
		foreach ( $this->statements as $statement ) {
			if ( $statement instanceof Stmt\Namespace_ ) {
				if ( Stmt\Namespace_::KIND_BRACED === $statement->getAttribute( 'kind' ) ) {
					throw new Stopped( "$this->path: namespaces with braces are not supported." );
				}
				$blocks[] = new NamespaceBlock( $statement->name?->toString() ?? '', $statement, $statement->stmts, $statement->getStartFilePos(), $statement->getEndFilePos() );
			}
		}
		return $blocks ? $blocks : array( new NamespaceBlock( '', null, $this->statements, 0, strlen( $this->code ) ) );
	}
}
