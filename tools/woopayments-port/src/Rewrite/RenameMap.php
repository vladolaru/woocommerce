<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

use Automattic\WooCommerce\WooPaymentsPort\Names\NameTable;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;

/**
 * Old name to new name, for every class, function and namespace of the extension at one commit.
 *
 * Classes come from the reviewed name table. A namespace moves to where its classes go. Functions keep their name,
 * because PHP has no alias for a function and WordPress identifies a hook callback by it.
 */
final class RenameMap {

	/**
	 * Old and new class name, keyed by lowercase old name.
	 *
	 * @var array<string, array{old: string, new: string}>
	 */
	public readonly array $classes;

	/**
	 * New namespace of the classes of an old namespace, keyed by lowercase old namespace.
	 *
	 * @var array<string, string>
	 */
	private readonly array $spaces;

	/**
	 * New beginning shared by all namespaces below an old one, keyed by lowercase old namespace.
	 *
	 * @var array<string, string>
	 */
	private readonly array $shared;

	/**
	 * Namespaces of functions that keep their name, as "path|namespace" keys.
	 *
	 * @var array<string, true>
	 */
	private readonly array $kept_spaces;

	/**
	 * New function names, keyed by lowercase old name.
	 *
	 * @var array<string, string>
	 */
	private readonly array $functions;

	/**
	 * Every namespace the extension declares and all namespaces above them, lowercase.
	 *
	 * @var array<string, true>
	 */
	private readonly array $declared;

	/**
	 * Works out the new names.
	 *
	 * @param ExtensionTree $tree           The extension.
	 * @param NameTable     $table          The reviewed names.
	 * @param string        $root           The built-in's namespace.
	 * @param list<string>  $old_namespaces The extension's own top namespaces.
	 */
	public function __construct( ExtensionTree $tree, NameTable $table, private readonly string $root, private readonly array $old_namespaces ) {
		$classes = array();
		$taken   = array();
		foreach ( $tree->classes as $key => $class ) {
			$new = PhpName::join( $root, $table->name( $class->name ) );
			if ( isset( $taken[ strtolower( $new ) ] ) ) {
				throw new Stopped( "{$taken[ strtolower( $new ) ]} and $class->name would both be named $new." );
			}
			$taken[ strtolower( $new ) ] = $class->name;
			$classes[ $key ]             = array(
				'old' => $class->name,
				'new' => $new,
			);
		}
		$this->classes = $classes;
		$this->spaces  = self::spaces( $classes );
		$this->shared  = self::shared( $this->spaces );

		$functions = array();
		$kept      = array();
		$declared  = array();
		foreach ( $tree->sources as $path => $source ) {
			$has_class = array() !== array_merge( ...array_map( $source->classes( ... ), $source->blocks ) );
			foreach ( $source->blocks as $block ) {
				for ( $space = $block->name; '' !== $space; $space = PhpName::space( $space ) ) {
					$declared[ strtolower( $space ) ] = true;
				}
			}
			foreach ( $source->functions() as $name ) {
				$space = PhpName::space( $name );
				if ( ! $this->is_ours( $space ) ) {
					continue;
				}
				$functions[ strtolower( $name ) ] = $has_class ? PhpName::join( $this->space( $space ), PhpName::short( $name ) ) : $name;
				if ( ! $has_class ) {
					$kept[ "$path|$space" ] = true;
				}
			}
		}
		$this->functions   = $functions;
		$this->kept_spaces = $kept;
		$this->declared    = $declared;
	}

	/**
	 * The new name of a class. A name that is not the extension's stays as it is.
	 *
	 * @param string $old Full class name.
	 */
	public function class_name( string $old ): string {
		return $this->classes[ strtolower( $old ) ]['new'] ?? $this->space( $old );
	}

	/**
	 * Whether a class is one of the extension's product classes.
	 *
	 * @param string $old Full class name, in any case.
	 */
	public function has_class( string $old ): bool {
		return isset( $this->classes[ strtolower( $old ) ] );
	}

	/**
	 * Whether the extension declares a function in one of its namespaces.
	 *
	 * @param string $old Full function name.
	 */
	public function has_function( string $old ): bool {
		return isset( $this->functions[ strtolower( $old ) ] );
	}

	/**
	 * The new name of a function.
	 *
	 * @param string $old Full function name.
	 */
	public function function_name( string $old ): string {
		return $this->functions[ strtolower( $old ) ] ?? $this->space( $old );
	}

