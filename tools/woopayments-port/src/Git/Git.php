<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Git;

use Automattic\WooCommerce\WooPaymentsPort\Stopped;

/**
 * Runs git in one repository. This is the only class that starts git, and it runs only the commands its owner lists.
 *
 * `push` is on no list, so nothing in this package can push.
 */
final class Git {

	/**
	 * Settings that decide how git merges, searches and prints, fixed here so a developer's own settings cannot change a
	 * result. The hooks path turns off the hooks in a folder: a hook could reformat code that has to stay as the tool made it.
	 * Attributes could give a file another way to merge, and rerere could resolve a conflict before a person sees it.
	 */
	private const SETTINGS = array(
		'core.attributesFile=/dev/null',
		'core.fsmonitor=false',
		'core.quotePath=false',
		'core.autocrlf=false',
		'core.safecrlf=false',
		'core.hooksPath=/dev/null',
		'diff.algorithm=default',
		'diff.renames=true',
		'diff.renameLimit=100000',
		'grep.patternType=basic',
		'log.showSignature=false',
		'merge.renames=true',
		'merge.renormalize=false',
		'merge.renameLimit=100000',
		'merge.directoryRenames=true',
		'merge.conflictStyle=merge',
		'rerere.enabled=false',
		'rerere.autoUpdate=false',
		'gc.auto=0',
	);

	/** The only variables with a name in GIT_ that git gets from outside. Others, such as GIT_DIR, could point it to another repository. */
	private const VARIABLES = '/^GIT_(?:AUTHOR_\w+|COMMITTER_\w+|CONFIG_GLOBAL|CONFIG_SYSTEM|CONFIG_NOSYSTEM|SSH|SSH_COMMAND|ASKPASS|TERMINAL_PROMPT)$/D';

	/**
	 * Ties the runner to a repository.
	 *
	 * @param string                $directory   The repository or checkout.
	 * @param list<string>          $allowed     The git commands that may run here.
	 * @param array<string, string> $environment Extra environment variables.
	 * @param list<string>          $settings    More git settings, each as `name=value`.
	 */
	public function __construct(
		public readonly string $directory,
		private readonly array $allowed,
		private readonly array $environment = array(),
		private readonly array $settings = array(),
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
		$result = $this->attempt( $arguments, $input, $environment );
		if ( 0 !== $result->status ) {
			throw new Stopped( 'git ' . implode( ' ', $arguments ) . " failed in $this->directory:\n" . trim( $result->error . "\n" . $result->output ) );
		}
		return $result->output;
	}

	/**
	 * Runs a git command whose failure is an expected answer.
	 *
	 * @param list<string>          $arguments   The git command and its arguments.
	 * @param string                $input       Standard input.
	 * @param array<string, string> $environment Extra environment variables for this call.
	 */
	public function attempt( array $arguments, string $input = '', array $environment = array() ): GitResult {
		if ( ! in_array( $arguments[0] ?? '', $this->allowed, true ) ) {
			throw new Stopped( 'This tool never runs "git ' . ( $arguments[0] ?? '' ) . "\" in $this->directory." );
		}
		$command = array( 'git', '-C', $this->directory );
		foreach ( array( ...self::SETTINGS, ...$this->settings ) as $setting ) {
			array_push( $command, '-c', $setting );
		}
		// Files instead of pipes: git can read and write at the same time without either side blocking.
		$streams = array( tmpfile(), tmpfile(), tmpfile() );
		if ( in_array( false, $streams, true ) ) {
			throw new Stopped( 'Cannot create a temporary file.' );
		}
		fwrite( $streams[0], $input );
		rewind( $streams[0] );
		$variables = $environment + $this->environment + array(
			'LC_ALL'             => 'C',
			'GIT_ATTR_NOSYSTEM'  => '1',
			'GIT_OPTIONAL_LOCKS' => '0',
		) + array_filter( getenv(), static fn( string $name ): bool => ! str_starts_with( $name, 'GIT_' ) || 1 === preg_match( self::VARIABLES, $name ), ARRAY_FILTER_USE_KEY );
		$process   = proc_open( array_merge( $command, $arguments ), $streams, $pipes, null, $variables );
		if ( false === $process ) {
			throw new Stopped( 'Cannot start git. Is it installed?' );
		}
		$status = proc_close( $process );
		$read   = array();
		foreach ( array( $streams[1], $streams[2] ) as $stream ) {
			rewind( $stream );
			$read[] = (string) stream_get_contents( $stream );
		}
		return new GitResult( $status, $read[0], $read[1] );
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
		$result = $this->attempt( array( 'rev-parse', '--quiet', '--verify', $name ) );
		return 0 === $result->status ? trim( $result->output ) : null;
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
	 * The content of one file in a commit or tree, or null when it is not there.
	 *
	 * @param string $tree A commit or tree.
	 * @param string $path Path in the tree.
	 */
	public function show( string $tree, string $path ): ?string {
		$result = $this->attempt( array( 'cat-file', 'blob', "$tree:$path" ) );
		return 0 === $result->status ? $result->output : null;
	}
}
