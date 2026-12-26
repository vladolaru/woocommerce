<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\Support;

/**
 * Temporary folders for tests, removed when PHP ends. A run that is killed leaves the ones it had at that moment, and
 * `composer check` ends with an error while there are any.
 */
final class Folders {

	/** How the name of each folder begins. */
	private const PREFIX = '/woopayments-port-test-';

	/**
	 * Makes a new empty folder.
	 */
	public static function make(): string {
		$folder = (string) realpath( sys_get_temp_dir() ) . self::PREFIX . bin2hex( random_bytes( 6 ) );
		mkdir( $folder );
		register_shutdown_function( static fn() => self::remove( $folder ) );
		return $folder;
	}

	/**
	 * The files below a folder and their contents. Links count as what they point to in name only.
	 *
	 * @param string $folder The folder.
	 * @return array<string, string> Contents keyed by path below the folder.
	 */
	public static function read( string $folder ): array {
		$files = array();
		foreach ( self::entries( $folder ) as $path => $entry ) {
			if ( $entry->isLink() ) {
				$files[ $path ] = 'link to ' . readlink( $entry->getPathname() );
			} elseif ( $entry->isFile() ) {
				$files[ $path ] = (string) file_get_contents( $entry->getPathname() );
			}
		}
		ksort( $files );
		return $files;
	}

	/**
	 * Every file and folder below a folder.
	 *
	 * @param string $folder The folder.
	 * @return list<string> Paths below the folder.
	 */
	public static function names( string $folder ): array {
		$names = array_map( 'strval', array_keys( self::entries( $folder ) ) );
		sort( $names, SORT_STRING );
		return $names;
	}

	/**
	 * Writes files below a folder.
	 *
	 * @param string                $folder The folder.
	 * @param array<string, string> $files  Contents keyed by path below the folder.
	 */
	public static function write( string $folder, array $files ): void {
		// Git may have removed a folder since PHP last looked at it.
		clearstatcache();
		foreach ( $files as $path => $content ) {
			if ( ! is_dir( dirname( "$folder/$path" ) ) ) {
				mkdir( dirname( "$folder/$path" ), 0777, true );
			}
			file_put_contents( "$folder/$path", $content );
		}
	}

	/**
	 * The folders that are still there, of any run.
	 *
	 * @return list<string>
	 */
	public static function left(): array {
		return array_values( array_map( 'strval', (array) glob( realpath( sys_get_temp_dir() ) . self::PREFIX . '*' ) ) );
	}

	/**
	 * Removes a folder made by this class, if it is still there.
	 *
	 * @param string $folder The folder.
	 */
	public static function remove( string $folder ): void {
		if ( ! is_dir( $folder ) ) {
			return;
		}
		foreach ( array_reverse( self::entries( $folder ) ) as $entry ) {
			$entry->isDir() && ! $entry->isLink() ? rmdir( $entry->getPathname() ) : unlink( $entry->getPathname() );
		}
		rmdir( $folder );
	}

	/**
	 * Everything below a folder, each folder before what is in it.
	 *
	 * @param string $folder The folder.
	 * @return array<string, \SplFileInfo> Keyed by path below the folder.
	 */
	private static function entries( string $folder ): array {
		$entries = array();
		foreach ( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $folder, \FilesystemIterator::SKIP_DOTS ), \RecursiveIteratorIterator::SELF_FIRST ) as $entry ) {
			if ( $entry instanceof \SplFileInfo ) {
				$entries[ substr( $entry->getPathname(), strlen( $folder ) + 1 ) ] = $entry;
			}
		}
		return $entries;
	}
}
