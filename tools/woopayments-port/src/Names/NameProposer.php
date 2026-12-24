<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Names;

use Automattic\WooCommerce\WooPaymentsPort\Config;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\ClassDeclaration;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Layout;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\PhpName;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;

/**
 * The written rules that turn an extension class name into a core-style one. They named most classes in the name table, and
 * they name each class that a later pull request adds. The lists they use are in config/names.json.
 */
final class NameProposer {

	/** Words that cannot be part of a name in PHP. */
	private const RESERVED = 'abstract and array as break callable case catch class clone const continue declare default do echo else elseif empty enddeclare endfor endforeach endif endswitch endwhile enum eval exit extends final finally fn for foreach function global goto if implements include instanceof insteadof interface isset list match namespace new or print private protected public readonly require return static switch throw trait try unset use var while xor yield self parent int float bool string true false null void iterable object mixed never';

	/** What to do when the rules find no usable name. */
	private const BY_HAND = 'Name it by hand: put its row in a new data/name-table-*.json file, with "how" set to "by hand" and the reason in "why", commit the file and run the command again.';

	/**
	 * Takes the settings.
	 *
	 * @param Config       $config         The config/names.json file.
	 * @param Layout       $layout         The folders.
	 * @param list<string> $old_namespaces The extension's own top namespaces.
	 */
	public function __construct(
		private readonly Config $config,
		private readonly Layout $layout,
		private readonly array $old_namespaces,
	) {
	}

	/**
	 * The new name of a class, relative to the built-in's namespace.
	 *
	 * @param ClassDeclaration $declared The class.
	 */
	public function name( ClassDeclaration $declared ): string {
		$old   = PhpName::short( $declared->name );
		$space = $this->old_space( $declared );
		$space = str_starts_with( $space, 'Internal\\' ) ? substr( $space, 9 ) : $space;
		foreach ( $this->config->rows( 'folder_namespaces' ) as $row ) {
			if ( $row->text( 'folder' ) === $this->old_space( $declared ) ) {
				$space = $row->text( 'namespace' );
			}
		}
		if ( str_starts_with( $old, 'WC_REST_' ) && ! str_starts_with( $space, 'RestApi' ) ) {
			$space = 'RestApi';
		}
		$name = PhpName::join( $space, $this->short_name( $old ) );
		foreach ( explode( '\\', $name ) as $part ) {
			if ( in_array( strtolower( $part ), explode( ' ', self::RESERVED ), true ) || str_contains( $part, '_' ) ) {
				throw new Stopped( "The rules give $declared->name the name $name, which core cannot use. " . self::BY_HAND );
			}
		}
		return $name;
	}

	/**
	 * Names the classes that have no row yet.
	 *
	 * @param list<ClassDeclaration> $classes The classes.
	 * @param NameTable              $table   The names already given.
	 * @return array<string, array{name: string, file: string, how: string}> New rows, keyed by old name.
	 */
	public function propose( array $classes, NameTable $table ): array {
		$rows  = array();
		$taken = array_change_key_case( array_flip( $table->rows ) );
		foreach ( $classes as $class ) {
			$new = $this->name( $class );
			if ( isset( $taken[ strtolower( $new ) ] ) ) {
				throw new Stopped( "The rules give $class->name the name $new, which {$taken[ strtolower( $new ) ]} already has. " . self::BY_HAND );
			}
			$taken[ strtolower( $new ) ] = $class->name;
			$rows[ $class->name ]        = array(
				'name' => $new,
				'file' => $class->path,
				'how'  => 'rules',
			);
		}
		ksort( $rows, SORT_STRING );
		return $rows;
	}

	/**
	 * The namespace a class has in the extension, or for a class without one, the namespace its folder stands for.
	 *
	 * @param ClassDeclaration $declared The class.
	 */
	private function old_space( ClassDeclaration $declared ): string {
		$space = PhpName::space( $declared->name );
		if ( '' === $space ) {
			$folder = substr( dirname( $declared->path ) . '/', strlen( (string) $this->layout->class_folder( $declared->path ) ) );
			return str_replace( array( '-', '_', '/' ), array( '', '', '\\' ), rtrim( ucwords( $folder, '-_/' ), '/' ) );
		}
		foreach ( $this->old_namespaces as $prefix ) {
			if ( 0 === stripos( "$space\\", "$prefix\\" ) ) {
				return ltrim( substr( $space, strlen( $prefix ) ), '\\' );
			}
		}
		throw new Stopped( "$declared->path: the class $declared->name is in a namespace that is not the extension's." );
	}

	/**
	 * The new short name: no prefix, no underscores, abbreviations as words, REST controllers ending in RestController.
	 *
	 * @param string $old Old short name.
	 */
	private function short_name( string $old ): string {
		if ( ! str_contains( $old, '_' ) ) {
			return $old;
		}
		$name  = (string) preg_replace( '/^WC_(REST_Payments_|REST_|Payments_)?/', '', $old, 1 );
		$words = explode( '_', str_starts_with( $old, 'WC_' ) && 1 === preg_match( '/^WC_(REST|Payments)_/', $old ) ? $name : $old );
		if ( str_starts_with( $old, 'WC_REST_' ) && 'Controller' === end( $words ) ) {
			array_splice( $words, -1, 0, 'Rest' );
		}
		if ( 'Notes' === $words[0] ) {
			$words[0] = 'Note';
		}
		foreach ( $this->config->rows( 'joined_words' ) as $row ) {
			$parts = $row->texts( 'words' );
			if ( array_slice( $words, 0, count( $parts ) ) === $parts ) {
				array_splice( $words, 0, count( $parts ), $row->text( 'as' ) );
			}
		}
		$special = $this->config->map( 'words' );
		return implode(
			'',
			array_map(
				static fn( string $word ): string => $special[ $word ] ?? ucfirst( strtoupper( $word ) === $word ? strtolower( $word ) : $word ),
				$words
			)
		);
	}
}
