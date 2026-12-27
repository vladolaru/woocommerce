<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rules;

use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Context;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Edit;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\FilePaths;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\FileReferences;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\OtherFiles;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\SourceFile;

/**
 * Corrects the addresses of images and fonts in stylesheets, when the stylesheet and the file move apart.
 */
final class StylesheetAddresses implements Rule {

	public const ID = 'stylesheet-addresses';

	/** {@inheritdoc} */
	public static function purpose(): string {
		return 'In a stylesheet, corrects an address such as `url( \'../images/a.svg\' )`, so it leads to the same file in core. In a stylesheet that core\'s build writes to another folder than its source, the address counts from the folder of the built file, because the browser reads that one. Only an address that begins with a dot changes. One that leads to a file that core does not carry stays, and is listed for a person.';
	}

	/** {@inheritdoc} */
	public function edits( SourceFile $file, FileReferences $names, Context $context ): array {
		return array(); // PHP files have no such addresses.
	}

	/**
	 * The edits for a stylesheet.
	 *
	 * @param string  $path    Its path in the extension.
	 * @param string  $code    What it holds.
	 * @param Context $context The extension, its new names and paths, and the settings.
	 * @return list<Edit>
	 */
	public static function in_stylesheet( string $path, string $code, Context $context ): array {
		$edits = array();
		foreach ( self::addresses( $path, $code, $context ) as $position => [ $old, $new ] ) {
			if ( $old !== $new ) {
				$edits[] = new Edit( $position, $position + strlen( $old ), $new, self::ID );
			}
		}
		return $edits;
	}

	/**
	 * The addresses in a stylesheet that lead to a file which core carries, as they are and as they must be, keyed by their position.
	 *
	 * @param string  $path    Path of the stylesheet in the extension.
	 * @param string  $code    What it holds.
	 * @param Context $context The extension, its new names and paths, and the settings.
	 * @return array<int, array{string, string}>
	 */
	public static function addresses( string $path, string $code, Context $context ): array {
		if ( 1 !== preg_match( OtherFiles::STYLES, $path ) ) {
			return array();
		}
		$folder    = dirname( AssetPlaces::served( $path, $context->config ) ?? $context->placement->paths[ $path ] );
		$addresses = array();
		preg_match_all( '~url\(\s*["\']?((?:\.\.?/)+[^"\'\s)?#]*)~', $code, $found, PREG_OFFSET_CAPTURE );
		foreach ( $found[1] as [ $text, $position ] ) {
			$target = FilePaths::normalize( dirname( $path ) . "/$text" );
			$place  = $context->layout->is_removed( $target ) ? null : $context->placement->paths[ $target ] ?? null;
			if ( null !== $place ) {
				$addresses[ $position ] = array( $text, FilePaths::normalize( "$folder/$text" ) === $place ? $text : FilePaths::relative( $folder, $place ) );
			}
		}
		return $addresses;
	}
}
