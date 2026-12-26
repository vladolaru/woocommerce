<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort;

use Automattic\WooCommerce\WooPaymentsPort\Git\Git;
use Automattic\WooCommerce\WooPaymentsPort\Git\Objects;
use Automattic\WooCommerce\WooPaymentsPort\Names\NameTable;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\ExtensionTree;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Layout;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rewriter;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rewritten;

/**
 * Converts whole extension commits. The rules are in Rewrite/; this reads the extension for them and writes what they make.
 */
final class Converter {

	/**
	 * Takes what a conversion needs.
	 *
	 * @param Git      $extension  The clone of the extension.
	 * @param Rewriter $rewriter   The rules.
	 * @param Layout   $layout     Which paths come into core, and where.
	 * @param string   $main_file  The extension's main file.
	 * @param Config   $exceptions The config/exceptions.json file.
	 */
	public function __construct( private readonly Git $extension, private readonly Rewriter $rewriter, private readonly Layout $layout, private readonly string $main_file, private readonly Config $exceptions ) {
	}

	/**
	 * Converts a commit and writes nothing.
	 *
	 * @param string    $commit Extension commit.
	 * @param NameTable $names  The names.
	 */
	public function rewrite( string $commit, NameTable $names ): Rewritten {
		return $this->rewriter->rewrite( new ExtensionTree( $this->extension, $commit, $this->layout, $this->main_file, $this->exceptions ), $names );
	}

	/**
	 * Converts a commit and writes its files as git objects.
	 *
	 * @param string    $commit Extension commit.
	 * @param NameTable $names  The names.
	 * @param Objects   $into   Where to write them.
	 */
	public function convert( string $commit, NameTable $names, Objects $into ): ConvertedTree {
		$result = $this->rewrite( $commit, $names );
		$files  = $result->kept;
		$into->copy( $this->extension, array_values( array_unique( array_column( $files, 'id' ) ) ) );
		foreach ( $into->write( array_map( static fn( array $file ): string => $file['text'], $result->written ) ) as $path => $id ) {
			$files[ $path ] = array(
				'mode' => $result->written[ $path ]['mode'],
				'id'   => $id,
			);
		}
		$tree = new ConvertedTree( $files, $result->paths, $result->classes, $result->proposed, $result->broken );
		// The parsed extension needs about 900 MB, in cycles that PHP does not free by itself here. The next conversion needs them.
		unset( $result );
		gc_collect_cycles();
		return $tree;
	}
}
