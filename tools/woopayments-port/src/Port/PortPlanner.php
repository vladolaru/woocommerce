<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Port;

use Automattic\WooCommerce\WooPaymentsPort\Git\Trailers;
use Automattic\WooCommerce\WooPaymentsPort\Names\NameTable;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\RemovedCode;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;
use Automattic\WooCommerce\WooPaymentsPort\Trees\StoredTree;

/**
 * Works out a port: rewrites the extension before and after the change, and applies the difference to core.
 *
 * All of it happens in the workshop. The same extension commit on the same core commit always gives the same plan.
 */
final class PortPlanner {

	/**
	 * Takes the tool's parts.
	 *
	 * @param Toolkit $tool The tool's parts.
	 */
	public function __construct( private readonly Toolkit $tool ) {
	}

	/**
	 * Works out a port.
	 *
	 * @param SourceCommit $source The extension commit.
	 * @param string       $base   The core commit to apply it to.
	 * @param NameTable    $table  The names.
	 */
	public function plan( SourceCommit $source, string $base, NameTable $table ): PortPlan {
		$workshop = $this->tool->workshop;
		$layout   = $this->tool->layout;
		$skipped  = array_filter(
			array(
				'repository plumbing that core does not carry' => $source->paths( static fn( string $path ): bool => $layout->is_left_out( $path ) && ! $layout->is_manifest( $path ) ),
				'dependency manifests; decide whether core needs the same change' => $source->paths( $layout->is_manifest( ... ) ),
				'files the built-in has removed; decide whether it needs an equivalent change' => $source->paths( static fn( string $path ): bool => ! $layout->is_left_out( $path ) && $layout->is_removed( $path ) ),
			)
		);
		$message  = $this->message( $source );
		$title    = (string) preg_replace( '~\s*\(https://redirect\.github\.com/\S+/pull/\d+\)\s*$~', '', explode( "\n", $message, 2 )[0] );
		$merged   = $workshop->is_merged( $source->commit );
		$before   = "$base^{tree}";
		if ( ! $source->paths( static fn( string $path ): bool => ! $layout->is_left_out( $path ) ) ) {
			return new PortPlan( $source, $base, (string) $workshop->git->id( $before ), $message, $title, $merged, array(), array( '', '' ), array(), array(), $skipped, array(), array(), array() );
		}

		$this->tool->trees->prepare( array( $source->before, $source->commit ), $table );
		$start = $this->tool->trees->get( $source->before, $table );
		// A class that had no name before the change belongs to an earlier change that is not ported. Its name is not this port's to give.
		$after = $this->tool->trees->get( $source->commit, $table->with( $start->proposed ) );
		$names = $after->proposed;
		$uses  = self::added( $start->uses_removed, $after->uses_removed, 'uses' );
		if ( $uses ) {
			throw new Stopped( "This change makes code that core carries use code that core has removed:\n\n" . RemovedCode::text( $uses ) . "\n" . RemovedCode::TODO );
		}
		$added = array();
		if ( $names ) {
			$added[ "{$this->tool->path}/data/name-table-pr-{$source->short_name()}.json" ] = NameTable::file( $this->tool->settings->text( 'namespace' ), "Classes that extension pull request {$source->short_name()} adds.", $names );
		}
		$rewritten = array( $this->without_removed( $start ), $this->without_removed( $after ) );
		if ( $rewritten[0] === $rewritten[1] ) {
			return new PortPlan( $source, $base, (string) $workshop->git->id( $before ), $message, $title, $merged, array(), $rewritten, array(), array(), $skipped, array(), array(), array() );
		}

		[ $tree, $conflicts ] = $this->apply( $base, $rewritten );
		$files                = $this->files( $before, $tree, $start, $after );
		[ $tree, $version ]   = $this->with_template_versions( $tree, $base, $files );
		$entry                = ChangelogEntry::make( $source, $title, $workshop, $this->tool->extension->flag( 'released_in_core' ) );
		if ( null !== $entry->path && $files ) {
			$added[ $entry->path ] = $entry->text;
		}
		return new PortPlan(
			$source,
			$base,
			$files ? $this->with_files( $tree, $added ) : $tree,
			$message,
			$title,
			$merged,
			$conflicts,
			$rewritten,
			$added,
			$files,
			$skipped,
			$names,
			array_values( array_filter( array( ...$this->notes( $source, $names, $start->proposed, $message ), $version, $entry->note ) ) ),
			self::added( $start->broken, $after->broken, 'why' )
		);
	}

