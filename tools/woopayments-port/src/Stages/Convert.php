<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Stages;

use Automattic\WooCommerce\WooPaymentsPort\ConvertedTree;
use Automattic\WooCommerce\WooPaymentsPort\Git\Trailers;
use Automattic\WooCommerce\WooPaymentsPort\Names\NameTable;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\PhpName;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rules\TextDomains;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\ScriptFile;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * Converts the extension before and after a change. `port` applies the difference to core, and `verify` compares with it.
 */
final class Convert {

	/** The extension's slug as a text of its own, for PHP and for `git grep -E`. */
	public const SLUG = '[\'"`]' . TextDomains::OLD . '[\'"`]';

	/**
	 * Takes the tool's parts.
	 *
	 * @param Toolkit $tool The tool's parts.
	 */
	public function __construct( private readonly Toolkit $tool ) {
	}

	/**
	 * Converts a change. It stops at code that no rule covers, and at a class that gets no name.
	 *
	 * @param Change    $change  The extension's change.
	 * @param string    $base    The core commit that the change goes on top of.
	 * @param NameTable $names   The names.
	 * @param bool      $is_port Whether the change is ported now, and not reviewed: then the notes also say what to do next.
	 */
	public function run( Change $change, string $base, NameTable $names, bool $is_port ): ConvertResult {
		$skipped = $this->skipped( $change );
		if ( ! Change::is_for_core( $change->paths, $this->tool->layout ) ) {
			return new ConvertResult( 'nothing to port: this change does not touch any code that core carries', $skipped );
		}
		$converter = $this->tool->converter();
		$start     = $converter->convert( $change->before, $names, $this->tool->core->objects );
		// A class that had no name before the change belongs to an earlier change that is not ported. Its name is not this port's to give.
		$end    = $converter->convert( $change->commit, $names->with( $start->proposed ), $this->tool->core->objects );
		$before = $this->carried( $start );
		$after  = $this->carried( $end );
		if ( $before === $after ) {
			$record = "`list` only sees which files a change touches, so it keeps naming this one. To record that it is dealt with: git commit --allow-empty -m 'Nothing to port' -m '" . Trailers::COMMIT . ": $change->commit'";
			return new ConvertResult( 'nothing to port: the converted files are the same before and after this change', $skipped, notes: $change->is_merged ? array( $record ) : array() );
		}

		[ $before, $after, $version ] = $this->with_template_versions( $before, $after, $base );

		$entry = ChangelogEntry::make( $change, $this->tool->clone_of_the_extension()->git, $this->tool->extension->flag( 'released_in_core' ) );
		$after = $this->written( $entry->files + $this->name_rows( $change, $end ) ) + $after;
		$files = self::differences( $before, $after, array_flip( $end->paths ) + array_flip( $start->paths ) );
		$only  = array_flip( array_column( $files, 'core' ) );
		$added = $this->names( array_diff( $end->classes, $start->classes ), $names, $end->proposed );
		return new ConvertResult(
			StageResult::counted( count( $files ), 'file' ) . ( $added ? ', ' . StageResult::counted( count( $added ), 'new class name' ) : '' ),
			$skipped,
			$before,
			$after,
			$files,
			$added,
			array_map( fn( array $row ): string => self::full_name( $this->tool->settings->text( 'namespace' ), $row['name'] ), $start->proposed ),
			array_values( array_filter( array( ...$this->notes( $change, $start, $is_port ), $version, $this->slugs( array_intersect_key( $before, $only ), array_intersect_key( $after, $only ) ), $entry->note ) ) ),
			self::new_places( $start->broken, $end->broken )
		);
	}

	/**
	 * The changed files that core gets nothing of, keyed by the reason.
	 *
	 * @param Change $change The extension's change.
	 * @return array<string, list<string>>
	 */
	private function skipped( Change $change ): array {
		$layout = $this->tool->layout;
		return array_filter(
			array(
				'repository plumbing that core does not carry' => $change->paths( static fn( string $path ): bool => $layout->is_left_out( $path ) && ! $layout->is_manifest( $path ) ),
				'dependency manifests; decide whether core needs the same change' => $change->paths( $layout->is_manifest( ... ) ),
				'files the built-in has removed; decide whether it needs an equivalent change' => $change->paths( static fn( string $path ): bool => ! $layout->is_left_out( $path ) && $layout->is_removed( $path ) ),
			)
		);
	}

	/**
	 * The files of a converted commit that core carries.
	 *
	 * @param ConvertedTree $tree The converted commit.
	 * @return array<string, array{mode: string, id: string}> In the order of their paths.
	 */
	private function carried( ConvertedTree $tree ): array {
		$removed = array_filter( $tree->paths, fn( string $path ): bool => $this->tool->layout->is_removed( $path ), ARRAY_FILTER_USE_KEY );
		$files   = array_diff_key( $tree->files, array_flip( $removed ) );
		ksort( $files, SORT_STRING );
		return $files;
	}

