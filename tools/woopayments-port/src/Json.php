<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort;

/**
 * Reads and writes the package's JSON files in one fixed format, so a rebuilt file is byte-identical.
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
		return $data;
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

	/**
	 * Encodes data with one space of indentation per level, the format of the name tables.
	 *
	 * @param array<mixed> $data Data to encode.
	 */
	public static function encode( array $data ): string {
		$json = json_encode( $data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR );
		return (string) preg_replace_callback( '/^ +/m', static fn( array $m ): string => str_repeat( ' ', intdiv( strlen( $m[0] ), 4 ) ), $json );
	}
}
