<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;

/**
 * Stops at carried PHP code that uses one of the extension's own classes, functions or constants when no file that core
 * carries declares it. In core that is a fatal error, or a question that always gets "no". It does not matter why the name
 * is missing: core removes its file, its folder stays out, or the extension deleted it.
 *
 * Names in comments and unused imports do not count, because they load nothing.
 */
final class MissingNames {

	/** How the extension's own names begin outside its namespaces. Nothing of WooCommerce or another plugin begins like this. */
	private const OWN = array(
		'class'    => '~^(?:WC_(?:REST_)?Payments(?:_|$)|WC_Payment_(?:Gateway|Token)_WCPay)~i',
		'function' => '~^(?:wcpay_|WC_Payments)~i',
		'constant' => '~^WCPAY_~',
	);

	/**
	 * What carried files and core's start declare, keyed by kind and name, and whether product code declares it.
	 *
	 * @var array<string, bool>
	 */
	private readonly array $here;

	/**
	 * Lists what the carried files declare.
	 *
	 * @param Context $context The extension, its new names and paths, and the settings.
	 */
	public function __construct( private readonly Context $context ) {
		$here = array_fill_keys( $context->config->texts( 'declared_by_the_start' ), true );
		foreach ( $context->tree->sources as $path => $source ) {
			foreach ( $context->layout->is_removed( $path ) ? array() : self::declared( $source ) as [ $kind, $name ] ) {
				$key          = self::key( $kind, $name );
				$here[ $key ] = ( $here[ $key ] ?? false ) || ! $context->layout->is_test( $path );
			}
		}
		$this->here = $here;
	}

	/**
	 * Notes the places in a file that use a missing name.
	 *
	 * @param SourceFile     $file  The file.
	 * @param FileReferences $names What the names in the file mean.
	 * @param list<Edit>     $edits What the rules change in it.
	 */
	public function note( SourceFile $file, FileReferences $names, array $edits ): void {
		$is_test = $this->context->layout->is_test( $file->path );
		foreach ( $this->uses( $file, $names, $is_test ) as [ $position, $kind, $meanings ] ) {
			// Of a short function name, PHP takes the one in the namespace first, and then the one outside.
			$name       = $meanings[ count( $meanings ) - 1 ] ?? '';
			$is_here    = array_filter( $meanings, fn( string $meaning ): bool => $this->here[ self::key( $kind, $meaning ) ] ?? false );
			$is_in_test = $is_test && array_filter( $meanings, fn( string $meaning ): bool => isset( $this->here[ self::key( $kind, $meaning ) ] ) );
			if ( $is_here || $is_in_test || ! $this->is_own( $kind, $name ) || Rules\LeftOutClasses::covers( $edits, $position ) ) {
				continue;
			}
			$left_out = 'class' === $kind && isset( $this->context->tree->left_out[ strtolower( $name ) ] ) ? ' Core leaves this class out on purpose. If core can do without this code, or needs other code, add the lines and what core has instead to "left_out_classes" in config/exceptions.json.' : '';
			$this->context->tree->unclear->is_judged( 'missing_names', $file, substr_count( $file->code, "\n", 0, $position ) + 1, "This uses the $kind $name, and no file that core carries declares it. In core that is a fatal error, or a question that always gets \"no\".$left_out" );
		}
	}