	/**
	 * Sets `@version` in each template that the change adds or changes to core's version, as core asks for its own templates. A
	 * theme's copy of an older version is then reported as outdated. Before the change, the template gets the `@version` that core
	 * has there now, so the two lines never collide.
	 *
	 * @param array<string, array{mode: string, id: string}> $before The files before the change.
	 * @param array<string, array{mode: string, id: string}> $after  The files after it.
	 * @param string                                         $base   The core commit that the change goes on top of.
	 * @return array{array<string, array{mode: string, id: string}>, array<string, array{mode: string, id: string}>, string} Both, and what to tell a person.
	 */
	private function with_template_versions( array $before, array $after, string $base ): array {
		$git       = $this->tool->core->git;
		$folder    = $this->tool->settings->text( 'core_templates' );
		$templates = array_filter( $after, static fn( array $file, string $path ): bool => str_starts_with( $path, $folder ) && ( $before[ $path ] ?? null ) !== $file, ARRAY_FILTER_USE_BOTH );
		if ( ! $templates ) {
			return array( $before, $after, '' );
		}
		$source = $this->tool->settings->text( 'core_version_file' );
		if ( 1 !== preg_match( '/\$version = \'(\d+\.\d+\.\d+)/', (string) $git->show( $base, $source ), $version ) ) {
			throw new Stopped( "This change touches a template, and its @version must become WooCommerce's version. The tool cannot read that in $source." );
		}
		$line = '/^( \* @version\s+)(\S+)/m';
		$old  = array();
		$new  = array();
		foreach ( $templates as $path => $file ) {
			$new[ $path ] = (string) preg_replace( $line, '${1}' . $version[1], $git->blobs( array( $file['id'] ) )[ $file['id'] ], 1 );
			if ( isset( $before[ $path ] ) && 1 === preg_match( $line, (string) $git->show( $base, $path ), $now ) ) {
				$old[ $path ] = (string) preg_replace( $line, '${1}' . $now[2], $git->blobs( array( $before[ $path ]['id'] ) )[ $before[ $path ]['id'] ], 1 );
			}
		}
		$before = $this->written( $old ) + $before;
		$after  = $this->written( $new ) + $after;
		return array( $before, $after, "The @version of these templates is now $version[1], WooCommerce's version below this port: " . implode( ', ', array_keys( $templates ) ) . '. If the port is merged into a later version, correct it.' );
	}

	/**
	 * The lines that a change adds and that still have the extension's slug. The rules change it only in the translation calls
	 * they know, so this is where a call that they do not know shows.
	 *
	 * @param array<string, array{mode: string, id: string}> $before The changed files before the change.
	 * @param array<string, array{mode: string, id: string}> $after  The same after it.
	 * @return string What to tell a person, or nothing.
	 */
	private function slugs( array $before, array $after ): string {
		$core  = $this->tool->core;
		$found = array();
		$path  = '';
		$line  = 0;
		foreach ( explode( "\n", $core->git->run( array( 'diff-tree', '-r', '-p', '--unified=0', '--no-renames', '--no-ext-diff', '--no-textconv', $core->objects->tree( $before ), $core->objects->tree( $after ) ) ) ) as $text ) {
			if ( str_starts_with( $text, 'diff --git ' ) ) {
				$line = 0;
			} elseif ( 0 === $line && str_starts_with( $text, '+++ b/' ) ) {
				$path = substr( $text, 6 );
			} elseif ( 1 === preg_match( '/^@@ -\S+ \+(\d+)/', $text, $start ) ) {
				$line = (int) $start[1];
			} elseif ( str_starts_with( $text, '+' ) ) {
				if ( 1 === preg_match( '/' . self::SLUG . '/', $text ) ) {
					$found[] = "\n  $path:$line";
				}
				++$line;
			}
		}
		return ! $found ? '' : 'These added lines still say `' . TextDomains::OLD . '`. That is right for a slug and wrong for a text domain:' . implode( '', $found );
	}

	/**
	 * The file with the name table rows that the change needs, if it needs any.
	 *
	 * @param Change        $change The extension's change.
	 * @param ConvertedTree $end    The extension after it.
	 * @return array<string, string> Its text, keyed by core path.
	 */
	private function name_rows( Change $change, ConvertedTree $end ): array {
		$name = $change->short_name();
		return ! $end->proposed ? array() : array( "{$this->tool->path}/data/" . NameTable::file_of_a_port( $name ) => NameTable::file( $this->tool->settings->text( 'namespace' ), "Classes that extension pull request $name adds.", $end->proposed ) );
	}

