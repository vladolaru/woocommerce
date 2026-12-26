<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Scripts;

use Automattic\WooCommerce\WooPaymentsPort\Config;
use Automattic\WooCommerce\WooPaymentsPort\Json;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\ScriptFile;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;

/**
 * Asks the TypeScript parser of core's workspace for the translation calls in a script. One Node process answers for all
 * files of a run. It starts with the first question, so commands that rewrite nothing do not need Node.
 */
final class ScriptParser {

	/**
	 * The process, and the pipes to it and from it.
	 *
	 * @var array{resource, resource, resource}|null
	 */
	private ?array $process = null;

	/**
	 * What the process says about the parser.
	 *
	 * @var string
	 */
	private string $version = '';

	/**
	 * Answers so far. Most scripts are the same in the next commit.
	 *
	 * @var array<string, Config>
	 */
	private array $answers = array();

	/**
	 * Which parser this is: the version of TypeScript, and a hash of its code.
	 */
	public function version(): string {
		$this->start();
		return $this->version;
	}

	/**
	 * What the parser finds in a script, with the keys that translation-calls.cjs describes.
	 *
	 * @param ScriptFile $file The script.
	 */
	public function read( ScriptFile $file ): Config {
		$key = pathinfo( $file->path, PATHINFO_EXTENSION ) . hash( 'sha256', $file->code );
		if ( ! isset( $this->answers[ $key ] ) ) {
			[ , $questions, $answers ] = $this->start();

			$name     = "The parser's answer about $file->path";
			$question = json_encode( $file ); // Its path and its code.
			fwrite( $questions, ( false === $question ? throw new Stopped( "$file->path is not UTF-8 text." ) : $question ) . "\n" );
			$answer = fgets( $answers );
			if ( false === $answer ) {
				throw new Stopped( "Node ended while it read $file->path. To see why, run: node " . __DIR__ . '/translation-calls.cjs' );
			}
			$this->answers[ $key ] = Config::of( Json::decode( $answer, $name ), $name );
		}
		return $this->answers[ $key ];
	}

	/**
	 * Starts the process, once.
	 *
	 * @return array{resource, resource, resource}
	 */
	private function start(): array {
		if ( $this->process ) {
			return $this->process;
		}
		$process = proc_open( array( 'node', __DIR__ . '/translation-calls.cjs' ), array( array( 'pipe', 'r' ), array( 'pipe', 'w' ), array( 'file', '/dev/null', 'w' ) ), $pipes );
		$hello   = is_resource( $process ) ? (string) fgets( $pipes[1] ) : '';
		if ( ! is_resource( $process ) || '' === $hello ) {
			throw new Stopped( 'The tool reads scripts with Node and the TypeScript that core\'s workspace installs, and one of them is not here. Run `pnpm install` in core\'s top folder.' );
		}
		$this->version = trim( $hello );
		$this->process = array( $process, $pipes[0], $pipes[1] );
		return $this->process;
	}
}
