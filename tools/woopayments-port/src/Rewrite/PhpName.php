<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

/**
 * Small questions about PHP names. Names are written without a leading backslash.
 */
final class PhpName {

	/**
	 * The last part of a name: `B` for `A\B`.
	 *
	 * @param string $name Full name.
	 */
	public static function short( string $name ): string {
		return substr( (string) strrchr( '\\' . $name, '\\' ), 1 );
	}

	/**
	 * Everything before the last part: `A` for `A\B`, nothing for `B`.
	 *
	 * @param string $name Full name.
	 */
	public static function space( string $name ): string {
		return substr( $name, 0, max( 0, (int) strrpos( $name, '\\' ) ) );
	}

	/**
	 * Joins a namespace and a name.
	 *
	 * @param string $space Namespace, or nothing.
	 * @param string $name  Name below it.
	 */
	public static function join( string $space, string $name ): string {
		return '' === $space ? $name : "$space\\$name";
	}

	/**
	 * Whether two names mean the same class. PHP ignores case in class names.
	 *
	 * @param string $a A name.
	 * @param string $b A name.
	 */
	public static function same( string $a, string $b ): bool {
		return 0 === strcasecmp( $a, $b );
	}

	/**
	 * The full name that a name written in code means, or null for self, static and parent.
	 *
	 * @param string                $text    The name as written.
	 * @param string                $space   The namespace it is written in.
	 * @param array<string, string> $imports Imported full names, keyed by lowercase alias.
	 */
	public static function resolve( string $text, string $space, array $imports ): ?string {
		if ( in_array( strtolower( $text ), array( 'self', 'static', 'parent' ), true ) ) {
			return null;
		}
		if ( '\\' === $text[0] ) {
			return substr( $text, 1 );
		}
		if ( 0 === strncasecmp( $text, 'namespace\\', 10 ) ) {
			return self::join( $space, substr( $text, 10 ) );
		}
		$first  = explode( '\\', $text, 2 )[0];
		$import = $imports[ strtolower( $first ) ] ?? null;
		return null === $import ? self::join( $space, $text ) : $import . substr( $text, strlen( $first ) );
	}
}