	/**
	 * Writes plain files as git objects.
	 *
	 * @param array<string, string> $texts Their texts, keyed by path.
	 * @return array<string, array{mode: string, id: string}>
	 */
	private function written( array $texts ): array {
		return array_map(
			static fn( string $id ): array => array(
				'mode' => '100644',
				'id'   => $id,
			),
			$this->tool->core->objects->write( $texts )
		);
	}

	/**
	 * The files that differ.
	 *
	 * @param array<string, array{mode: string, id: string}> $before  The files before the change.
	 * @param array<string, array{mode: string, id: string}> $after   The files after it.
	 * @param array<string, string>                          $sources Extension path keyed by core path.
	 * @return list<array{change: string, core: string, extension: string|null}>
	 */
	private static function differences( array $before, array $after, array $sources ): array {
		$files = array();
		$all   = $after + $before;
		ksort( $all, SORT_STRING );
		foreach ( array_keys( $all ) as $path ) {
			if ( ( $before[ $path ] ?? null ) !== ( $after[ $path ] ?? null ) ) {
				$files[] = array(
					'change'    => ! isset( $before[ $path ] ) ? 'added' : ( isset( $after[ $path ] ) ? 'changed' : 'deleted' ),
					'core'      => $path,
					'extension' => $sources[ $path ] ?? null,
				);
			}
		}
		return $files;
	}

	/**
	 * The names of the classes that a change adds, and who gave them.
	 *
	 * @param array<string>                                                 $classes The old names.
	 * @param NameTable                                                     $table   The names in core.
	 * @param array<string, array{name: string, file: string, how: string}> $given   The rows that the rules add now.
	 * @return array<string, array{name: string, from: string}> Keyed by old name.
	 */
	private function names( array $classes, NameTable $table, array $given ): array {
		$names = array();
		foreach ( array_intersect_key( $table->with( $given )->rows, array_flip( $classes ) ) as $old => $name ) {
			$names[ $old ] = array(
				'name' => self::full_name( $this->tool->settings->text( 'namespace' ), $name ),
				'from' => isset( $given[ $old ] ) ? 'by the rules; review it like code, it cannot change later' : 'in the name table before this port' . ( in_array( $old, $table->waiting, true ) ? ', and nobody has approved it there' : '' ),
			);
		}
		return $names;
	}

	/**
	 * A name of the name table with its namespace. The table has names below the built-in's namespace, and others behind a backslash.
	 *
	 * @param string $root The built-in's namespace.
	 * @param string $name A name of the table.
	 */
	public static function full_name( string $root, string $name ): string {
		return str_starts_with( $name, '\\' ) ? substr( $name, 1 ) : PhpName::join( $root, $name );
	}

	/**
	 * The places for a person that a change adds: those whose file did not have the same problem before.
	 *
	 * @param list<array{file: string, line: int, code: string, why: string}> $before The places before the change.
	 * @param list<array{file: string, line: int, code: string, why: string}> $after  The places after it.
	 * @return list<array{file: string, line: int, code: string, why: string}>
	 */
	private static function new_places( array $before, array $after ): array {
		$known = array_map( static fn( array $place ): array => array( $place['file'], $place['why'] ), $before );
		return array_values( array_filter( $after, static fn( array $place ): bool => ! in_array( array( $place['file'], $place['why'] ), $known, true ) ) );
	}

	/**
	 * What a person must look at, from plain facts only.
	 *
	 * @param Change        $change  The extension's change.
	 * @param ConvertedTree $start   The extension before it.
	 * @param bool          $is_port Whether the change is ported now.
	 * @return list<string>
	 */
	private function notes( Change $change, ConvertedTree $start, bool $is_port ): array {
		$main_file = $this->tool->settings->text( 'main_file' );
		$guessed   = array_diff( $this->tool->references()->guessed( $change->message ), array( $change->number ) );
		return array(
			isset( $change->paths[ $main_file ] ) ? "The extension's main file ($main_file) changed. How the built-in starts is decided in core, so check by hand whether core needs the same change there." : '',
			$is_port && $change->paths( static fn( string $path ): bool => 1 === preg_match( ScriptFile::PATHS, $path ) ) ? 'Scripts changed. The shorter text domain can make core\'s Prettier want other line breaks. If core\'s lint asks for it, run Prettier on the scripts only, as "Format the scripts" in the README says, and commit the result on its own.' : '',
			$start->proposed ? 'These classes have no name yet, and this change does not add them: ' . implode( ', ', array_map( static fn( string $old, array $row ): string => "$old ({$row['file']})", array_keys( $start->proposed ), $start->proposed ) ) . '. They come from an earlier extension change that is not ported. Port that one first, or check that this change does not need them.' : '',
			$guessed ? 'The message names ' . implode( ', ', $guessed ) . ', which data/pull-numbers.json does not cover, so the kind of link was guessed. `pull-requests` updates the list.' : '',
		);
	}
}
