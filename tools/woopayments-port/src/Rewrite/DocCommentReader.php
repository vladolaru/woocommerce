<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

use PhpParser\Token;

/**
 * Finds class names in doc comments: in the types of tags such as @param, and in tags that point to a class, such as @see.
 */
final class DocCommentReader {

	/** Tags followed by a type. The phpstan- and psalm- forms of each count too. */
	private const TYPE_TAGS = array(
		'param',
		'return',
		'var',
		'throws',
		'property',
		'property-read',
		'property-write',
		'mixin',
		'extends',
		'implements',
		'use',
		'template-extends',
		'template-implements',
		'template-use',
		'assert',
		'assert-if-true',
		'assert-if-false',
		'self-out',
		'this-out',
		'require-extends',
		'require-implements',
		'type',
	);

	/** Tags followed by the name of a class or class member. */
	private const LINK_TAGS = array( 'see', 'uses', 'used-by', 'covers', 'coversDefaultClass', 'covers-default-class' );

	/** Words in types that are not classes. */
	private const KEYWORDS = array(
		'int',
		'integer',
		'string',
		'bool',
		'boolean',
		'float',
		'double',
		'array',
		'object',
		'mixed',
		'void',
		'null',
		'callable',
		'iterable',
		'resource',
		'false',
		'true',
		'self',
		'static',
		'parent',
		'never',
		'scalar',
		'numeric',
		'number',
		'list',
		'empty',
		'noreturn',
		'max',
		'min',
		'this',
		'callback',
		'class',
		'function',
		'value',
		'key',
		'never-return',
		'never-returns',
		'no-return',
	);

	/** A class name with or without a namespace. */
	private const NAME = '\\\\?[A-Za-z_]\w*(?:\\\\[A-Za-z_]\w*)*';

	/**
	 * The class names in a file's doc comments.
	 *
	 * @param array<Token> $tokens The file's tokens.
	 * @return list<array{int, string, bool}> Byte position, name, and whether the tag only points somewhere.
	 */
	public static function read( array $tokens ): array {
		$docs      = array_filter( $tokens, static fn( Token $token ): bool => T_DOC_COMMENT === $token->id );
		$templates = array();
		foreach ( $docs as $doc ) {
			preg_match_all( '/@(?:phpstan-|psalm-)?template(?:-covariant|-contravariant)?\s+(\w+)/', $doc->text, $found );
			array_push( $templates, ...array_map( 'strtolower', $found[1] ) );
		}
		$skip  = array_flip( array_merge( self::KEYWORDS, $templates ) );
		$names = array();
		foreach ( $docs as $doc ) {
			preg_match_all( '/@((?:phpstan-|psalm-)?)([A-Za-z][\w-]*)[^\S\n]*(.*)/', $doc->text, $tags, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
			foreach ( $tags as $tag ) {
				[ $body, $offset ] = $tag[3];
				$found             = array();
				if ( in_array( $tag[2][0], self::LINK_TAGS, true ) ) {
					$found = 1 === preg_match( '/^' . self::NAME . '(?=::|\s|$)/', $body, $link ) ? array( 0 => $link[0] ) : array();
				} elseif ( 'method' === $tag[2][0] ) {
					$found = self::in_method( $body );
				} elseif ( in_array( $tag[2][0], self::TYPE_TAGS, true ) ) {
					$found = self::in_type( substr( $body, 0, self::type_length( $body ) ) );
				}
				foreach ( $found as $position => $name ) {
					if ( ! isset( $skip[ strtolower( ltrim( $name, '\\' ) ) ] ) ) {
						$names[] = array( $doc->pos + $offset + $position, $name, in_array( $tag[2][0], self::LINK_TAGS, true ) );
					}
				}
			}
		}
		return $names;
	}

	/**
	 * Names in `[static] ReturnType name( Type $argument, ... )`.
	 *
	 * @param string $body Text after the tag.
	 * @return array<int, string> Names keyed by position.
	 */
	private static function in_method( string $body ): array {
		$start = 1 === preg_match( '/^static\s+/', $body, $static ) ? strlen( $static[0] ) : 0;
		$type  = substr( $body, $start, self::type_length( substr( $body, $start ) ) );
		$names = array();
		foreach ( self::in_type( $type ) as $position => $name ) {
			$names[ $start + $position ] = $name;
		}
		$open = strpos( $body, '(', $start + strlen( $type ) );
		if ( false !== $open ) {
			preg_match_all( '/[(,]\s*([^\s$(,]+)\s+(?:&?\.\.\.)?\$/', $body, $arguments, PREG_OFFSET_CAPTURE, $open );
			foreach ( $arguments[1] as [ $argument, $offset ] ) {
				foreach ( self::in_type( $argument ) as $position => $name ) {
					$names[ $offset + $position ] = $name;
				}
			}
		}
		return $names;
	}

	/**
	 * Names in a type such as `array<string, Foo>|\Bar|null`. Keys of array shapes and constants after `::` are not classes.
	 *
	 * @param string $type The type.
	 * @return array<int, string> Names keyed by position.
	 */
	private static function in_type( string $type ): array {
		preg_match_all( '/(?<![\w\\\\$:\'"-])' . self::NAME . '(?![\w\\\\-])(?!\??\s*:(?!:))/', $type, $found, PREG_OFFSET_CAPTURE );
		return array_column( $found[0], 0, 1 );
	}

	/**
	 * The length of the type at the start of a text. It ends at the first space outside brackets that is not next to a `|`.
	 *
	 * @param string $text The text.
	 */
	private static function type_length( string $text ): int {
		$depth = 0;
		for ( $i = 0, $length = strlen( $text ); $i < $length; $i++ ) {
			$character = $text[ $i ];
			if ( str_contains( '<{([', $character ) ) {
				++$depth;
			} elseif ( str_contains( '>})]', $character ) ) {
				if ( --$depth < 0 ) {
					return $i;
				}
			} elseif ( 0 === $depth && '$' === $character ) {
				return $i;
			} elseif ( 0 === $depth && ctype_space( $character ) ) {
				if ( 1 !== preg_match( '/\G\s*\|\s*|(?<=\|)\G\s+/', $text, $separator, 0, $i ) ) {
					return $i;
				}
				$i += strlen( $separator[0] ) - 1;
			}
		}
		return $length;
	}
}