	/**
	 * Every place in a file that uses a class, function or constant: byte position, kind, and the full names it can mean.
	 *
	 * @param SourceFile     $file    The file.
	 * @param FileReferences $names   What the names in the file mean.
	 * @param bool           $is_test Whether the file is a test. A text there may name a class to say that it is gone.
	 * @return list<array{int, string, list<string>}>
	 */
	private function uses( SourceFile $file, FileReferences $names, bool $is_test ): array {
		$uses  = array();
		$asked = array();
		foreach ( $names->references as $reference ) {
			if ( ! $reference->in_doc ) {
				$uses[] = array( $reference->start, 'class', array( $reference->old ) );
			}
		}
		foreach ( $names->callbacks as [ $class, $old ] ) {
			$uses[] = array( $class->getStartFilePos(), 'class', array( $old ) );
		}
		foreach ( $file->nodes( String_::class ) as $text ) {
			$name = ltrim( $text->value, '\\' );
			$call = SourceFile::parent( SourceFile::parent( $text ) ?? $text );
			if ( in_array( StaticCallbacks::called( $call ), array( 'defined', 'function_exists' ), true ) ) {
				$asked[] = $name;
			}
			// Case counts here: options and hooks have names such as `wc_payments_...`.
			if ( StaticCallbacks::is_hook_call( $call ) && $call instanceof Expr\CallLike && ( $call->getRawArgs()[1]->value ?? null ) === $text && ! str_contains( $name, '::' ) ) {
				$uses[] = array( $text->getStartFilePos(), 'function', array( $name ) );
			} elseif ( ! $is_test && 1 === preg_match( '/^(W[\w\\\\]+)(?:::\w+)?$/D', $name, $parts ) && ! isset( $this->here[ self::key( 'function', $name ) ] ) ) {
				$uses[] = array( $text->getStartFilePos(), 'class', array( $parts[1] ) );
			}
		}
		foreach ( array_merge( $file->nodes( Expr\FuncCall::class ), $file->nodes( Expr\ConstFetch::class ) ) as $node ) {
			if ( $node->name instanceof Name ) {
				$is_call  = $node instanceof Expr\FuncCall;
				$meanings = $file->block_at( $node->getStartFilePos() )->function_or_constant( $file->text( $node->name ), $is_call );
				// Code that asks first works without the name: a store can declare such a function or constant itself.
				if ( ! array_intersect( $asked, $meanings ) ) {
					$uses[] = array( $node->getStartFilePos(), $is_call ? 'function' : 'constant', $meanings );
				}
			}
		}
		return $uses;
	}

	/**
	 * Whether a name is one of the extension's own: by how it begins, or because the name table has a row for it.
	 *
	 * @param string $kind What it names.
	 * @param string $name Full name.
	 */
	private function is_own( string $kind, string $name ): bool {
		return 1 === preg_match( self::OWN[ $kind ], $name ) || $this->context->names->is_ours( PhpName::space( $name ) ) || ( 'class' === $kind && $this->context->names->has_row( $name ) );
	}

	/**
	 * What a file declares: kind and full name.
	 *
	 * @param SourceFile $file The file.
	 * @return list<array{string, string}>
	 */
	private static function declared( SourceFile $file ): array {
		$declared = array_map( static fn( string $name ): array => array( 'function', $name ), $file->functions() );
		foreach ( $file->blocks as $block ) {
			foreach ( $file->classes( $block ) as $class ) {
				$declared[] = array( 'class', $class->name );
			}
		}
		foreach ( $file->nodes( Stmt\Const_::class ) as $statement ) {
			foreach ( $statement->consts as $constant ) {
				$declared[] = array( 'constant', PhpName::join( $file->block_at( $statement->getStartFilePos() )->name, $constant->name->toString() ) );
			}
		}
		foreach ( $file->nodes( Expr\FuncCall::class ) as $call ) {
			$argument = 'define' === StaticCallbacks::called( $call ) ? $call->getRawArgs()[0] ?? null : null;
			if ( $argument instanceof Node\Arg && $argument->value instanceof String_ ) {
				$declared[] = array( 'constant', $argument->value->value );
			}
		}
		return $declared;
	}

	/**
	 * The key of a name. Case counts only for constants.
	 *
	 * @param string $kind What it names.
	 * @param string $name Full name.
	 */
	private static function key( string $kind, string $name ): string {
		return "$kind " . ( 'constant' === $kind ? $name : strtolower( $name ) );
	}
}
