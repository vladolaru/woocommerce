<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Names;

use Automattic\WooCommerce\WooPaymentsPort\Config;
use Automattic\WooCommerce\WooPaymentsPort\Git\Git;
use Automattic\WooCommerce\WooPaymentsPort\Json;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\ClassDeclaration;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\ExtensionTree;
use Automattic\WooCommerce\WooPaymentsPort\Schema;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;

/**
 * The reviewed names: old class name to new name, relative to the built-in's namespace.
 *
 * The rows are spread over the data/name-table*.json files: the main table, and one small file for each later addition.
 * Each row also says which file the class was in and how it got its name; that is for the people who review it.
 */
final class NameTable {

	/** How the name of a file begins that a port adds. The import has none of these. */
	private const FROM_PORTS = 'name-table-pr-';

	/** What `how` says in the row of a class that core leaves out. Such a row has no name. */
	public const LEFT_OUT = 'left out';

	/** What to do when the rules find no usable name. */
	public const BY_HAND = 'Name it by hand: put a row for it into data/name-table.json, with "how" set to "by hand" and the reason in "why", and commit the file. A test class goes into data/name-table-tests.json, with its full name behind a backslash. For a port, that goes into trunk first, in a pull request of its own, so that someone reviews the name by itself: `verify` takes the names from the commit that it checks, and only lists them. Then run the command again.';

	/**
	 * Holds the rows.
	 *
	 * @param array<string, string> $rows     New names keyed by old name.
	 * @param list<string>          $waiting  The product classes whose row does not say that someone approved the name. Tests are left
	 *                                        out: their names can change later.
	 * @param array<string, true>   $left_out The classes whose row says that core leaves them out, as keys.
	 */
	public function __construct( public readonly array $rows, public readonly array $waiting = array(), public readonly array $left_out = array() ) {
	}

	/**
	 * Whether a file of the data folder is a part of the table.
	 *
	 * @param string $name Its path in the data folder.
	 */
	public static function is_part( string $name ): bool {
		return 1 === preg_match( '/^name-table[^\/]*\.json$/D', $name );
	}

	/**
	 * Whether a file of the data folder has the rows of a port.
	 *
	 * @param string $name Its path in the data folder.
	 */
	public static function is_from_a_port( string $name ): bool {
		return self::is_part( $name ) && str_starts_with( $name, self::FROM_PORTS );
	}

	/**
	 * The file for the rows of one port.
	 *
	 * @param string $port What the port is called.
	 */
	public static function file_of_a_port( string $port ): string {
		return self::FROM_PORTS . "$port.json";
	}

	/**
	 * Reads the table from the files in the tooling folder.
	 *
	 * @param string $folder   The data folder.
	 * @param Config $settings The config/rewriter.json file.
	 */
	public static function from_folder( string $folder, Config $settings ): self {
		$texts = array();
		foreach ( array_map( 'strval', (array) scandir( $folder ) ) as $name ) {
			if ( self::is_part( $name ) ) {
				$texts[ $name ] = (string) file_get_contents( "$folder/$name" );
			}
		}
		return self::from_texts( $texts, $settings );
	}

	/**
	 * Reads the table as a core commit has it, so a port and its later check use the same names.
	 *
	 * @param Git    $git      Repository that holds the commit.
	 * @param string $commit   Core commit.
	 * @param string $folder   Path of the data folder in core.
	 * @param Config $settings The config/rewriter.json file.
	 */
	public static function from_commit( Git $git, string $commit, string $folder, Config $settings ): self {
		$ids = array();
		foreach ( $git->files( $commit, array( "$folder/" ) ) as $path => $file ) {
			$name = substr( $path, strlen( "$folder/" ) );
			if ( self::is_part( $name ) ) {
				$ids[ $name ] = $file['id'];
			}
		}
		$contents = $ids ? $git->blobs( array_values( $ids ) ) : array();
		return self::from_texts( array_map( static fn( string $id ): string => $contents[ $id ], $ids ), $settings );
	}

