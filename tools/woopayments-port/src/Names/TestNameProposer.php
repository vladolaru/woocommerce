<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Names;

use Automattic\WooCommerce\WooPaymentsPort\Rewrite\ClassDeclaration;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\ExtensionTree;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\PhpName;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;

/**
 * Names the test classes that have no row in the name table yet. A test is named after the class it tests, which its file name
 * tells: `tests/unit/admin/test-class-wc-payments-admin-menu.php` tests the class in `includes/admin/class-wc-payments-admin.php`,
 * and what is left of the name, `menu`, goes behind it: `Admin\AdminMenuTest`.
 */
final class TestNameProposer {

	/**
	 * Takes the settings.
	 *
	 * @param string $tests The namespace of the tests.
	 */
	public function __construct( private readonly string $tests ) {
	}

	/**
	 * Names one class in each test file that has no row.
	 *
	 * @param ExtensionTree $tree  The extension.
	 * @param NameTable     $table The names already given, also those of the product classes.
	 * @return array<string, array{name: string, file: string, how: string}> New rows, keyed by old name.
	 */
	public function propose( ExtensionTree $tree, NameTable $table ): array {
		$rows  = array();
		$taken = array_change_key_case( array_flip( $table->rows ) );
		$files = array_column( $tree->classes, 'name', 'path' );
		foreach ( $tree->tests as $path => $classes ) {
			$old = array_map( static fn( ClassDeclaration $declared ): string => $declared->name, $classes );
			if ( array_intersect_key( array_flip( $old ), $table->rows ) ) {
				continue;
			}
			$tests = array_values( array_filter( $old, static fn( string $name ): bool => 1 === preg_match( '/Tests?$|^Test_/', PhpName::short( $name ) ) ) );
			$tests = $tests ? $tests : $old;
			$new   = 1 === count( $tests ) ? $this->name( $path, $files, $table ) : null;
			if ( null === $new || isset( $taken[ strtolower( $new ) ] ) ) {
				throw new Stopped( "$path: " . ( null === $new ? 'the rules cannot tell which class this tests' : "the rules give this test the name $new, which {$taken[ strtolower( $new ) ]} already has" ) . ', so it has no place in core\'s test layout. ' . NameTable::BY_HAND );
			}
			$taken[ strtolower( $new ) ] = $tests[0];
			$rows[ $tests[0] ]           = array(
				'name' => $new,
				'file' => $path,
				'how'  => 'rules',
			);
		}
		ksort( $rows, SORT_STRING );
		return $rows;
	}

	/**
	 * The new name of a test, or null when its file name does not lead to one class.
	 *
	 * @param string                $path  The test file.
	 * @param array<string, string> $files The product classes, keyed by their file.
	 * @param NameTable             $table The names of the product classes.
	 */
	public function name( string $path, array $files, NameTable $table ): ?string {
		if ( 1 !== preg_match( '~^tests/unit/(.*/)?(?:test-((?:class|trait|interface)-)(.+)|([^/]+)Test)\.php$~D', $path, $parts, PREG_UNMATCHED_AS_NULL ) ) {
			return null;
		}
		$words = null === $parts[3] ? array( (string) $parts[4] ) : explode( '-', $parts[3] );
		$files = array_change_key_case( $files );
		for ( $count = count( $words ); $count > 0; $count-- ) {
			$start = implode( '-', array_slice( $words, 0, $count ) );
			$class = $this->tested( (string) $parts[1], array( "$parts[2]$start.php", self::camel( $start ) . '.php' ), $files );
			if ( null !== $class ) {
				return "\\$this->tests\\" . $table->name( $class ) . self::camel( implode( '-', array_slice( $words, $count ) ) ) . 'Test';
			}
		}
		return null;
	}

	/**
	 * The class in a file with one of these names: in the folder that the test's folder stands for, else in the only file of
	 * the extension with that name.
	 *
	 * @param string                $folder The test's folder below tests/unit/, with a slash behind it.
	 * @param list<string>          $names  File names.
	 * @param array<string, string> $files  The product classes, keyed by their file in lowercase.
	 */
	private function tested( string $folder, array $names, array $files ): ?string {
		foreach ( $names as $name ) {
			foreach ( array( "includes/$folder$name", "$folder$name" ) as $path ) {
				if ( isset( $files[ strtolower( $path ) ] ) ) {
					return $files[ strtolower( $path ) ];
				}
			}
			$same = array_filter( $files, static fn( string $path ): bool => basename( $path ) === strtolower( $name ), ARRAY_FILTER_USE_KEY );
			if ( 1 === count( $same ) ) {
				return array_values( $same )[0];
			}
		}
		return null;
	}

	/**
	 * A name with dashes as one word: `fraud-metadata` is `FraudMetadata`.
	 *
	 * @param string $name The name.
	 */
	private static function camel( string $name ): string {
		return str_replace( ' ', '', ucwords( strtr( $name, '-_', '  ' ) ) );
	}
}
