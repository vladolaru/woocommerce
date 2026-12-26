<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Cli;

use Automattic\WooCommerce\WooPaymentsPort\ExitCode;
use Automattic\WooCommerce\WooPaymentsPort\Import\ImportCommand;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * Finds the command, runs it, prints its result and returns the exit code.
 */
final class Application {

	/** The commands, in the order of the help. */
	public const COMMANDS = array(
		'doctor'        => Commands\Doctor::class,
		'port'          => Commands\Port::class,
		'list'          => Commands\ListPorts::class,
		'verify'        => Commands\Verify::class,
		'explain'       => Commands\Explain::class,
		'rewrite'       => Commands\Rewrite::class,
		'import'        => ImportCommand::class, // Import only.
		'pull-requests' => Commands\PullRequests::class,
	);

	/** Options every command has. */
	private const COMMON = array(
		'extension=' => 'Folder of your clone of the extension. Default: WOOPAYMENTS_PORT_EXTENSION, or ../woocommerce-payments.',
		'json'       => 'Print the result as JSON.',
		'help'       => 'Show this help.',
	);

	/**
	 * Takes the tooling folder.
	 *
	 * @param string $folder The tooling folder.
	 */
	public function __construct( private readonly string $folder ) {
	}

	/**
	 * Runs a command.
	 *
	 * @param list<string> $words The words on the command line.
	 * @return int The exit code.
	 */
	public function run( array $words ): int {
		$name = array_shift( $words );
		if ( null === $name || in_array( $name, array( 'help', '--help', '-h' ), true ) ) {
			fwrite( STDOUT, self::overview() );
			return ExitCode::OK;
		}
		$class = self::COMMANDS[ $name ] ?? null;
		if ( null === $class ) {
			fwrite( STDERR, "There is no command $name.\n\n" . self::overview() );
			return ExitCode::USAGE;
		}
		try {
			$input = Input::parse( $words, array_keys( $class::OPTIONS + self::COMMON ) );
			if ( $input->has( 'help' ) ) {
				fwrite( STDOUT, self::help( $class ) );
				return ExitCode::OK;
			}
			$result = ( new $class() )->run( $input, new Toolkit( $this->folder, $input->value( 'extension' ) ) );
		} catch ( UsageError $e ) {
			fwrite( STDERR, $e->getMessage() . "\n\n" . self::help( $class ) );
			return ExitCode::USAGE;
		} catch ( Stopped $e ) {
			fwrite( STDERR, 'Stopped: ' . self::visible( $e->getMessage() ) . "\n" );
			return ExitCode::STOPPED;
		}
		if ( $input->has( 'json' ) ) {
			fwrite( STDOUT, json_encode( $result->facts, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR ) . "\n" );
		} else {
			fwrite( STDOUT, self::visible( $input->has( 'markdown' ) ? (string) $result->markdown : $result->text ) );
		}
		return $result->status;
	}

	/**
	 * A text with every character spelled out that could hide something on the reader's screen: control characters, and the
	 * ones that change the direction of the text.
	 *
	 * @param string $text The text.
	 */
	private static function visible( string $text ): string {
		return (string) preg_replace_callback( '/[\x00-\x08\x0b-\x1f\x7f]|\xe2\x80[\xaa-\xae]|\xe2\x81[\xa6-\xa9]/', static fn( array $found ): string => '\x' . implode( '\x', str_split( bin2hex( $found[0] ), 2 ) ), $text );
	}

	/**
	 * The list of commands.
	 */
	private static function overview(): string {
		$text = "Moves changes of the WooPayments extension into WooCommerce core. It never pushes and never opens a pull request.\n\n";
		foreach ( self::COMMANDS as $name => $class ) {
			$text .= sprintf( "  %-14s %s\n", $name, $class::SUMMARY );
		}
		return $text . "\ntools/woopayments-port/bin/woopayments-port <command> --help shows a command's options. README.md says how to use them.\n";
	}

	/**
	 * The help of one command.
	 *
	 * @param class-string<Command> $command The command.
	 */
	private static function help( string $command ): string {
		$text = $command::SUMMARY . "\n\nUsage: tools/woopayments-port/bin/woopayments-port " . str_replace( "\n", "\n       tools/woopayments-port/bin/woopayments-port ", $command::USAGE ) . "\n\n";
		foreach ( $command::OPTIONS + self::COMMON as $name => $meaning ) {
			$text .= sprintf( "  --%-20s %s\n", str_replace( '=', ' <value>', $name ), $meaning );
		}
		return $text;
	}
}
