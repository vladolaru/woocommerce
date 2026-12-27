<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Import;

use Automattic\WooCommerce\WooPaymentsPort\Converter;
use Automattic\WooCommerce\WooPaymentsPort\Files;
use Automattic\WooCommerce\WooPaymentsPort\Names\NameTable;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * Converts extension commits and keeps the results in the workshop. The import converts hundreds of them, and its dry run, the
 * import itself and the check of its merge all need the same ones.
 */
final class TreeStore {

	/**
	 * What decides a result, besides the commit and the names: the tool, its settings and data, and the parser of PHP. The files
	 * that Composer generates are left out, because `composer install` writes core's current commit into one of them.
	 */
	private const DECIDES = array( 'src', 'templates', 'config', 'data', 'composer.lock', 'vendor/nikic' );

	/**
	 * The repository that has the results.
	 *
	 * @var Workshop
	 */
	public readonly Workshop $workshop;

	/**
	 * The converter.
	 *
	 * @var Converter
	 */
	private readonly Converter $converter;

	/**
	 * What decides a result, as one hash.
	 *
	 * @var string|null
	 */
	private ?string $version = null;

	/**
	 * Takes the tool's parts.
	 *
	 * @param Toolkit $tool The tool's parts.
	 */
	public function __construct( private readonly Toolkit $tool ) {
		$this->workshop  = new Workshop( $tool );
		$this->converter = $tool->converter();
	}

	/**
	 * The converted form of a commit, from the store when it is there.
	 *
	 * @param string    $commit Extension commit.
	 * @param NameTable $table  The names.
	 */
	public function get( string $commit, NameTable $table ): StoredTree {
		$file = $this->file( $commit, $table );
		// Each result has its hash in front. One that is damaged is made again.
		$text   = is_file( $file ) ? (string) file_get_contents( $file ) : '';
		$stored = hash( 'sha256', substr( $text, 64 ) ) === substr( $text, 0, 64 ) ? unserialize( substr( $text, 64 ), array( 'allowed_classes' => array( StoredTree::class ) ) ) : null;
		if ( $stored instanceof StoredTree ) {
			return $stored;
		}
		$result = $this->converter->convert( $commit, $table, $this->workshop->objects );
		$stored = new StoredTree( $this->workshop->objects->tree( $result->files ), $result->paths, $result->proposed, $result->broken );
		$text   = serialize( $stored );
		Files::write( $file, hash( 'sha256', $text ) . $text );
		return $stored;
	}

	/**
	 * Core paths of the files that core does not carry. They come in with the history, and the import's last commit removes them.
	 *
	 * @param StoredTree $stored The converted extension.
	 * @return list<string>
	 */
	public function removed( StoredTree $stored ): array {
		return array_values( array_filter( $stored->paths, fn( string $path ): bool => $this->tool->layout->is_removed( $path ), ARRAY_FILTER_USE_KEY ) );
	}

	/**
	 * The tree without them.
	 *
	 * @param StoredTree $stored The converted extension.
	 */
	public function carried( StoredTree $stored ): string {
		return $this->workshop->objects->tree( array_diff_key( $this->workshop->git->files( $stored->tree ), array_flip( $this->removed( $stored ) ) ) );
	}

	/**
	 * Converts the commits that are not in the store yet, several at a time, each in its own PHP process.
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
			$processes[] = proc_open( array( PHP_BINARY, "{$this->tool->folder}/bin/woopayments-port", 'import', "--extension={$this->tool->clone_of_the_extension()->git->directory}", '--only-convert', ...$share ), array( $nowhere, $nowhere, $nowhere ), $pipes );
		}
		// A process that fails leaves its commit out of the store. The caller then converts that commit itself and meets the reason.
		$told = time();
		while ( array_filter( $processes, static fn( $process ): bool => is_resource( $process ) && proc_get_status( $process )['running'] ) ) {
			usleep( 100000 );
			if ( time() - $told >= 30 ) {
				$told = time();
				$left = count( array_filter( $missing, fn( string $commit ): bool => ! is_file( $this->file( $commit, $table ) ) ) );
				fwrite( STDERR, ( count( $missing ) - $left ) . ' of ' . count( $missing ) . " extension commits converted.\n" );
			}
		}
	}

	/**
	 * Where a result is stored. The name covers everything the result depends on.
	 *
	 * @param string    $commit Extension commit.
	 * @param NameTable $table  The names.
	 */
	private function file( string $commit, NameTable $table ): string {
		$this->version ??= $this->version();

		$folder = "{$this->workshop->folder}/converted/$this->version-" . $table->fingerprint();
		if ( ! is_dir( $folder ) ) {
			mkdir( $folder, 0777, true );
		}
		return "$folder/$commit";
	}

	/**
	 * A short hash of everything that decides a result, besides the commit and the names.
	 */
	private function version(): string {
		$files = array();
		foreach ( self::DECIDES as $name ) {
			$path    = "{$this->tool->folder}/$name";
			$entries = is_dir( $path ) ? iterator_to_array( new \RecursiveIteratorIterator( new \RecursiveDirectoryIterator( $path, \FilesystemIterator::SKIP_DOTS | \FilesystemIterator::CURRENT_AS_PATHNAME ) ), false ) : array( $path );
			array_push( $files, ...array_filter( $entries, 'is_string' ) );
		}
		sort( $files, SORT_STRING );
		$hashes = array_map( static fn( string $file ): string => $file . hash_file( 'sha256', $file ), $files );
		return substr( hash( 'sha256', PHP_VERSION . $this->tool->scripts->version() . implode( "\n", $hashes ) ), 0, 12 );
	}

	/**
	 * How many processes to run at once: half of the machine's processors, and at most 8, because each one needs about 1 GB.
	 */
	private static function processors(): int {
		$count = (int) shell_exec( 'getconf _NPROCESSORS_ONLN 2>/dev/null' );
		return max( 2, min( 8, intdiv( $count, 2 ) ) );
	}
}