	/**
	 * The places that a change adds: those whose file did not have the same problem before.
	 *
	 * @template T of array{file: string, line: int, code: string}
	 * @param list<T> $before The places before the change.
	 * @param list<T> $after  The places after it.
	 * @param string  $what   Name of the field that says what the problem is.
	 * @return list<T>
	 */
	private static function added( array $before, array $after, string $what ): array {
		$known = array_map( static fn( array $place ): array => array( $place['file'], $place[ $what ] ?? '' ), $before );
		return array_values( array_filter( $after, static fn( array $place ): bool => ! in_array( array( $place['file'], $place[ $what ] ?? '' ), $known, true ) ) );
	}

	/**
	 * Sets `@version` in each template that a port adds or changes to core's version, as core asks for its own templates. A
	 * theme's copy of an older version is then reported as outdated. The version is the one of the commit below the port, so
	 * `verify` finds the same.
	 *
	 * @param string                                                                                      $tree  Core after the change.
	 * @param string                                                                                      $base  The core commit it was applied to.
	 * @param list<array{change: string, core: string, core_before: string|null, extension: string|null}> $files The changed files.
	 * @return array{string, string} The tree, and what to tell a person.
	 */
	private function with_template_versions( string $tree, string $base, array $files ): array {
		$git       = $this->tool->workshop->git;
		$folder    = $this->tool->settings->text( 'core_templates' );
		$templates = array();
		foreach ( $files as $file ) {
			if ( 'deleted' !== $file['change'] && str_starts_with( $file['core'], $folder ) ) {
				$templates[ $file['core'] ] = (string) $git->show( $tree, $file['core'] );
			}
		}
		if ( ! $templates ) {
			return array( $tree, '' );
		}
		$source = $this->tool->settings->text( 'core_version_file' );
		if ( 1 !== preg_match( '/\$version = \'(\d+\.\d+\.\d+)/', (string) $git->show( $base, $source ), $found ) ) {
			throw new Stopped( "This change touches a template, and its @version must become WooCommerce's version. The tool cannot read that in $source." );
		}
		$texts = array_map( static fn( string $text ): string => (string) preg_replace( '/^( \* @version\s+)\S+/m', '${1}' . $found[1], $text, 1 ), $templates );
		return array( $this->with_files( $tree, $texts ), "The @version of these templates is now $found[1], WooCommerce's version below this port: " . implode( ', ', array_keys( $texts ) ) . '. If the port is merged into a later version, correct it.' );
	}

	/**
	 * A tree with files added to it.
	 *
	 * @param string                $tree  Tree to start from.
	 * @param array<string, string> $files File contents, keyed by core path.
	 */
	private function with_files( string $tree, array $files ): string {
		$ids = $this->tool->workshop->write_blobs( $files );
		return $this->tool->workshop->write_tree(
			array_map(
				static fn( string $id ): array => array(
					'mode' => '100644',
					'id'   => $id,
				),
				$ids
			),
			$tree
		);
	}

	/**
	 * A rewritten tree without the files the built-in has removed, so changes to them can neither conflict nor come back.
	 *
	 * @param StoredTree $stored The rewritten extension.
	 */
	private function without_removed( StoredTree $stored ): string {
		$removed = array_filter( $stored->paths, fn( string $path ): bool => $this->tool->layout->is_removed( $path ), ARRAY_FILTER_USE_KEY );
		return $removed ? $this->tool->workshop->write_tree( array_fill_keys( $removed, null ), $stored->tree ) : $stored->tree;
	}

