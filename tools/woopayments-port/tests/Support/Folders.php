<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\Support;

/**
 * Temporary folders for tests, removed when PHP ends.
 */
final class Folders {

	/**
	 * Makes a new empty folder.
	 */
	public static function make(): string {
		$folder = (string) realpath( sys_get_temp_dir() ) . '/woopayments-port-test-' . bin2hex( random_bytes( 6 ) );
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
	 * Writes files below a folder.
	 *
	 * @param string                $folder The folder.
	 * @param array<string, string> $files  Contents keyed by path below the folder.
	 */
	public static function write( string $folder, array $files ): void {
		foreach ( $files as $path => $content ) {
			if ( ! is_dir( dirname( "$folder/$path" ) ) ) {
				mkdir( dirname( "$folder/$path" ), 0777, true );
			}
			file_put_contents( "$folder/$path", $content );
		}
	}

	/**
	 * Removes a folder made by this class.
	 *
	 * @param string $folder The folder.
	 */
	private static function remove( string $folder ): void {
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