	/**
	 * Whether a text is only the beginning of the name of a product class, such as `WC_Payments_`. Case must match. `WC_` is
	 * no sign of anything, because WooCommerce's own classes begin with it.
	 *
	 * @param string $text The text, without a leading backslash.
	 */
	public function is_beginning_of_class( string $text ): bool {
		foreach ( strlen( $text ) > strlen( 'WC_' ) ? $this->classes : array() as $class ) {
			if ( str_starts_with( $class['old'], $text ) && $class['old'] !== $text ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * The new name of a namespace, or of any name below one of the extension's namespaces.
	 *
	 * @param string $old Full name.
	 */
	public function space( string $old ): string {
		if ( isset( $this->spaces[ strtolower( $old ) ] ) ) {
			return $this->spaces[ strtolower( $old ) ];
		}
		if ( ! $this->is_ours( $old ) ) {
			return $old;
		}
		// A name nobody listed, for example a test's own class: it follows the nearest namespace that has a new place.
		$above = PhpName::space( $old );
		if ( isset( $this->spaces[ strtolower( $above ) ] ) ) {
			return PhpName::join( $this->spaces[ strtolower( $above ) ], PhpName::short( $old ) );
		}
		for ( ; '' !== $above; $above = PhpName::space( $above ) ) {
			$place = $this->shared[ strtolower( $above ) ] ?? $this->spaces[ strtolower( $above ) ] ?? null;
			if ( null !== $place ) {
				return $place . substr( $old, strlen( $above ) );
			}
		}
		$prefix = array_values( array_filter( $this->old_namespaces, static fn( string $prefix ): bool => 0 === stripos( "$old\\", "$prefix\\" ) ) )[0];
		return $this->root . substr( $old, strlen( $prefix ) );
	}

	/**
	 * The new namespace of a block of a file. A block that declares functions but no class keeps its namespace.
	 *
	 * @param string $path The file.
	 * @param string $old  The block's namespace.
	 */
	public function block_space( string $path, string $old ): string {
		return isset( $this->kept_spaces[ "$path|$old" ] ) ? $old : $this->space( $old );
	}

	/**
	 * The new form of a text that is exactly a class name or `Class::member` of the extension, or null when it is not.
	 * Case must match.
	 *
	 * @param string $text The text, without a leading backslash.
	 */
	public function in_text( string $text ): ?string {
		if ( 1 !== preg_match( '/^(\w[\w\\\\]*)(::\w+)?$/D', $text, $parts ) ) {
			return null;
		}
		if ( ( $this->classes[ strtolower( $parts[1] ) ]['old'] ?? null ) === $parts[1] ) {
			return $this->class_name( $parts[1] ) . ( $parts[2] ?? '' );
		}
		return null;
	}

	/**
	 * Whether a text is the name of one of the extension's functions or namespaces that changes, or a namespace with a
	 * backslash behind it, which is the beginning of a class name.
	 *
	 * @param string $text The text, without a leading backslash.
	 */
	public function is_other_name( string $text ): bool {
		$name = rtrim( $text, '\\' );
		foreach ( $this->old_namespaces as $prefix ) {
			if ( str_starts_with( $text, "$prefix\\" ) ) {
				$new = $this->functions[ strtolower( $name ) ] ?? ( isset( $this->declared[ strtolower( $name ) ] ) ? $this->space( $name ) : $name );
				return $new !== $name;
			}
		}
		return false;
	}

	/**
	 * Whether a name is one of the extension's own namespaces or below one.
	 *
	 * @param string $name Full name.
	 */
	private function is_ours( string $name ): bool {
		foreach ( $this->old_namespaces as $prefix ) {
			if ( 0 === stripos( "$name\\", "$prefix\\" ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Where each old namespace goes: to the namespace of its classes, which must agree.
	 *
	 * @param array<string, array{old: string, new: string}> $classes The classes.
	 * @return array<string, string>
	 */
	private static function spaces( array $classes ): array {
		$spaces = array();
		foreach ( $classes as $class ) {
			$old = PhpName::space( $class['old'] );
			if ( '' === $old ) {
				continue;
			}
			$new   = PhpName::space( $class['new'] );
			$known = $spaces[ strtolower( $old ) ] ??= $new;
			if ( $known !== $new ) {
				throw new Stopped( "The classes of the namespace $old go to two places, $known and $new. Fix the name table: a namespace can have only one new name." );
			}
		}
		return $spaces;
	}

	/**
	 * For each namespace above the known ones, the new beginning they share, when there is exactly one.
	 *
	 * @param array<string, string> $spaces New namespaces keyed by lowercase old namespace.
	 * @return array<string, string>
	 */
	private static function shared( array $spaces ): array {
		$beginnings = array();
		foreach ( $spaces as $old => $new ) {
			for ( $above = PhpName::space( $old ), $begin = PhpName::space( $new ); '' !== $above; $above = PhpName::space( $above ), $begin = PhpName::space( $begin ) ) {
				$beginnings[ $above ][ $begin ] = true;
			}
		}
		$shared = array();
		foreach ( $beginnings as $above => $found ) {
			if ( 1 === count( $found ) && '' !== array_key_first( $found ) ) {
				$shared[ $above ] = array_key_first( $found );
			}
		}
		return $shared;
	}
}
