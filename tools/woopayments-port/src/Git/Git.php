<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Git;

use Automattic\WooCommerce\WooPaymentsPort\Files;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;

/**
 * Runs git in one repository. This is the only class that starts git, and it runs only the commands its owner lists.
 *
 * The engineer's own git settings and hooks count, as for any git command they type. So what this package reads from git comes
 * from commands and options whose output no setting changes.
 */
final class Git {

	/** The only variables with a name in GIT_ that git gets from outside. Others, such as GIT_DIR, could point it to another repository. */
	private const VARIABLES = '/^GIT_(?:AUTHOR_\w+|COMMITTER_\w+|CONFIG_GLOBAL|CONFIG_SYSTEM|CONFIG_NOSYSTEM)$/D';

	/**
	 * Ties the runner to a repository.
	 *
	 * @param string                $directory   The repository or checkout.
	 * @param list<string>          $allowed     The git commands that may run here.
	 * @param array<string, string> $environment Extra environment variables.
	 */
	public function __construct(
		public readonly string $directory,
		private readonly array $allowed,
		private readonly array $environment = array(),
	) {
	}

	/**
	 * Runs a git command and returns its output. A failure stops the tool with git's own message.
	 *
	 * @param list<string>          $arguments   The git command and its arguments.
	 * @param string                $input       Standard input.
	 * @param array<string, string> $environment Extra environment variables for this call.
	 */
	public function run( array $arguments, string $input = '', array $environment = array() ): string {
		return $this->attempt( $arguments, array( 0 ), $input, $environment )[1];
	}

	/**
	 * Runs a git command whose exit status is an answer. The caller says which ones are, and reads the one it gets. Any other
	 * status stops the tool with git's own message, so a failure is never taken for a "no".
	 *
	 * @param list<string>          $arguments   The git command and its arguments.
	 * @param list<int>             $answers     The exit statuses that are an answer.
	 * @param string                $input       Standard input.
	 * @param array<string, string> $environment Extra environment variables for this call.
	 * @return array{int, string, string} The exit status, the output, and what git says besides.
	 */
	public function attempt( array $arguments, array $answers, string $input = '', array $environment = array() ): array {
		if ( ! in_array( $arguments[0] ?? '', $this->allowed, true ) ) {
			throw new Stopped( 'This tool never runs "git ' . ( $arguments[0] ?? '' ) . "\" in $this->directory." );
		}
		// Files instead of pipes: git can read and write at the same time without either side blocking.
		$streams = array( tmpfile(), tmpfile(), tmpfile() );
		if ( in_array( false, $streams, true ) ) {
			throw new Stopped( 'Cannot create a temporary file.' );
		}
		Files::fill( $streams[0], $input, 'the input for git' );
		rewind( $streams[0] );
		$variables = $environment + $this->environment + array(
			'GIT_LITERAL_PATHSPECS' => '1',
			'GIT_OPTIONAL_LOCKS'    => '0',
		) + array_filter( getenv(), static fn( string $name ): bool => ! str_starts_with( $name, 'GIT_' ) || 1 === preg_match( self::VARIABLES, $name ), ARRAY_FILTER_USE_KEY );
		$process   = proc_open( array( 'git', '-C', $this->directory, ...$arguments ), $streams, $pipes, null, $variables );
		if ( false === $process ) {
			throw new Stopped( 'Cannot start git. Is it installed?' );
		}
		$status = proc_close( $process );
		$read   = array();
		foreach ( array( $streams[1], $streams[2] ) as $stream ) {
			rewind( $stream );
			$read[] = (string) stream_get_contents( $stream );
		}
		if ( ! in_array( $status, $answers, true ) ) {
			throw new Stopped( 'git ' . implode( ' ', $arguments ) . " failed in $this->directory:\n" . trim( "$read[1]\n$read[0]" ) );
		}
		return array( $status, $read[0], $read[1] );
	}

