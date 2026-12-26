<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

use PhpParser\Token;

/**
 * Finds class names in doc comments: in the types of tags such as @param, and in tags that point to a class, such as @see.
 * A type that goes on over several lines is read up to the end of the first.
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
	private const LINK_TAGS = array( 'see', 'uses', 'used-by', 'covers', 'coversDefaultClass', 'covers-default-class', 'class', 'hooked' );

	/** Tags followed by a name of their own, and perhaps by types: `T of Foo = Bar`. */
	private const TEMPLATE_TAGS = array( 'template', 'template-covariant', 'template-contravariant' );

	/** Tags followed by free text. The rules leave that alone, so a class name there is no surprise. */
	private const TEXT_TAGS = array( 'deprecated', 'internal', 'package', 'since', 'testdox', 'todo' );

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
		$tags      = self::tags( $tokens );
		$templates = array();
		foreach ( $tags as [ , $tag, $body ] ) {
			if ( in_array( $tag, self::TEMPLATE_TAGS, true ) && 1 === preg_match( '/^\w+/', $body, $template ) ) {
				$templates[] = strtolower( $template[0] );
			}
		}
		$skip  = array_flip( array_merge( self::KEYWORDS, $templates ) );
		$names = array();
		foreach ( $tags as [ $start, $tag, $body ] ) {
			$found = array();
			if ( in_array( $tag, self::LINK_TAGS, true ) ) {
				$found = 1 === preg_match( '/^' . self::NAME . '(?=::|\s|$)/', $body, $link ) ? array( 0 => $link[0] ) : array();
			} elseif ( 'method' === $tag ) {
				$found = self::in_method( $body );
			} elseif ( in_array( $tag, self::TEMPLATE_TAGS, true ) ) {
				$found = self::in_template( $body );
			} elseif ( in_array( $tag, self::TYPE_TAGS, true ) ) {
				$found = self::in_type( substr( $body, 0, self::type_length( $body ) ) );
			}
			foreach ( $found as $position => $name ) {
				if ( ! isset( $skip[ strtolower( ltrim( $name, '\\' ) ) ] ) ) {
					$names[] = array( $start + $position, $name, in_array( $tag, self::LINK_TAGS, true ) );
				}
			}
		}
		return $names;
	}

	/**
	 * Every word that could be a class name behind a tag that read() does not know. Tags with free text do not count.
	 *
	 * @param array<Token> $tokens The file's tokens.
	 * @return list<array{int, string}> Byte position and word.
	 */
	public static function unread( array $tokens ): array {
		$known = array( 'method', ...self::LINK_TAGS, ...self::TEMPLATE_TAGS, ...self::TYPE_TAGS, ...self::TEXT_TAGS );
		$words = array();
		foreach ( self::tags( $tokens ) as [ $start, $tag, $body ] ) {
			preg_match_all( '/(?<![\w\\\\$])' . self::NAME . '/', in_array( $tag, $known, true ) ? '' : $body, $found, PREG_OFFSET_CAPTURE );
			foreach ( $found[0] as [ $word, $position ] ) {
				$words[] = array( $start + $position, $word );
			}
		}
		return $words;
	}

	/**
	 * The tags of a file's doc comments, without `phpstan-` and `psalm-`.
	 *
	 * @param array<Token> $tokens The file's tokens.
	 * @return list<array{int, string, string}> Byte position of the text after the tag, the tag, and that text up to the end of the line.
	 */
	private static function tags( array $tokens ): array {
		$tags = array();
		foreach ( $tokens as $token ) {
			if ( T_DOC_COMMENT === $token->id ) {
				preg_match_all( '/@(?:phpstan-|psalm-)?([A-Za-z][\w-]*)[^\S\n]*(.*)/', $token->text, $found, PREG_SET_ORDER | PREG_OFFSET_CAPTURE );
				foreach ( $found as [ , $tag, $body ] ) {
					$tags[] = array( $token->pos + $body[1], $tag[0], $body[0] );
				}
			}
		}
		return $tags;
	}

	/**
	 * Names in the types of `T of Foo = Bar`: what T must be, and what it is when nobody says. Tools also read `as` and `super`.
	 *
	 * @param string $body Text after the tag.
	 * @return array<int, string> Names keyed by position.
	 */
	private static function in_template( string $body ): array {
		$names    = array();
		$position = 1 === preg_match( '/^\w+/', $body, $template ) ? strlen( $template[0] ) : 0;
		while ( 1 === preg_match( '/\G\s*(?:\b(?:of|as|super)\s|=)\s*/', $body, $sign, 0, $position ) ) {
			$position += strlen( $sign[0] );
			$length    = self::type_length( substr( $body, $position ) );
			foreach ( self::in_type( substr( $body, $position, $length ) ) as $offset => $name ) {
				$names[ $position + $offset ] = $name;
			}
			$position += $length;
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
