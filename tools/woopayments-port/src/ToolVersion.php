<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort;

/**
 * Names the exact tool that made a commit: a version for people and a fingerprint of everything that decides the output.
 */
final class ToolVersion {

	/** The tool's version, for people. */
	public const VERSION = '1.3.0';

	/** What the fingerprint covers: everything that decides the output. */
	public const COVERED = array( 'src', 'templates', 'config', 'data', 'composer.lock' );

	/** The rows a port adds are left out: a new row cannot change an older result, and each port would change the fingerprint. */
	private const LEFT_OUT = 'data/name-table-pr-';

	/**
	 * The version and fingerprint, as written into the `WooPayments-Tool` trailer.
	 *
	 * @param string $folder The tooling folder.
	 */
	public static function describe( string $folder ): string {
		return 'woopayments-port ' . self::VERSION . ' (' . self::fingerprint( $folder ) . ')';
	}

	/**
	 * A short hash over the tool's code, templates, configuration, data and locked dependencies.
	 *
	 * @param string $folder The tooling folder.
	 */
	public static function fingerprint( string $folder ): string {
		$files = array_filter( self::files( $folder, self::COVERED ), static fn( string $file ): bool => ! str_starts_with( $file, self::LEFT_OUT ) );
		$hash  = hash_init( 'sha256' );
		foreach ( $files as $file ) {
			hash_update( $hash, $file . "\0" . hash_file( 'sha256', "$folder/$file" ) . "\n" );
		}
		return substr( hash_final( $hash ), 0, 12 );
	}

	/**
	 * The files in some parts of the tooling folder, in a fixed order.
	 *
	 * @param string       $folder The tooling folder.
	 * @param list<string> $names  Names of files and folders in it.
	 * @return list<string> Paths below the tooling folder.
	 */
	public static function files( string $folder, array $names ): array {
		$files = array();
		foreach ( $names as $name ) {
			$path = "$folder/$name";
			if ( is_dir( $path ) ) {
				$entries = new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $path, \FilesystemIterator::SKIP_DOTS ) );
				foreach ( $entries as $entry ) {
					if ( $entry instanceof \SplFileInfo ) {
						$files[] = substr( $entry->getPathname(), strlen( $folder ) + 1 );
					}
				}
			} elseif ( is_file( $path ) ) {
				$files[] = $name;
			}
		}
		sort( $files, SORT_STRING );
		return $files;
	}
}
