<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Trees;

use Automattic\WooCommerce\WooPaymentsPort\Config;
use Automattic\WooCommerce\WooPaymentsPort\Git\Workshop;
use Automattic\WooCommerce\WooPaymentsPort\Names\NameTable;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\ExtensionTree;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Layout;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rewriter;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rewritten;
use Automattic\WooCommerce\WooPaymentsPort\ToolVersion;

/**
 * Rewrites extension commits and keeps the results in the workshop, so a commit is rewritten once per version of the tool.
 */
final class TreeStore {

	/**
	 * Takes what a rewrite needs.
	 *
	 * @param Workshop $workshop The workshop.
	 * @param Rewriter $rewriter The rewriter.
	 * @param Layout   $layout   The folders.
	 * @param Config   $config     The config/rewriter.json file.
	 * @param Config   $exceptions The config/exceptions.json file.
	 * @param string   $folder     The tooling folder.
	 */
	public function __construct(
		private readonly Workshop $workshop,
		private readonly Rewriter $rewriter,
		private readonly Layout $layout,
		private readonly Config $config,
		private readonly Config $exceptions,
		private readonly string $folder,
	) {
	}

	/**
	 * Rewrites a commit without storing it.
	 *
	 * @param string    $commit Extension commit or tree.
	 * @param NameTable $table  The names.
	 */
	public function rewrite( string $commit, NameTable $table ): Rewritten {
		return $this->rewriter->rewrite( new ExtensionTree( $this->workshop->git, $commit, $this->layout, $this->config->text( 'main_file' ), $this->exceptions ), $table );
	}

	/**
	 * The rewritten form of a commit, from the store when it is there.
	 *
	 * @param string    $commit Extension commit or tree.
	 * @param NameTable $table  The names.
	 */
	public function get( string $commit, NameTable $table ): StoredTree {
		$file = $this->file( $commit, $table );
		if ( is_file( $file ) ) {
			$stored = unserialize( (string) file_get_contents( $file ), array( 'allowed_classes' => array( StoredTree::class ) ) );
			if ( $stored instanceof StoredTree ) {
				return $stored;
			}
		}
		$result = $this->rewrite( $commit, $table );
		$ids    = $this->workshop->write_blobs( array_map( static fn( array $written ): string => $written['text'], $result->written ) );
		$files  = $result->kept;
		foreach ( $result->written as $path => $written ) {
			$files[ $path ] = array(
				'mode' => $written['mode'],
				'id'   => $ids[ $path ],
			);
		}
		$stored = new StoredTree( $this->workshop->write_tree( $files ), $result->paths, $result->proposed, $result->uses_removed, $result->broken );
		file_put_contents( "$file.new", serialize( $stored ) );
		rename( "$file.new", $file );
		unset( $result );
		gc_collect_cycles();
		return $stored;
	}

	/**
	 * Rewrites the commits that are not in the store yet, several at a time, each in its own PHP process.
	 *
	 * @param list<string> $commits Extension commits.
	 * @param NameTable    $table   The names; they must be the ones in the tooling folder, which the processes read.
	 */
	public function prepare( array $commits, NameTable $table ): void {
		$missing = array_values( array_filter( $commits, fn( string $commit ): bool => ! is_file( $this->file( $commit, $table ) ) ) );
		if ( count( $missing ) < 2 ) {
			return;
		}
		$processes = array();
		foreach ( array_chunk( $missing, max( 1, (int) ceil( count( $missing ) / self::processors() ) ) ) as $share ) {
			$nowhere     = array( 'file', '/dev/null', 'r+' );
			$processes[] = proc_open( array( PHP_BINARY, "$this->folder/bin/woopayments-port", 'rewrite', '--offline', '--json', ...$share ), array( $nowhere, $nowhere, $nowhere ), $pipes );
		}
		// A process that fails leaves its commit out of the store. The caller then rewrites that commit itself and meets the reason.
		array_map( static fn( $process ): int => false === $process ? 1 : proc_close( $process ), $processes );
	}

	/**
	 * Where a result is stored. The name covers everything the result depends on.
	 *
	 * @param string    $commit Extension commit or tree.
	 * @param NameTable $table  The names.
	 */
	private function file( string $commit, NameTable $table ): string {
		$folder = $this->workshop->folder . '/rewritten/' . ToolVersion::fingerprint( $this->folder ) . '-' . $table->fingerprint();
		if ( ! is_dir( $folder ) ) {
			mkdir( $folder, 0777, true );
		}
		return "$folder/$commit";
	}

	/**
	 * How many processes to run at once: half of the machine's processors, and at most 8, because each one needs about 1 GB.
	 */
	private static function processors(): int {
		$count = (int) shell_exec( 'getconf _NPROCESSORS_ONLN 2>/dev/null' );
		return max( 2, min( 8, intdiv( $count, 2 ) ) );
	}
}
