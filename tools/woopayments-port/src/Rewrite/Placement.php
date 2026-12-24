<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

use Automattic\WooCommerce\WooPaymentsPort\Stopped;

/**
 * Where each file of the extension goes in core.
 *
 * A class file goes where PSR-4 autoloading looks for its new name. Every other file keeps its path under a new folder.
 */
final class Placement {

	/**
	 * Core path keyed by extension path.
	 *
	 * @var array<string, string>
	 */
	public readonly array $paths;

	/**
	 * Works out the paths.
	 *
	 * @param ExtensionTree $tree         The extension.
	 * @param RenameMap     $names        The new class names.
	 * @param Layout        $layout       The folders.
	 * @param string        $root         The built-in's namespace.
	 * @param string        $class_folder The folder of that namespace.
	 * @param list<string>  $generated    Core paths of the files the tool generates.
	 */
	public function __construct( ExtensionTree $tree, RenameMap $names, Layout $layout, string $root, string $class_folder, array $generated ) {
		$paths = array();
		$taken = array_fill_keys( array_map( 'strtolower', $generated ), 'a generated file' );
		foreach ( array_keys( $tree->files ) as $path ) {
			$class = $tree->class_files[ $path ] ?? null;
			$place = null === $class
				? $layout->moved( $path )
				: $class_folder . str_replace( '\\', '/', substr( $names->class_name( $class ), strlen( $root ) ) ) . '.php';
			$key   = strtolower( $place );
			if ( isset( $taken[ $key ] ) ) {
				throw new Stopped( "$path and {$taken[ $key ]} would both go to $place." );
			}
			$taken[ $key ]  = $path;
			$paths[ $path ] = $place;
		}
		$this->paths = $paths;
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
