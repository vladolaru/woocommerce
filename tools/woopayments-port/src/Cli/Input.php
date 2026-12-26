<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Cli;

/**
 * The arguments of a command. An option is `--name`, or `--name value` when the command says it takes one.
 */
final class Input {

	/**
	 * Holds the arguments.
	 *
	 * @param list<string>               $arguments Arguments that are not options.
	 * @param array<string, string|true> $options   Options by name.
	 */
	private function __construct( public readonly array $arguments, private readonly array $options ) {
	}

	/**
	 * Reads the arguments. An option the command does not have is an error.
	 *
	 * @param list<string> $words The words after the command's name.
	 * @param list<string> $known Option names; one that takes a value ends in `=`.
	 */
	public static function parse( array $words, array $known ): self {
		$arguments = array();
		$options   = array();
		while ( $words ) {
			$word = array_shift( $words );
			if ( ! str_starts_with( $word, '--' ) ) {
				$arguments[] = $word;
				continue;
			}
			[ $name, $value ] = explode( '=', substr( $word, 2 ), 2 ) + array( 1 => null );
			if ( in_array( "$name=", $known, true ) ) {
				$options[ $name ] = $value ?? array_shift( $words ) ?? throw new UsageError( "--$name needs a value." );
			} elseif ( in_array( $name, $known, true ) && null === $value ) {
				$options[ $name ] = true;
			} else {
				throw new UsageError( "There is no option $word." );
			}
		}
		return new self( $arguments, $options );
	}

	/**
	 * Whether an option is given.
	 *
	 * @param string $name Its name.
	 */
	public function has( string $name ): bool {
		return isset( $this->options[ $name ] );
	}

	/**
	 * The value of an option, or null.
	 *
	 * @param string $name Its name.
	 */
	public function value( string $name ): ?string {
		$value = $this->options[ $name ] ?? null;
		return is_string( $value ) ? $value : null;
	}

	/**
	 * The only argument of a command.
	 *
	 * @param string $what What it is, for the error message.
	 */
	public function only_argument( string $what ): string {
		return 1 === count( $this->arguments ) ? $this->arguments[0] : throw new UsageError( "Give exactly one $what." );
	}
}