	/**
	 * Applies the difference between two trees to a core commit: a three-way merge, as in `git cherry-pick`.
	 *
	 * @param string                $base      The core commit.
	 * @param array{string, string} $rewritten The trees before and after the change.
	 * @return array{string, array<string, string>} The resulting tree, and the kind of each conflict by path.
	 */
	private function apply( string $base, array $rewritten ): array {
		$result = $this->tool->workshop->git->attempt( array( 'merge-tree', '--write-tree', '-z', '--name-only', "--merge-base=$rewritten[0]", $base, $rewritten[1] ) );
		if ( $result->status > 1 ) {
			throw new Stopped( "git could not apply the change:\n$result->error" );
		}
		// Output: the tree, the paths in conflict, an empty item, then messages as: number of paths, the paths, kind, text.
		$items     = explode( "\0", $result->output );
		$tree      = (string) array_shift( $items );
		$conflicts = array();
		while ( $items && '' !== $items[0] ) {
			$conflicts[ (string) array_shift( $items ) ] = 'conflict';
		}
		array_shift( $items );
		while ( isset( $items[1] ) ) {
			$paths = array_splice( $items, 0, (int) array_shift( $items ) );
			$kind  = (string) array_shift( $items );
			array_shift( $items );
			foreach ( $paths as $path ) {
				if ( isset( $conflicts[ $path ] ) && 1 === preg_match( '/^CONFLICT \((.+)\)$/', $kind, $name ) ) {
					$conflicts[ $path ] = $name[1];
				}
			}
		}
		return array( $tree, $conflicts );
	}

	/**
	 * The files a port changes.
	 *
	 * @param string     $before Core before the port.
	 * @param string     $after  Core after it.
	 * @param StoredTree $start  The rewritten extension before the change.
	 * @param StoredTree $end    The rewritten extension after it.
	 * @return list<array{change: string, core: string, core_before: string|null, extension: string|null}>
	 */
	private function files( string $before, string $after, StoredTree $start, StoredTree $end ): array {
		$sources = array_flip( $end->paths ) + array_flip( $start->paths );
		$names   = array(
			'A' => 'added',
			'D' => 'deleted',
			'R' => 'renamed',
		);
		$items   = $this->tool->workshop->git->items( array( 'diff-tree', '-r', '-z', '-M', '--name-status', $before, $after ), "\0" );
		$files   = array();
		while ( $items ) {
			$status  = array_shift( $items )[0];
			$first   = (string) array_shift( $items );
			$path    = 'R' === $status ? (string) array_shift( $items ) : $first;
			$files[] = array(
				'change'      => $names[ $status ] ?? 'changed',
				'core'        => $path,
				'core_before' => 'R' === $status ? $first : null,
				'extension'   => $sources[ $path ] ?? null,
			);
		}
		return $files;
	}

	/**
	 * The commit message of a port: the extension's, with references rewritten and trailers added.
	 *
	 * @param SourceCommit $source The extension commit.
	 */
	private function message( SourceCommit $source ): string {
		$references = $this->tool->references();
		return Trailers::add(
			$references->rewrite( $source->message, $source->commit ),
			array(
				Trailers::PULL_REQUEST => null === $source->pull_request ? null : $references->pull_request_address( $source->pull_request ),
				Trailers::COMMIT       => $source->commit,
				Trailers::SINCE        => $source->is_branch ? $source->before : null,
				Trailers::TOOL         => $this->tool->version(),
			)
		);
	}

	/**
	 * What a person must look at, from plain facts only.
	 *
	 * @param SourceCommit                                                  $source  The extension commit.
	 * @param array<string, array{name: string, file: string, how: string}> $names   New name table rows.
	 * @param array<string, array{name: string, file: string, how: string}> $earlier Rows that an earlier change still has to bring.
	 * @param string                                                        $message The commit message.
	 * @return list<string>
	 */
	private function notes( SourceCommit $source, array $names, array $earlier, string $message ): array {
		$main_file = $this->tool->settings->text( 'main_file' );
		$guessed   = array_diff( $this->tool->references()->guessed( $message ), array( $source->pull_request ) );
		return array(
			$source->paths( static fn( string $path ): bool => $path === $main_file ) ? "The extension's main file ($main_file) changed. How the built-in starts is decided in core, so check by hand whether core needs the same change there." : '',
			$names ? 'New classes got names from the written rules. Review the new name table rows like code; a name cannot change later.' : '',
			$earlier ? 'These classes have no name yet, and this change does not add them: ' . implode( ', ', array_map( static fn( string $old, array $row ): string => "$old ({$row['file']})", array_keys( $earlier ), $earlier ) ) . '. They come from an earlier extension change that is not ported. Port that one first, or check that this change does not need them.' : '',
			$guessed ? 'The message names ' . implode( ', ', $guessed ) . ', which data/pull-numbers.json does not cover, so the kind of link was guessed. `pull-requests` updates the list.' : '',
		);
	}
}
