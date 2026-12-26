<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort;

/**
 * Writes files. A full disk makes PHP write a part, warn and go on, and git would take the part for the whole. So everything
 * that this tool writes goes through here, and stops unless all of it is on the disk.
 */
final class Files {

	/**
	 * Writes a file. It gets its name when it is complete, so nobody ever reads a part of it.
	 *
	 * @param string $path    The file.
	 * @param string $content What it must hold.
	 */
	public static function write( string $path, string $content ): void {
		$new  = "$path.new-" . getmypid();
		$file = fopen( $new, 'wb' );
		try {
			self::fill( $file, $content, $path );
			if ( ! $file || ! fclose( $file ) || ! rename( $new, $path ) ) {
				throw new Stopped( "Cannot write $path." );
			}
		} finally {
			is_file( $new ) && unlink( $new ); // Only when something went wrong.
		}
	}

	/**
	 * Writes to an open file.
	 *
	 * @param mixed  $file    The open file, or false when it could not be opened.
	 * @param string $content What to write.
	 * @param string $name    What to call it when it fails.
	 */
	public static function fill( $file, string $content, string $name ): void {
		if ( ! is_resource( $file ) || strlen( $content ) !== fwrite( $file, $content ) || ! fflush( $file ) ) {
			throw new Stopped( "Only a part of $name could be written. Is the disk full?" );
		}
	}
}
