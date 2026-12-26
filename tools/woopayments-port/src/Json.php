<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort;

/**
 * Reads the package's JSON files.
 */
final class Json {

	/**
	 * Decodes a JSON object.
	 *
	 * @param string $json JSON text.
	 * @param string $name What the text is, for the error message.
	 * @return array<mixed>
	 */
	public static function decode( string $json, string $name ): array {
		try {
			$data = json_decode( $json, true, 64, JSON_THROW_ON_ERROR );
		} catch ( \JsonException $e ) {
			throw new Stopped( "$name is not valid JSON: " . $e->getMessage() );
		}
		if ( ! is_array( $data ) ) {
			throw new Stopped( "$name does not hold a JSON object." );
		}
		// PHP keeps the last of two equal keys and says nothing about the first.
		if ( false === preg_match_all( '/"(?:[^"\\\\]|\\\\.)*+"\s*(:?)/', $json, $found ) || count( array_filter( $found[1] ) ) !== self::keys( json_decode( $json, false, 64 ) ) ) {
			throw new Stopped( "$name has the same key twice in one object, and only the last one would count." );
		}
		return $data;
	}

	/**
	 * How many keys the objects in some data have, all together.
	 *
	 * @param mixed $data Decoded JSON with objects as objects.
	 */
	private static function keys( mixed $data ): int {
		$inner = is_object( $data ) || is_array( $data ) ? (array) $data : array();
		return array_sum( array_map( self::keys( ... ), $inner ) ) + ( is_object( $data ) ? count( $inner ) : 0 );
	}

	/**
	 * Reads a JSON file.
	 *
	 * @param string $file Path of the file.
	 * @return array<mixed>
	 */
	public static function read( string $file ): array {
		if ( ! is_file( $file ) ) {
			throw new Stopped( "$file is missing. The tooling folder is not complete." );
		}
		return self::decode( (string) file_get_contents( $file ), $file );
	}
}
