<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Stages;

use Automattic\WooCommerce\WooPaymentsPort\ConvertedTree;
use Automattic\WooCommerce\WooPaymentsPort\Git\Trailers;
use Automattic\WooCommerce\WooPaymentsPort\Names\NameTable;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\PhpName;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rules\TextDomains;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * Converts the extension before and after a change. `port` applies the difference to core, and `verify` compares with it.
 */
final class Convert {

	/** The extension's slug as a text of its own, for PHP and for `git grep -E`. */
	public const SLUG = '[\'"`]' . TextDomains::OLD . '[\'"`]';

	/** How many changed lines of the extension's main file a note shows. */
	private const LINES_SHOWN = 40;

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
	 * @param Change    $change The extension's change.
	 * @param string    $base   The core commit that the change goes on top of.
	 * @param NameTable $names  The names.
	 */
	public function run( Change $change, string $base, NameTable $names ): ConvertResult {
		$skipped = $this->skipped( $change );
		if ( ! Change::is_for_core( $change->paths, $this->tool->layout, $this->main_file() ) ) {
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
			return new ConvertResult( 'nothing to port: the converted files are the same before and after this change', $skipped, notes: array_values( array_filter( array( $this->about_the_main_file( $change ), $change->is_merged ? $record : '' ) ) ) );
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
			array_values( array_filter( array( ...$this->notes( $change, $start ), $version, $this->slugs( array_intersect_key( $before, $only ), array_intersect_key( $after, $only ) ), $entry->note ) ) ),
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
		$layout    = $this->tool->layout;
		$main_file = $this->main_file(); // A note is about it.
		return array_filter(
			array(
				'repository plumbing that core does not carry' => $change->paths( static fn( string $path ): bool => $layout->is_left_out( $path ) && ! $layout->is_manifest( $path ) ),
				'dependency manifests; decide whether core needs the same change' => $change->paths( $layout->is_manifest( ... ) ),
				'files the built-in has removed; decide whether it needs an equivalent change' => $change->paths( static fn( string $path ): bool => ! $layout->is_left_out( $path ) && $layout->is_removed( $path ) && ! $layout->is_made_by_core( $path ) && $main_file !== $path ),
				'files that core\'s build makes itself; nothing to do' => $change->paths( $layout->is_made_by_core( ... ) ),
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
	 * @param Change        $change The extension's change.
	 * @param ConvertedTree $start  The extension before it.
	 * @return list<string>
	 */
	private function notes( Change $change, ConvertedTree $start ): array {
		return array(
			$this->about_the_main_file( $change ),
			$start->proposed ? 'These classes have no name yet, and this change does not add them: ' . implode( ', ', array_map( static fn( string $old, array $row ): string => "$old ({$row['file']})", array_keys( $start->proposed ), $start->proposed ) ) . '. They come from an earlier extension change that is not ported. Port that one first, or check that this change does not need them.' : '',
		);
	}

	/**
	 * The extension's main file. It is on the list of files that core does not get, and still each change to it counts.
	 */
	private function main_file(): string {
		return $this->tool->settings->text( 'main_file' );
	}

	/**
	 * What a change does to the extension's main file, for a person. New start-up code appears there, and in core people write
	 * the start. This is a note and no stop, because nothing could be done first that would let the port go on.
	 *
	 * @param Change $change The extension's change.
	 */
	private function about_the_main_file( Change $change ): string {
		$path = $this->main_file();
		if ( ! isset( $change->paths[ $path ] ) ) {
			return '';
		}
		$git   = $this->tool->clone_of_the_extension()->git;
		$below = static fn( string $commit ): string => (string) strstr( (string) $git->show( $commit, $path ), '*/' );
		$parts = explode( "\n@@", $git->run( array( 'diff-tree', '-p', '--unified=0', '--no-ext-diff', '--no-textconv', $change->before, $change->commit, '--', $path ) ), 2 );
		$lines = array_values( array_filter( explode( "\n", $parts[1] ?? '' ), static fn( string $line ): bool => 1 === preg_match( '/^[+-]/', $line ) ) );
		$more  = count( $lines ) - self::LINES_SHOWN;
		return ( $below( $change->before ) === $below( $change->commit )
			? "Only the header of the extension's main file ($path) changed, and core does not get that file. The tool has written the values that the code reads into {$this->tool->settings->text( 'header_class' )}. Check whether another line of the header matters for WooCommerce:"
			: "The extension's main file ($path) changed, and core does not get that file. In core, people write the code that starts the built-in. Decide whether that code needs the same change:"
		) . "\n\n````diff\n" . implode( "\n", array_slice( $lines, 0, self::LINES_SHOWN ) ) . "\n````\n" . ( $more > 0 ? "and $more more lines: git diff " . substr( $change->before, 0, 12 ) . ' ' . substr( $change->commit, 0, 12 ) . " -- $path\n" : '' );
	}
}
