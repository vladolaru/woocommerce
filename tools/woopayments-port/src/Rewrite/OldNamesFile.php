<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

use Automattic\WooCommerce\WooPaymentsPort\Config;

/**
 * The one file the tool writes itself, from the templates folder: the map of old class names.
 */
final class OldNamesFile {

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
		return $this->config->text( 'class_folder' ) . '/' . str_replace( '\\', '/', $this->config->text( 'old_names_class' ) ) . '.php';
	}

	/**
	 * Its text.
	 *
	 * @param RenameMap $names The names to put in the map.
	 */
	public function text( RenameMap $names ): string {
		$rows = array();
		foreach ( $names->classes as $class ) {
			$rows[] = "\t\t'" . str_replace( '\\', '\\\\', $class['old'] ) . "' => '" . str_replace( '\\', '\\\\', $class['new'] ) . "',\n";
		}
		$class = PhpName::join( $this->config->text( 'namespace' ), $this->config->text( 'old_names_class' ) );
		return strtr(
			(string) file_get_contents( "$this->templates/OldNames.php.template" ),
			array(
				'{{namespace}}'        => PhpName::space( $class ),
				'{{class}}'            => PhpName::short( $class ),
				'{{runtime constant}}' => $this->config->text( 'old_names_runtime_constant' ),
				"{{rows}}\n"           => implode( '', $rows ),
			)
		);
	}
}
