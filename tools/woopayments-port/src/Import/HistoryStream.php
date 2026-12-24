<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Import;

use Automattic\WooCommerce\WooPaymentsPort\Stopped;

/**
 * Edits a `git fast-export` stream: moves the paths and rewrites the messages. Everything else, contents included, passes
 * through as it is.
 */
final class HistoryStream {

	/**
	 * Takes the two changes to make.
	 *
	 * @param array<string, string>            $paths   Core path keyed by extension path. A path that is not here is left out.
	 * @param callable(string, string): string $message Gets a commit's message and id, returns the new message.
	 */
	public function __construct( private readonly array $paths, private $message ) {
	}

	/**
	 * Edits the stream.
	 *
	 * @param string $stream Output of `git fast-export --no-data --show-original-ids`.
	 * @param string $ref    Name of the ref to write instead of the exported one.
	 */
	public function edit( string $stream, string $ref ): string {
		$result   = '';
		$commit   = '';
		$position = 0;
		$length   = strlen( $stream );
		while ( $position < $length ) {
			$end      = strpos( $stream, "\n", $position );
			$end      = false === $end ? $length : $end;
			$line     = substr( $stream, $position, $end - $position );
			$position = $end + 1;
			$word     = explode( ' ', $line, 2 )[0];
			if ( 'commit' === $word || 'reset' === $word ) {
				$line = "$word $ref";
			} elseif ( 'original-oid' === $word ) {
				$commit = substr( $line, 13 );
			} elseif ( 'data' === $word ) {
				$size      = (int) substr( $line, 5 );
				$message   = ( $this->message )( substr( $stream, $position, $size ), $commit );
				$position += $size;
				$line      = 'data ' . strlen( $message ) . "\n" . $message;
			} elseif ( 'M' === $word || 'D' === $word ) {
				[ $change, $path ] = 'D' === $word ? array( 'D', substr( $line, 2 ) ) : array( implode( ' ', array_slice( explode( ' ', $line, 4 ), 0, 3 ) ), explode( ' ', $line, 4 )[3] );
				$path              = '"' === $path[0] ? stripcslashes( substr( $path, 1, -1 ) ) : $path;
				if ( ! isset( $this->paths[ $path ] ) ) {
					continue;
				}
				$line = "$change {$this->paths[ $path ]}";
			} elseif ( ! in_array( $word, array( '', 'mark', 'author', 'committer', 'encoding', 'from', 'merge', 'feature', 'done' ), true ) ) {
				throw new Stopped( "git fast-export wrote a line this tool does not know: $line" );
			}
			$result .= "$line\n";
		}
		return $result;
	}
}
