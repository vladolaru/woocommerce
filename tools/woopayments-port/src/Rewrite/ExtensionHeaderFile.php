<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

use Automattic\WooCommerce\WooPaymentsPort\Config;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;

/**
 * A file that the tool writes itself, from the templates folder: what the code reads from the header of the extension's main
 * file, which core does not carry.
 */
final class ExtensionHeaderFile {

	/**
	 * Takes the settings.
	 *
	 * @param Config $config    The config/rewriter.json file.
	 * @param string $templates The templates folder.
	 */
	public function __construct( private readonly Config $config, private readonly string $templates ) {
	}

	/**
	 * The core path of the file.
	 */
	public function path(): string {
		return $this->config->text( 'class_folder' ) . '/' . str_replace( '\\', '/', $this->config->text( 'header_class' ) ) . '.php';
	}

	/**
	 * Its text.
	 *
	 * @param SourceFile $main_file The extension's main file.
	 */
	public function text( SourceFile $main_file ): string {
		$fields = $this->config->map( 'header_values' );
		$width  = max( 0, ...array_map( 'strlen', array_keys( $fields ) ) ) + 2;
		$rows   = array();
		foreach ( $fields as $key => $field ) {
			if ( 1 !== preg_match( '/^ \* ' . preg_quote( $field, '/' ) . ':[ \t]*([\w.-]+)[ \t]*$/m', $main_file->code, $found ) ) {
				throw new Stopped( "The header of $main_file->path has no line \" * $field: <version>\", and core needs that value (\"header_values\" in config/rewriter.json)." );
			}
			$rows[] = "\t\t" . str_pad( "'$key'", $width ) . " => '$found[1]',\n";
		}
		$class = PhpName::join( $this->config->text( 'namespace' ), $this->config->text( 'header_class' ) );
		return strtr(
			(string) file_get_contents( "$this->templates/ExtensionHeader.php.template" ),
			array(
				'{{namespace}}' => PhpName::space( $class ),
				'{{class}}'     => PhpName::short( $class ),
				"{{rows}}\n"    => implode( '', $rows ),
			)
		);
	}
}
