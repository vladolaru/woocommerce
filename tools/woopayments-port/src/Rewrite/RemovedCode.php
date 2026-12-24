<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;

/**
 * Finds carried PHP code that uses something core has removed: a class, function, constant or file from a path under
 * "removed_from_core" in config/layout.json. Such code is a fatal error, or a question that always gets "no".
 *
 * Names in comments and unused imports do not count, because they load nothing. A method that a class got from a removed
 * trait or parent cannot be seen here; the place that uses the trait or parent is.
 */
final class RemovedCode {

	/** What a person can do about a use of removed code. */
	public const TODO = 'Change this code in the extension, so that it works without the removed code. If a use is accepted for now, add the line to "removed_code" in config/exceptions.json with the reason. If the code should not be removed, change "removed_from_core" in config/layout.json.';

	/**
	 * What only removed files declare, keyed by kind and lowercase name: how it is written, where, and whether that is product code.
	 *
	 * @var array<string, array{name: string, path: string, is_product: bool}>
	 */
	private readonly array $gone;

	/**
	 * Lists what the removed files declare. A name that a carried file declares too is not gone.
	 *
	 * @param Context $context The extension, its new names and paths, and the settings.
	 */
	public function __construct( private readonly Context $context ) {
		$gone = array();
		$here = array();
		foreach ( $context->tree->sources as $path => $source ) {
			$is_product = null !== $context->layout->class_folder( $path );
			foreach ( self::declared( $source ) as $key => $name ) {
				if ( ! $context->layout->is_removed( $path ) ) {
					$here[ $key ] = true;
				} elseif ( $is_product || ! isset( $gone[ $key ] ) ) {
					$gone[ $key ] = array(
						'name'       => $name,
						'path'       => $path,
						'is_product' => $is_product,
					);
				}
			}
		}
		$this->gone = array_diff_key( $gone, $here );
	}

	/**
	 * The places in a carried file that use something removed and that no person has accepted in config/exceptions.json.
	 *
	 * @param SourceFile     $file  The file.
	 * @param FileReferences $names What the names in the file mean.
	 * @param list<Edit>     $edits The changes to the file. Text that they delete does not count.
	 * @return list<array{file: string, line: int, code: string, uses: string}>
	 */
	public function uses( SourceFile $file, FileReferences $names, array $edits ): array {
		$is_product = null !== $this->context->layout->class_folder( $file->path );
		$found      = array();
		foreach ( $this->places( $file, $names ) as [ $position, $key ] ) {
			$gone = str_starts_with( $key, 'file ' ) ? $key : null;
			// Tests declare stand-ins for classes of other plugins. When product code names such a class, it means the real one.
			if ( isset( $this->gone[ $key ] ) && ( $this->gone[ $key ]['is_product'] || ! $is_product ) ) {
				$gone = "{$this->gone[ $key ]['name']} from {$this->gone[ $key ]['path']}";
			}
			$is_deleted = array_filter( $edits, static fn( Edit $edit ): bool => '' === $edit->text && $edit->start <= $position && $position < $edit->end );
			if ( null === $gone || $is_deleted ) {
				continue;
			}
			$line = substr_count( $file->code, "\n", 0, $position ) + 1;
			if ( ! $this->context->tree->unclear->is_listed( 'removed_code', $file->path, $file->line( $line ), $line ) ) {
				$found[ "$line $gone" ] = array(
					'file' => $file->path,
					'line' => $line,
					'code' => $file->line( $line ),
					'uses' => $gone,
				);
			}
		}
		array_multisort( array_column( $found, 'line' ), $found );
		return array_values( $found );
	}

	/**
	 * The places as text, grouped by the removed thing. Product code comes first, tests last.
	 *
	 * @param list<array{file: string, line: int, code: string, uses: string}> $uses The places.
	 */
	public static function text( array $uses ): string {
		$groups = array();
		foreach ( $uses as $use ) {
			$groups[ ( str_starts_with( $use['file'], 'tests/' ) ? 'In tests: ' : '' ) . $use['uses'] ][] = "  {$use['file']} line {$use['line']}: {$use['code']}\n";
		}
		uksort( $groups, static fn( string $a, string $b ): int => array( str_starts_with( $a, 'In tests: ' ), $a ) <=> array( str_starts_with( $b, 'In tests: ' ), $b ) );
		$text = '';
		foreach ( $groups as $thing => $lines ) {
			$text .= "$thing\n" . implode( '', $lines );
		}
		return $text;
	}

