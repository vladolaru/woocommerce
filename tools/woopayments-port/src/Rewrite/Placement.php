<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

use Automattic\WooCommerce\WooPaymentsPort\Stopped;

/**
 * Where each file of the extension goes in core.
 *
 * A class file goes where PSR-4 autoloading looks for its new name, and so does a test. Every other file keeps its path under
 * a new folder.
 */
final class Placement {

	/**
	 * Core path keyed by extension path.
	 *
	 * @var array<string, string>
	 */
	public readonly array $paths;

	/**
	 * Files that core gets and that no row of the layout has a place for.
	 *
	 * @var list<string>
	 */
	private readonly array $homeless;

	/**
	 * Works out the paths.
	 *
	 * @param ExtensionTree         $tree         The extension.
	 * @param RenameMap             $names        The new class names.
	 * @param Layout                $layout       The folders.
	 * @param array<string, string> $folders The folder of each new namespace: the built-in's, and that of its tests.
	 * @param list<string>          $generated    Core paths of the files the tool generates.
	 */
	public function __construct( ExtensionTree $tree, RenameMap $names, Layout $layout, array $folders, array $generated ) {
		$paths    = array();
		$homeless = array();
		$taken    = array_fill_keys( array_map( 'strtolower', $generated ), 'a generated file' );
		foreach ( array_keys( $tree->files ) as $path ) {
			$class = isset( $tree->class_files[ $path ] ) ? $names->class_name( $tree->class_files[ $path ] ) : $names->test_files[ $path ] ?? null;
			$place = null === $class || $layout->is_removed( $path ) ? $layout->moved( $path ) : self::autoloaded( $class, $folders );
			$key   = strtolower( $place );
			if ( isset( $taken[ $key ] ) ) {
				throw new Stopped( "$path and {$taken[ $key ]} would both go to $place." );
			}
			$taken[ $key ]  = $path;
			$paths[ $path ] = $place;
			if ( null === $class && $layout->has_no_place( $path ) && ! $layout->is_removed( $path ) ) {
				$homeless[] = $path;
			}
		}
		$this->paths    = $paths;
		$this->homeless = $homeless;
	}

	/**
	 * Stops at files that core gets and that have no place there.
	 */
	public function stop_if_homeless(): void {
		if ( $this->homeless ) {
			throw new Stopped( 'These files have no place in core: ' . implode( ', ', $this->homeless ) . '. Decide where WooCommerce keeps such a file. A stylesheet from assets/css/ belongs in plugins/woocommerce/client/legacy/css/, as woopayments-<name>.scss. Add a row for each file to "moves" in config/layout.json, or to "removed_from_core" if core can do without it, in a pull request of its own, and run this again after that is merged.' );
		}
	}

	/**
	 * The path at which core's autoloader looks for a class.
	 *
	 * @param string                $name    New full name.
	 * @param array<string, string> $folders The folder of each new namespace.
	 */
	private static function autoloaded( string $name, array $folders ): string {
		foreach ( $folders as $space => $folder ) {
			if ( str_starts_with( $name, "$space\\" ) ) {
				return $folder . str_replace( '\\', '/', substr( $name, strlen( $space ) ) ) . '.php';
			}
		}
		throw new Stopped( "The name table gives a class the name $name, which is in none of the namespaces " . implode( ', ', array_keys( $folders ) ) . '.' );
	}

	/**
	 * The new place of a file or folder, or null when it does not move as one piece or is not in the extension.
	 *
	 * @param string $path Extension path; a folder when no file has this path.
	 */
	public function of( string $path ): ?string {
		if ( isset( $this->paths[ $path ] ) || '' === $path ) {
			return $this->paths[ $path ] ?? null;
		}
		$places = array();
		foreach ( $this->paths as $from => $to ) {
			if ( str_starts_with( $from, "$path/" ) ) {
				$rest = substr( $from, strlen( $path ) );
				if ( ! str_ends_with( $to, $rest ) ) {
					return null;
				}
				$places[ substr( $to, 0, -strlen( $rest ) ) ] = true;
			}
		}
		return 1 === count( $places ) ? (string) array_key_first( $places ) : null;
	}
}
