<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Git;

use Automattic\WooCommerce\WooPaymentsPort\Stopped;

/**
 * A private bare repository, outside the core checkout, where all the work happens.
 *
 * It borrows the checkout's objects (git alternates), so it can read every core commit without copying it, and it
 * holds the fetched extension. The one thing that cannot be made again is the note about a port that waits for
 * `port --continue`; without one, deleting the folder only costs the next run some time.
 */
final class Workshop {

	/** The extension's main branch, as last fetched. */
	public const EXTENSION = 'refs/extension/main';

	private const ALLOWED = array(
		'apply', // Import only.
		'cat-file',
		'commit-tree',
		'diff',
		'diff-tree',
		'fast-export', // Import only.
		'fast-import', // Import only.
		'fetch',
		'hash-object',
		'init',
		'log',
		'ls-tree',
		'merge-base',
		'merge-tree',
		'read-tree',
		'rev-list',
		'rev-parse',
		'update-index',
		'update-ref',
		'write-tree',
	);

	/**
	 * Git access to the workshop. A developer's own git settings are not read here.
	 *
	 * @var Git
	 */
	public readonly Git $git;

	/**
	 * Opens the workshop, creating it on first use.
	 *
	 * @param string $folder  Where the workshop lives.
	 * @param string $objects The core checkout's object folder.
	 */
	public function __construct( public readonly string $folder, string $objects ) {
		if ( ! is_dir( $folder ) && ! mkdir( $folder, 0777, true ) ) {
			throw new Stopped( "Cannot create the work folder $folder." );
		}
		$this->git = new Git(
			$folder,
			self::ALLOWED,
			array(
				'GIT_DIR'             => $folder,
				'GIT_CONFIG_GLOBAL'   => '/dev/null',
				'GIT_CONFIG_NOSYSTEM' => '1',
			)
		);
		if ( ! is_file( "$folder/HEAD" ) ) {
			$this->git->run( array( 'init', '--quiet', '--bare' ) );
		}
		file_put_contents( "$folder/objects/info/alternates", $objects . "\n" );
	}

	/**
	 * The folder a checkout's workshop has by default: one per checkout, in the user's cache folder.
	 *
	 * @param string $checkout Path of the core checkout.
	 */
	public static function default_folder( string $checkout ): string {
		$cache = getenv( 'WOOPAYMENTS_PORT_WORKSHOP' );
		if ( false === $cache || '' === $cache ) {
			$home  = getenv( 'XDG_CACHE_HOME' );
			$cache = ( false !== $home && '' !== $home ? $home : getenv( 'HOME' ) . '/.cache' ) . '/woopayments-port';
		}
		if ( ! str_starts_with( $cache, '/' ) ) {
			throw new Stopped( "The work folder must be given as a full path, and WOOPAYMENTS_PORT_WORKSHOP or XDG_CACHE_HOME says $cache." );
		}
		return $cache . '/' . substr( hash( 'sha256', $checkout ), 0, 12 );
	}

	/**
	 * Reads the extension's main branch into the workshop.
	 *
	 * @param string $url    Address or local path of the extension's repository.
	 * @param string $branch Name of its main branch.
	 * @return string The commit the branch is at.
	 */
	public function fetch_extension( string $url, string $branch ): string {
		$this->git->run( array( 'fetch', '--quiet', '--no-tags', $url, '+refs/heads/' . $branch . ':' . self::EXTENSION ) );
		file_put_contents( "$this->folder/extension-source", $url );
		return $this->extension_head();
	}

	/**
	 * The address that the extension's main branch was last read from.
	 */
	public function extension_source(): string {
		return is_file( "$this->folder/extension-source" ) ? (string) file_get_contents( "$this->folder/extension-source" ) : 'an unknown address';
	}

	/**
	 * Reads one commit of the extension that is on no fetched branch, with its history.
	 *
	 * @param string $url    Address or local path of the extension's repository.
	 * @param string $commit Full commit id.
	 */
	public function fetch_commit( string $url, string $commit ): void {
		$this->git->run( array( 'fetch', '--quiet', '--no-tags', $url, "+$commit:refs/extension/$commit" ) );
	}

	/**
	 * The newest extension commit the workshop knows.
	 */
	public function extension_head(): string {
		return $this->git->id( self::EXTENSION ) ?? throw new Stopped( 'The extension has not been fetched yet. Run the command again without --offline.' );
	}

	/**
	 * Writes files as blobs.
	 *
	 * @param array<string, string> $contents File contents, keyed by any name.
	 * @return array<string, string> Blob ids under the same names.
	 */
	public function write_blobs( array $contents ): array {
		if ( ! $contents ) {
			return array();
		}
		$folder = "$this->folder/tmp-" . bin2hex( random_bytes( 6 ) );
		mkdir( $folder );
		$files = array();
		foreach ( array_values( $contents ) as $number => $content ) {
			$files[] = "$folder/$number";
			file_put_contents( "$folder/$number", $content );
		}
		$ids = $this->ids_of( $files, true );
		array_map( 'unlink', $files );
		rmdir( $folder );
		return array_combine( array_keys( $contents ), $ids );
	}

	/**
	 * The blob ids of files, exactly as they are on disk.
	 *
	 * @param list<string> $files   Full paths.
	 * @param bool         $written Whether to store the contents too.
	 * @return list<string>
	 */
	public function ids_of( array $files, bool $written = false ): array {
		return $this->git->items( array( 'hash-object', ...( $written ? array( '-w' ) : array() ), '--no-filters', '--stdin-paths' ), "\n", implode( "\n", $files ) . "\n" );
	}

	/**
	 * Writes a tree: the files given, on top of an existing tree when one is given.
	 *
	 * @param array<string, array{mode: string, id: string}|null> $files Files keyed by path; null removes a path.
	 * @param string|null                                         $onto  Tree to start from.
	 * @return string The tree id.
	 */
	public function write_tree( array $files, ?string $onto = null ): string {
		$index = array( 'GIT_INDEX_FILE' => "$this->folder/index-" . bin2hex( random_bytes( 6 ) ) );
		if ( null !== $onto ) {
			$this->git->run( array( 'read-tree', $onto ), '', $index );
		}
		$lines = '';
		foreach ( $files as $path => $file ) {
			$lines .= null === $file ? '0 ' . str_repeat( '0', 40 ) . "\t$path\0" : "{$file['mode']} {$file['id']}\t$path\0";
		}
		$this->git->run( array( 'update-index', '-z', '--index-info' ), $lines, $index );
		$tree = trim( $this->git->run( array( 'write-tree' ), '', $index ) );
		unlink( $index['GIT_INDEX_FILE'] );
		return $tree;
	}

	/**
	 * Whether a commit is on the extension's main branch, as last fetched.
	 *
	 * @param string $commit Extension commit.
	 */
	public function is_merged( string $commit ): bool {
		return 0 === $this->git->attempt( array( 'merge-base', '--is-ancestor', $commit, self::EXTENSION ) )->status;
	}

	/**
	 * Writes a commit object. No branch moves.
	 *
	 * @param string                $tree     The commit's tree.
	 * @param list<string>          $parents  Parent commits.
	 * @param string                $message  Commit message.
	 * @param array<string, string> $identity The GIT_AUTHOR_* and GIT_COMMITTER_* variables.
	 * @return string The commit id.
	 */
	public function write_commit( string $tree, array $parents, string $message, array $identity ): string {
		$arguments = array( 'commit-tree', $tree );
		foreach ( $parents as $parent ) {
			array_push( $arguments, '-p', $parent );
		}
		return trim( $this->git->run( $arguments, $message, $identity ) );
	}
}