	/**
	 * Every place in a file that names a class, function, constant or removed file, as byte position and key.
	 *
	 * @param SourceFile     $file  The file.
	 * @param FileReferences $names What the names in the file mean.
	 * @return list<array{int, string}>
	 */
	private function places( SourceFile $file, FileReferences $names ): array {
		$places = array();
		foreach ( $names->references as $reference ) {
			if ( ! $reference->in_doc ) {
				$places[] = array( $reference->start, 'class ' . strtolower( $reference->old ) );
			}
		}
		foreach ( $names->callbacks as [ $class, $old ] ) {
			$places[] = array( $class->getStartFilePos(), 'class ' . strtolower( $old ) );
		}
		foreach ( $file->nodes( String_::class ) as $string ) {
			$name = strtolower( ltrim( $string->value, '\\' ) );
			array_push( $places, array( $string->getStartFilePos(), 'class ' . explode( '::', $name )[0] ), array( $string->getStartFilePos(), "function $name" ), array( $string->getStartFilePos(), "constant $string->value" ) );
			$places[] = $this->file_place( $string, trim( $string->value, '/' ) );
		}
		foreach ( array_merge( $file->nodes( Expr\FuncCall::class ), $file->nodes( Expr\ConstFetch::class ) ) as $node ) {
			if ( $node->name instanceof Name ) {
				$is_call = $node instanceof Expr\FuncCall;
				foreach ( $file->block_at( $node->getStartFilePos() )->function_or_constant( $file->text( $node->name ), $is_call ) as $name ) {
					$places[] = array( $node->getStartFilePos(), $is_call ? 'function ' . strtolower( $name ) : "constant $name" );
				}
			}
		}
		$paths = new FilePaths( $file, $this->context );
		foreach ( $paths->starts() as $start ) {
			$path     = SourceFile::parent( $start );
			$places[] = $this->file_place( $start, ( $path instanceof Expr ? $paths->target( $path ) : null ) ?? '' );
		}
		return array_values( array_filter( $places ) );
	}

	/**
	 * A place that leads to a file or folder core has removed, or null when it leads elsewhere.
	 *
	 * @param Node   $node The code.
	 * @param string $path Where it leads in the extension.
	 * @return array{int, string}|null
	 */
	private function file_place( Node $node, string $path ): ?array {
		$is_removed = $this->context->layout->is_removed( $path ) || $this->context->layout->is_removed( "$path/" );
		return $is_removed ? array( $node->getStartFilePos(), "file $path" ) : null;
	}

	/**
	 * What a file declares: each name as it is written, by key.
	 *
	 * @param SourceFile $file The file.
	 * @return array<string, string>
	 */
	private static function declared( SourceFile $file ): array {
		$keys = array();
		foreach ( $file->blocks as $block ) {
			foreach ( $file->classes( $block ) as $class ) {
				$keys[ 'class ' . strtolower( $class->name ) ] = "class $class->name";
			}
		}
		foreach ( $file->functions() as $name ) {
			$keys[ 'function ' . strtolower( $name ) ] = "function $name";
		}
		foreach ( $file->nodes( Stmt\Const_::class ) as $statement ) {
			foreach ( $statement->consts as $constant ) {
				$name          = 'constant ' . PhpName::join( $file->block_at( $statement->getStartFilePos() )->name, $constant->name->toString() );
				$keys[ $name ] = $name;
			}
		}
		foreach ( $file->nodes( Expr\FuncCall::class ) as $call ) {
			$name = 'define' === StaticCallbacks::called( $call ) && ! $call->isFirstClassCallable() ? $call->getArgs()[0]->value ?? null : null;
			if ( $name instanceof String_ ) {
				$keys[ "constant $name->value" ] = "constant $name->value";
			}
		}
		return $keys;
	}
}
