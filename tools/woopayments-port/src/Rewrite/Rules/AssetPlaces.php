<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rules;

use Automattic\WooCommerce\WooPaymentsPort\Config;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Context;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Edit;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\FileReferences;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\SourceFile;
use PhpParser\Node\Stmt\Class_;

/**
 * Gives the one class of the extension that knows where scripts, styles and images are the places that these files have in
 * core. So the code that asks this class for a file does not change.
 */
final class AssetPlaces implements Rule {

	public const ID = 'asset-places';

	/** WooCommerce's folder in the monorepo. The places in the settings count from it. */
	public const PLUGIN = 'plugins/woocommerce/';

	/** The two lines that decide where a file is, and what each one becomes. */
	private const LINES = array(
		'plugins_url( $file, WCPAY_PLUGIN_FILE )' => 'plugins_url( self::get_place( $file ), WC_PLUGIN_FILE )',
		'WCPAY_ABSPATH . $file'                   => 'dirname( WC_PLUGIN_FILE ) . \'/\' . self::get_place( $file )',
	);

	/** The method that the class gets. */
	private const METHOD = <<<'PHP'

	/**
	 * Returns the place of a file, counted from WooCommerce's folder.
	 *
	 * @param string $file Path of the file in the extension.
	 * @return string
	 */
	private static function get_place( string $file ): string {
		foreach ( self::PLACES as $start => $place ) {
			if ( 0 === strpos( $file, $start ) ) {
				return $place . substr( $file, strlen( $start ) );
			}
		}
		return $file;
	}

PHP;

	/** {@inheritdoc} */
	public static function purpose(): string {
		return 'Gives the class `AssetLocator` a table with the places that scripts, styles, images and fonts have in core, and lets its two methods read it. The table is "asset_places" in config/rewriter.json. Every other file asks this class, so none of them changes. The run stops when the class does not have the two lines that the rule knows.';
	}

	/** {@inheritdoc} */
	public function edits( SourceFile $file, FileReferences $names, Context $context ): array {
		if ( ( $context->tree->class_files[ $file->path ] ?? null ) !== $context->config->text( 'asset_class' ) ) {
			return array();
		}
		$edits = array();
		foreach ( self::LINES as $old => $new ) {
			if ( 1 !== substr_count( $file->code, $old ) ) {
				$context->tree->unclear->add( $file, 1, "This class must have the code `$old` exactly once. The tool writes core's place for scripts, styles and images there.", 'Write it like that in the extension, or change the rule ' . self::ID . '.' );
				continue;
			}
			$at      = (int) strpos( $file->code, $old );
			$edits[] = new Edit( $at, $at + strlen( $old ), $new, self::ID );
		}
		$class   = $file->nodes( Class_::class )[0];
		$body    = (int) strpos( $file->code, "{\n", (int) $class->name?->getEndFilePos() ) + 2;
		$end     = $class->getEndFilePos();
		$edits[] = new Edit( $body, $body, self::table( $context->config->map( 'asset_places' ) ), self::ID );
		$edits[] = new Edit( $end, $end, self::METHOD, self::ID );
		return $edits;
	}

	/**
	 * Where core serves a file from, or null when it is not one of these files.
	 *
	 * @param string $path   Extension path.
	 * @param Config $config The config/rewriter.json file.
	 */
	public static function served( string $path, Config $config ): ?string {
		foreach ( $config->map( 'asset_places' ) as $start => $place ) {
			if ( str_starts_with( $path, $start ) ) {
				return self::PLUGIN . $place . substr( $path, strlen( $start ) );
			}
		}
		return null;
	}

	/**
	 * The table, as a constant of the class.
	 *
	 * @param array<string, string> $places The beginning of a path in core, keyed by the one in the extension.
	 */
	private static function table( array $places ): string {
		$width = max( 0, ...array_map( strlen( ... ), array_keys( $places ) ) );
		$rows  = array_map( static fn( string $start, string $place ): string => "\t\t'$start'" . str_repeat( ' ', $width - strlen( $start ) ) . " => '$place',\n", array_keys( $places ), $places );
		return "\t/**\n\t * Where core serves the files from: how a path begins in the extension, and how it begins in WooCommerce's folder.\n\t */\n\tprivate const PLACES = [\n" . implode( '', $rows ) . "\t];\n\n";
	}
}
