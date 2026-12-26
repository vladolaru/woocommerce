<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort;

/**
 * Typed access to one file of the config folder. The file must have the form in Schema.
 */
final class Config {

	/**
	 * Holds the values.
	 *
	 * @param array<mixed> $values The decoded values.
	 * @param string       $name   Where they come from, for messages.
	 */
	private function __construct( private readonly array $values, private readonly string $name ) {
	}

	/**
	 * Reads a configuration file.
	 *
	 * @param string $file Path of the file.
	 */
	public static function read( string $file ): self {
		$values = Json::read( $file );
		Schema::check( basename( $file ), $values );
		return new self( $values, basename( $file ) );
	}

	/**
	 * Takes values from elsewhere. Only the types are checked, each when it is read.
	 *
	 * @param array<mixed> $values The values.
	 * @param string       $name   Where they come from, for messages.
	 */
	public static function of( array $values, string $name ): self {
		return new self( $values, $name );
	}

	/**
	 * Reads a file that holds a list of rows.
	 *
	 * @param string $file Path of the file.
	 * @return list<self>
	 */
	public static function read_rows( string $file ): array {
		$rows = Json::read( $file );
		Schema::check( basename( $file ), $rows );
		return ( new self( array( 'rows' => $rows ), basename( $file ) ) )->rows( 'rows' );
	}

	/**
	 * A text value.
	 *
	 * @param string $key Name of the value.
	 */
	public function text( string $key ): string {
		$value = $this->values[ $key ] ?? null;
		return is_string( $value ) ? $value : throw new Stopped( "$this->name: \"$key\" must be a text." );
	}

	/**
	 * Whether a value is there and is this text.
	 *
	 * @param string $key  Name of a value that can be missing.
	 * @param string $text The text.
	 */
	public function is( string $key, string $text ): bool {
		return ( $this->values[ $key ] ?? null ) === $text;
	}

	/**
	 * A whole number.
	 *
	 * @param string $key Name of the value.
	 */
	public function number( string $key ): int {
		$value = $this->values[ $key ] ?? null;
		return is_int( $value ) ? $value : throw new Stopped( "$this->name: \"$key\" must be a number." );
	}

	/**
	 * A yes or no value.
	 *
	 * @param string $key Name of the value.
	 */
	public function flag( string $key ): bool {
		$value = $this->values[ $key ] ?? null;
		return is_bool( $value ) ? $value : throw new Stopped( "$this->name: \"$key\" must be true or false." );
	}

	/**
	 * A list of texts.
	 *
	 * @param string $key Name of the value.
	 * @return list<string>
	 */
	public function texts( string $key ): array {
		return array_values( $this->map( $key ) );
	}

	/**
	 * Texts keyed by text.
	 *
	 * @param string $key Name of the value.
	 * @return array<string, string>
	 */
	public function map( string $key ): array {
		$map = array();
		foreach ( $this->entries( $key ) as $name => $value ) {
			if ( ! is_string( $value ) ) {
				throw new Stopped( "$this->name: every item of \"$key\" must be a text." );
			}
			$map[ (string) $name ] = $value;
		}
		return $map;
	}

	/**
	 * A list of rows, each with its own keys.
	 *
	 * @param string $key Name of the value.
	 * @return list<self>
	 */
	public function rows( string $key ): array {
		$rows = array();
		foreach ( $this->entries( $key ) as $number => $row ) {
			if ( ! is_array( $row ) ) {
				throw new Stopped( "$this->name: every item of \"$key\" must be an object." );
			}
			$rows[] = new self( $row, "$this->name, \"$key\" row $number" );
		}
		return $rows;
	}

	/**
	 * A value that must be a list or an object.
	 *
	 * @param string $key Name of the value.
	 * @return array<mixed>
	 */
	private function entries( string $key ): array {
		$value = $this->values[ $key ] ?? null;
		return is_array( $value ) ? $value : throw new Stopped( "$this->name: \"$key\" must be a list or an object." );
	}
}