	/**
	 * Runs a git command and returns its output as a list, split on the separator, without empty items.
	 *
	 * @param list<string>          $arguments   The git command and its arguments.
	 * @param non-empty-string      $separator   What separates the items; "\0" for commands run with -z.
	 * @param string                $input       Standard input.
	 * @param array<string, string> $environment Extra environment variables for this call.
	 * @return list<string>
	 */
	public function items( array $arguments, string $separator = "\n", string $input = '', array $environment = array() ): array {
		return array_values( array_filter( explode( $separator, $this->run( $arguments, $input, $environment ) ), static fn( string $item ): bool => '' !== $item ) );
	}

	/**
	 * The full id of a commit, tree or blob, or null when this repository does not have it.
	 *
	 * @param string $name A git revision, for example `HEAD` or `origin/trunk^{tree}`.
	 */
	public function id( string $name ): ?string {
		[ $status, $id ] = $this->attempt( array( 'rev-parse', '--quiet', '--verify', $name ), array( 0, 1 ) );
		return 0 === $status ? trim( $id ) : null;
	}

	/**
	 * The files of a tree.
	 *
	 * @param string       $tree  A commit or tree.
	 * @param list<string> $under Limit the list to these paths.
	 * @return array<string, array{mode: string, id: string}> Keyed by path.
	 */
	public function files( string $tree, array $under = array() ): array {
		$files = array();
		foreach ( $this->items( array_merge( array( 'ls-tree', '-r', '-z', $tree, '--' ), $under ), "\0" ) as $entry ) {
			[ $meta, $path ] = explode( "\t", $entry, 2 );
			[ $mode, , $id ] = explode( ' ', $meta );
			$files[ $path ]  = array(
				'mode' => $mode,
				'id'   => $id,
			);
		}
		return $files;
	}

	/**
	 * What happened to each path between two trees: A, M, D or T. A renamed file is two paths.
	 *
	 * @param string $one   A commit or tree.
	 * @param string $other Another one.
	 * @return array<int|string, string> Keyed by path.
	 */
	public function changes( string $one, string $other ): array {
		return array_column( array_chunk( $this->items( array( 'diff-tree', '-r', '-z', '--name-status', '--no-renames', $one, $other ), "\0" ), 2 ), 0, 1 );
	}

	/**
	 * The contents of blobs, read by one git process.
	 *
	 * @param list<string> $ids Blob ids.
	 * @return array<string, string> Keyed by blob id.
	 */
	public function blobs( array $ids ): array {
		$output   = $this->run( array( 'cat-file', '--batch' ), implode( "\n", $ids ) . "\n" );
		$contents = array();
		$position = 0;
		foreach ( $ids as $id ) {
			$end    = (int) strpos( $output, "\n", $position );
			$header = explode( ' ', substr( $output, $position, $end - $position ) );
			if ( 3 !== count( $header ) ) {
				throw new Stopped( "$this->directory does not have the object $id." );
			}
			$contents[ $id ] = substr( $output, $end + 1, (int) $header[2] );
			$position        = $end + 1 + (int) $header[2] + 1;
		}
		return $contents;
	}

	/**
	 * The messages of the commits that `git log` finds, newest first.
	 *
	 * @param string ...$arguments What to look for.
	 * @return array<string, string> Keyed by commit.
	 */
	public function messages( string ...$arguments ): array {
		$messages = array();
		foreach ( $this->items( array( 'log', '-z', '--no-show-signature', '--encoding=UTF-8', '--format=%H%n%B', ...array_values( $arguments ) ), "\0" ) as $entry ) {
			[ $commit, $message ] = explode( "\n", $entry, 2 ) + array( 1 => '' );
			$messages[ $commit ]  = $message;
		}
		return $messages;
	}

	/**
	 * The version of git that runs here.
	 */
	public static function version(): string {
		return 1 === preg_match( '/\d+(?:\.\d+)+/', (string) shell_exec( 'git --version' ), $found ) ? $found[0] : '0';
	}

	/**
	 * The content of one file in a commit or tree, or null when it is not there.
	 *
	 * @param string $tree A commit or tree.
	 * @param string $path Path in the tree.
	 */
	public function show( string $tree, string $path ): ?string {
		$id = $this->files( $tree, array( $path ) )[ $path ]['id'] ?? null;
		return null === $id ? null : $this->blobs( array( $id ) )[ $id ];
	}
}
