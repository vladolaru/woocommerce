<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Git;

use Automattic\WooCommerce\WooPaymentsPort\Files;

/**
 * Writes git objects: files, trees and commits. No branch, no index and no file of the checkout changes, so nobody sees them
 * until a command such as `git cherry-pick` uses them. Git deletes the ones that nothing uses after some weeks.
 */
final class Objects {

	/** The git commands this needs. */
	public const COMMANDS = array( 'cat-file', 'commit-tree', 'hash-object', 'update-index', 'write-tree' );

	/**
	 * Takes the repository.
	 *
	 * @param Git $git The repository to write to.
	 */
	public function __construct( private readonly Git $git ) {
	}

	/**
	 * Writes files.
	 *
	 * @param array<string, string> $contents File contents, keyed by any name.
	 * @return array<string, string> Blob ids under the same names.
	 */
	public function write( array $contents ): array {
		$folder = sys_get_temp_dir() . '/woopayments-port-' . bin2hex( random_bytes( 6 ) );
		mkdir( $folder, 0700 );
		$files = array();
		try {
			foreach ( array_values( $contents ) as $number => $content ) {
				$files[] = "$folder/$number";
				Files::write( "$folder/$number", $content );
			}
			return $files ? array_combine( array_keys( $contents ), $this->git->items( array( 'hash-object', '-w', '--no-filters', '--stdin-paths' ), "\n", implode( "\n", $files ) . "\n" ) ) : array();
		} finally {
			array_map( 'unlink', array_filter( $files, 'is_file' ) );
			rmdir( $folder );
		}
	}

	/**
	 * Copies files from another repository, unless they are here already.
	 *
	 * @param Git          $from The other repository.
	 * @param list<string> $ids  Blob ids.
	 */
	public function copy( Git $from, array $ids ): void {
		$known = $ids ? $this->git->items( array( 'cat-file', '--batch-check=%(objectname)' ), "\n", implode( "\n", $ids ) . "\n" ) : array();
		// Git answers with the id for a file that is here, and with "<id> missing" for another one.
		$missing = array_values( array_diff( $ids, $known ) );
		$this->write( $missing ? $from->blobs( $missing ) : array() );
	}

	/**
	 * Writes a tree.
	 *
	 * @param array<string, array{mode: string, id: string}> $files All its files, keyed by path.
	 * @return string The tree id.
	 */
	public function tree( array $files ): string {
		$index = array( 'GIT_INDEX_FILE' => sys_get_temp_dir() . '/woopayments-port-' . bin2hex( random_bytes( 6 ) ) );
		$lines = '';
		foreach ( $files as $path => $file ) {
			$lines .= "{$file['mode']} {$file['id']}\t$path\0";
		}
		try {
			$this->git->run( array( 'update-index', '-z', '--index-info' ), $lines, $index );
			return trim( $this->git->run( array( 'write-tree' ), '', $index ) );
		} finally {
			is_file( $index['GIT_INDEX_FILE'] ) && unlink( $index['GIT_INDEX_FILE'] );
		}
	}

	/**
	 * The id that git gives a file. This writes nothing.
	 *
	 * @param string $content The file.
	 */
	public static function file_id( string $content ): string {
		return sha1( 'blob ' . strlen( $content ) . "\0$content" );
	}

	/**
	 * The id that git gives a tree, as tree() answers it. This writes nothing.
	 *
	 * @param array<int|string, array{mode: string, id: string}> $files All its files, keyed by path.
	 */
	public static function tree_id( array $files ): string {
		$entries = array();
		$folders = array();
		foreach ( $files as $path => $file ) {
			[ $name, $rest ] = explode( '/', (string) $path, 2 ) + array( 1 => null );
			if ( null === $rest ) {
				$entries[ $name ] = "{$file['mode']} $name\0" . hex2bin( $file['id'] );
			} else {
				$folders[ $name ][ $rest ] = $file;
			}
		}
		// Git sorts a folder as if its name ended with a slash.
		foreach ( $folders as $name => $below ) {
			$entries[ "$name/" ] = "40000 $name\0" . hex2bin( self::tree_id( $below ) );
		}
		ksort( $entries, SORT_STRING );
		$tree = implode( '', $entries );
		return sha1( 'tree ' . strlen( $tree ) . "\0$tree" );
	}

	/**
	 * Writes a commit.
	 *
	 * @param string                $tree    Its tree.
	 * @param string|null           $onto    Its parent, if it has one.
	 * @param string                $message Its message, kept as it is.
	 * @param array<string, string> $people  GIT_AUTHOR_* and GIT_COMMITTER_* variables. The engineer stands in for those that are missing.
	 * @return string The commit id.
	 */
	public function commit( string $tree, ?string $onto, string $message, array $people = array() ): string {
		return trim( $this->git->run( array( 'commit-tree', $tree, ...( null === $onto ? array() : array( '-p', $onto ) ) ), $message, $people ) );
	}
}
