<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Names;

use Automattic\WooCommerce\WooPaymentsPort\Git\Git;
use Automattic\WooCommerce\WooPaymentsPort\Json;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\ClassDeclaration;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\ExtensionTree;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;

/**
 * The reviewed names: old class name to new name, relative to the built-in's namespace.
 *
 * The rows are spread over the data/name-table*.json files: the main table, and one small file for each later addition.
 * Each row also says which file the class was in and how it got its name; that is for the people who review it.
 */
final class NameTable {

	/**
	 * Holds the rows.
	 *
	 * @param array<string, string> $rows New names keyed by old name.
	 */
	public function __construct( public readonly array $rows ) {
	}

	/**
	 * Reads the table from the files in the tooling folder.
	 *
	 * @param string $folder The data folder.
	 * @param string $root   The namespace the new names are relative to.
	 */
	public static function from_folder( string $folder, string $root ): self {
		$texts = array();
		foreach ( (array) glob( "$folder/name-table*.json" ) as $file ) {
			$texts[ basename( (string) $file ) ] = (string) file_get_contents( (string) $file );
		}
		return self::from_texts( $texts, $root );
	}

	/**
	 * Reads the table as a core commit has it, so a port and its later check use the same names.
	 *
	 * @param Git    $git    Repository that holds the commit.
	 * @param string $commit Core commit.
	 * @param string $folder Path of the data folder in core.
	 * @param string $root   The namespace the new names are relative to.
	 */
	public static function from_commit( Git $git, string $commit, string $folder, string $root ): self {
		$ids = array();
		foreach ( $git->files( $commit, array( "$folder/" ) ) as $path => $file ) {
			if ( 1 === preg_match( '/^name-table.*\.json$/', basename( $path ) ) ) {
				$ids[ basename( $path ) ] = $file['id'];
			}
		}
		$contents = $ids ? $git->blobs( array_values( $ids ) ) : array();
		return self::from_texts( array_map( static fn( string $id ): string => $contents[ $id ], $ids ), $root );
	}

	/**
	 * Merges the files into one table. Two files may repeat a row, because two ports made side by side can both need it.
	 *
	 * @param array<string, string> $texts File contents keyed by file name.
	 * @param string                $root  The namespace the new names are relative to.
	 */
	private static function from_texts( array $texts, string $root ): self {
		if ( ! isset( $texts['name-table.json'] ) ) {
			throw new Stopped( 'The name table (data/name-table.json) is not there. Is the tooling folder committed?' );
		}
		ksort( $texts, SORT_STRING );
		$rows = array();
		$from = array();
		foreach ( $texts as $file => $text ) {
			$content = Json::decode( $text, $file );
			if ( ( $content['root'] ?? null ) !== $root || ! is_array( $content['classes'] ?? null ) ) {
				throw new Stopped( "$file must have \"root\" set to $root, and \"classes\"." );
			}
			foreach ( $content['classes'] as $old => $row ) {
				$new = is_array( $row ) ? $row['name'] ?? null : null;
				if ( ! is_string( $new ) || 1 !== preg_match( '/^[A-Za-z_]\w*(\\\\[A-Za-z_]\w*)*$/D', $new ) ) {
					throw new Stopped( "$file: the new name of $old is not a class name." );
				}
				if ( isset( $rows[ $old ] ) && $rows[ $old ] !== $new ) {
					throw new Stopped( "Two files name $old differently: $from[$old] says $rows[$old], $file says $new. A name in a merged commit cannot change, so correct the newer file." );
				}
				$rows[ (string) $old ] = $new;
				$from[ (string) $old ] = $file;
			}
		}
		return new self( $rows );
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
			$cells = array();
			foreach ( $row as $name => $value ) {
				$cells[] = $encode( $name ) . ': ' . $encode( $value );
			}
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
		return new self( $this->rows + array_column( array_map( static fn( string $old, array $row ): array => array( $old, $row['name'] ), array_keys( $rows ), $rows ), 1, 0 ) );
	}

	/**
	 * A short hash of the rows.
	 */
	public function fingerprint(): string {
		$rows = $this->rows;
		ksort( $rows, SORT_STRING );
		return substr( hash( 'sha256', Json::encode( $rows ) ), 0, 12 );
	}
}
