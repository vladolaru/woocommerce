<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Import;

use Automattic\WooCommerce\WooPaymentsPort\Git\Git;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Layout;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;

/**
 * The core path of every file that ever existed in the extension up to the import base.
 *
 * Files that exist at the base get their final path through the whole history, so `git log` and `git blame` in core follow
 * them without a rename. Older files get the path their folder moves to.
 */
final class HistoryPaths {

	/**
	 * Core path keyed by extension path.
	 *
	 * @var array<string, string>
	 */
	public readonly array $paths;

	/**
	 * Works out the paths.
	 *
	 * @param Git                   $git    Repository with the extension.
	 * @param string                $base   The import base.
	 * @param array<string, string> $placed Core paths at the base, keyed by extension path.
	 * @param Layout                $layout The folders.
	 */
	public function __construct( Git $git, string $base, array $placed, Layout $layout ) {
		$ever  = $git->items( array( 'log', '-m', '--format=', '--name-only', '--no-renames', '-z', $base ), "\0" );
		$paths = $placed;
		foreach ( $ever as $path ) {
			$path = trim( $path, "\n" );
			if ( '' !== $path && ! $layout->is_left_out( $path ) ) {
				$paths[ $path ] ??= $layout->moved( $path );
			}
		}
		$taken = array();
		foreach ( $paths as $path => $place ) {
			$other = $taken[ strtolower( $place ) ] ?? null;
			if ( null !== $other ) {
				throw new Stopped( "Two files of the history, $other and $path, would both go to $place." );
			}
			$taken[ strtolower( $place ) ] = $path;
		}
		$this->paths = $paths;
	}
}
