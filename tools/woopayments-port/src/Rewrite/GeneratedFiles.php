<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

use Automattic\WooCommerce\WooPaymentsPort\Config;

/**
 * The two files the tool writes itself, from the templates folder: the map of old class names, and the file that loads it.
 */
final class GeneratedFiles {

	/**
	 * Takes the settings.
	 *
	 * @param Config $config    The config/rewriter.json file.
	 * @param string $templates The templates folder.
	 */
	public function __construct( private readonly Config $config, private readonly string $templates ) {
	}

	/**
	 * Core paths of the two files: the map, then its loader.
	 *
	 * @return array{string, string}
	 */
	public function paths(): array {
		$folder = $this->config->text( 'class_folder' );
		return array(
			"$folder/" . str_replace( '\\', '/', $this->config->text( 'old_names_class' ) ) . '.php',
			"$folder/" . $this->config->text( 'old_names_loader' ),
		);
	}

	/**
	 * The files' contents.
	 *
	 * @param RenameMap $names The names to put in the map.
	 * @return array<string, string> Keyed by core path.
	 */
	public function contents( RenameMap $names ): array {
		$rows = array();
		foreach ( $names->classes as $class ) {
			$rows[] = "\t\t'" . str_replace( '\\', '\\\\', $class['old'] ) . "' => '" . str_replace( '\\', '\\\\', $class['new'] ) . "',\n";
		}
		$class = PhpName::join( $this->config->text( 'namespace' ), $this->config->text( 'old_names_class' ) );
		$fill  = array(
			'{{namespace}}'        => PhpName::space( $class ),
			'{{class}}'            => PhpName::short( $class ),
			'{{runtime constant}}' => $this->config->text( 'old_names_runtime_constant' ),
			"{{rows}}\n"           => implode( '', $rows ),
		);
		$files = array();
		foreach ( array_combine( $this->paths(), array( 'OldNames.php.template', 'register-old-names.php.template' ) ) as $path => $template ) {
			$files[ $path ] = strtr( (string) file_get_contents( "$this->templates/$template" ), $fill );
		}
		return $files;
	}
}