	/**
	 * Merges the files into one table. Two files may repeat a row, because two ports made side by side can both need it.
	 *
	 * @param array<string, string> $texts    File contents keyed by file name.
	 * @param Config                $settings The config/rewriter.json file.
	 */
	private static function from_texts( array $texts, Config $settings ): self {
		$root  = $settings->text( 'namespace' );
		$tests = '\\' . $settings->text( 'test_namespace' ) . '\\';
		if ( ! isset( $texts['name-table.json'] ) ) {
			throw new Stopped( 'The name table (data/name-table.json) is not there. Is the tooling folder committed?' );
		}
		ksort( $texts, SORT_STRING );
		$rows     = array();
		$from     = array();
		$waiting  = array();
		$left_out = array();
		foreach ( $texts as $file => $text ) {
			$content = Json::decode( $text, $file );
			Schema::check( $file, $content );
			if ( ( $content['root'] ?? null ) !== $root || ! is_array( $content['classes'] ?? null ) ) {
				throw new Stopped( "$file must have \"root\" set to $root, and \"classes\"." );
			}
			foreach ( $content['classes'] as $old => $row ) {
				$new = is_array( $row ) ? $row['name'] ?? null : null;
				if ( is_array( $row ) && self::LEFT_OUT === $row['how'] && null === $new ) {
					$left_out[ (string) $old ] = true;
					continue;
				}
				if ( ! is_string( $new ) || 1 !== preg_match( '/^\\\\?[A-Za-z_]\w*(\\\\[A-Za-z_]\w*)*$/D', $new ) ) {
					throw new Stopped( "$file: the new name of $old is not a class name." );
				}
				if ( isset( $rows[ $old ] ) && $rows[ $old ] !== $new ) {
					throw new Stopped( "Two files name $old differently: $from[$old] says $rows[$old], $file says $new. A name in a merged commit cannot change, so correct the newer file." );
				}
				$rows[ (string) $old ] = $new;
				$from[ (string) $old ] = $file;
				if ( true !== ( $row['approved'] ?? null ) && ! str_starts_with( $new, $tests ) ) {
					$waiting[ (string) $old ] = true;
				}
			}
		}
		return new self( $rows, array_map( 'strval', array_keys( $waiting ) ), $left_out );
	}

	/**
	 * The text of a table file: one line for each class, so a change to a name is a change to one line.
	 *
	 * @param string                                                        $root   The namespace the new names are relative to.
	 * @param string                                                        $source Where the classes come from, for the reader.
	 * @param array<string, array{name: string, file: string, how: string}> $rows   The rows, keyed by old name.
	 */
	public static function file( string $root, string $source, array $rows ): string {
		$encode = static fn( mixed $value ): string => json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR );
		$lines  = array();
		foreach ( $rows as $old => $row ) {
			$cells   = array_map( static fn( string $name, mixed $value ): string => $encode( $name ) . ': ' . $encode( $value ), array_keys( $row ), $row );
			$lines[] = "\t\t" . $encode( $old ) . ': { ' . implode( ', ', $cells ) . ' }';
		}
		return "{\n\t\"root\": " . $encode( $root ) . ",\n\t\"source\": " . $encode( $source ) . ",\n\t\"classes\": {\n" . implode( ",\n", $lines ) . "\n\t}\n}\n";
	}

	/**
	 * The new name of a class.
	 *
	 * @param string $old Old name.
	 */
	public function name( string $old ): string {
		return $this->rows[ $old ] ?? throw new Stopped( "The class $old has no row in the name table." );
	}

	/**
	 * The classes of a tree that have no row yet.
	 *
	 * @param ExtensionTree $tree The extension.
	 * @return list<ClassDeclaration>
	 */
	public function missing( ExtensionTree $tree ): array {
		return array_values( array_filter( $tree->classes, fn( ClassDeclaration $declared ): bool => ! isset( $this->rows[ $declared->name ] ) ) );
	}

	/**
	 * A table with more rows.
	 *
	 * @param array<string, array{name: string, file: string, how: string}> $rows The new rows, keyed by old name.
	 */
	public function with( array $rows ): self {
		return new self( $this->rows + array_column( array_map( static fn( string $old, array $row ): array => array( $old, $row['name'] ), array_keys( $rows ), $rows ), 1, 0 ), left_out: $this->left_out );
	}

	/**
	 * Stops when the table and the list of files that core leaves out say different things about a class.
	 *
	 * @param ExtensionTree $tree The extension.
	 */
	public function must_agree( ExtensionTree $tree ): void {
		foreach ( $tree->left_out as $class ) {
			if ( ! isset( $this->left_out[ $class->name ] ) ) {
				$row = json_encode( $class->name ) . ': { "file": "' . $class->path . '", "how": "' . self::LEFT_OUT . '" }';
				throw new Stopped( "Core leaves out $class->path (\"removed_from_core\" in config/layout.json), and the name table must say so. The row of its class in data/name-table.json has to be:\n$row" );
			}
		}
		foreach ( $tree->classes as $class ) {
			if ( isset( $this->left_out[ $class->name ] ) ) {
				throw new Stopped( "The name table says that core leaves out $class->name, but core gets $class->path. Add the file to \"removed_from_core\" in config/layout.json, or give the class a name in the table." );
			}
		}
	}

	/**
	 * A short hash of the rows.
	 */
	public function fingerprint(): string {
		$rows = $this->rows;
		ksort( $rows, SORT_STRING );
		return substr( hash( 'sha256', serialize( $rows ) ), 0, 12 );
	}
}
