<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\Unit;

use Automattic\WooCommerce\WooPaymentsPort\Json;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\UnclearCode;
use Automattic\WooCommerce\WooPaymentsPort\Schema;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\TinyExtension;
use PHPUnit\Framework\TestCase;

/**
 * The form of the files in config/ and data/.
 */
final class SchemaTest extends TestCase {

	/**
	 * Every file of the package has its form.
	 */
	public function test_the_files_of_the_package(): void {
		$files = array_merge( (array) glob( TinyExtension::PACKAGE . '/config/*.json' ), (array) glob( TinyExtension::PACKAGE . '/data/*.json' ) );
		$this->assertCount( 10, $files );
		foreach ( $files as $file ) {
			Schema::check( basename( (string) $file ), Json::read( (string) $file ) );
		}
	}

	/**
	 * Slips of the pen that could turn a check off, as text replacements in a small file that is right. ImportTest has the
	 * ones in what only the import reads.
	 *
	 * @return array<string, array{string, string, string, string}>
	 */
	public static function slips(): array {
		$table = 'name-table-pr-1.json';
		$lines = 'exceptions.json';
		return array(
			'approved: nothing'          => array( $table, '"approved": true', '"approved": null', '"approved" is null, and must be true.' ),
			'approved: a text'           => array( $table, '"approved": true', '"approved": "true"', '"approved" is "true", and must be true.' ),
			'approved: no'               => array( $table, '"approved": true', '"approved": false', '"approved" is false, and must be true.' ),
			'approved: a typing error'   => array( $table, '"approved": true', '"aproved": true', '"aproved": there is no such key here.' ),
			'how: another word'          => array( $table, '"how": "rules"', '"how": "Rules"', '"how" is "Rules", and must be rules or by hand.' ),
			'how: missing'               => array( $table, ', "how": "rules"', '', '"how" is missing.' ),
			'classes: a list'            => array( $table, '"classes": {', '"classes": [ 1 ], "x": {', '"classes" "0" must be an object.' ),
			'in_core: another word'      => array( $lines, '"in_core": "wrong"', '"in_core": "Wrong"', '"in_core" is "Wrong", and must be wrong or repair.' ),
			'in_core: a typing error'    => array( $lines, '"in_core": "wrong"', '"in core": "wrong"', '"in core": there is no such key here.' ),
			'a reason of spaces'         => array( $lines, '"reason": "Why."', '"reason": " "', '"paths" row 1 "reason" is " ", and must be text.' ),
			'a list with a typing error' => array( $lines, '"missing_names":', '"missing_name":', '"missing_names" is missing.' ),
			'a list that is an object'   => array( $lines, '"includes": []', '"includes": { "a": 1 }', '"includes" must be a list.' ),
			'the numbers as texts'       => array( 'pull-numbers.json', '"pulls": [ 1 ]', '"pulls": [ "1" ]', '"pulls" row 1 is "1", and must be number.' ),
		);
	}

	/**
	 * Each of them stops the tool.
	 *
	 * @dataProvider slips
	 * @param string $file    The file.
	 * @param string $right   What it says.
	 * @param string $wrong   What someone typed.
	 * @param string $message What the tool says about it.
	 */
	public function test_a_slip_stops_the_tool( string $file, string $right, string $wrong, string $message ): void {
		$lists = '"' . implode( '": [], "', array( 'code_in_class_files', 'includes', 'class_names', 'plain_texts', 'hook_callbacks', 'missing_names', 'text_domains', 'test_code', 'removable_conditions', 'leftover_comments' ) ) . '": []';
		$files = array(
			'name-table-pr-1.json' => '{ "root": "A", "source": "", "classes": { "B": { "name": "C", "file": "b.php", "how": "rules", "approved": true } } }',
			'exceptions.json'      => '{ "paths": [ { "file": "b.php", "line": "b();", "reason": "Why.", "in_core": "wrong" } ], ' . $lists . ' }',
			'pull-numbers.json'    => '{ "source": "A", "read": "never", "highest": 1, "count": 1, "pulls": [ 1 ] }',
		);
		Schema::check( $file, Json::decode( $files[ $file ], $file ) );
		$this->assertStringContainsString( $right, $files[ $file ] );
		$this->expectException( Stopped::class );
		$this->expectExceptionMessage( $message );
		Schema::check( $file, Json::decode( str_replace( $right, $wrong, $files[ $file ] ), $file ) );
	}

	/**
	 * A key twice, also deeper down, is not read. Colons and quotes inside texts are no keys.
	 */
	public function test_a_key_twice(): void {
		$this->assertSame(
			array(
				'a' => array( array( 'b' => 'a": "\\' ) ),
				'b' => 1,
			),
			Json::decode( '{"a":[{"b":"a\": \"\\\\"}],"b" : 1}', 'x' )
		);
		$this->expectException( Stopped::class );
		$this->expectExceptionMessage( 'x has the same key twice in one object' );
		Json::decode( '{"a":[{"b":1,"b":2}]}', 'x' );
	}

	/**
	 * The marks of the forms' own notation are never keys. Every object of every form is tried with each mark as a key, and with
	 * each of its own keys spelled with a mark.
	 */
	public function test_the_notation_is_no_key(): void {
		$forms = ( new \ReflectionClassConstant( Schema::class, 'FILES' ) )->getValue();
		$this->assertIsArray( $forms );
		$tried = 0;
		foreach ( $forms as $file => $form ) {
			$file .= 'name-table' === $file ? '.json' : '';
			$this->assertIsArray( $form );
			Schema::check( $file, (array) self::example( $form ) );
			foreach ( self::with_marks( $form ) as $key => $wrong ) {
				try {
					Schema::check( $file, (array) $wrong );
					$this->fail( "$file takes $key" );
				} catch ( Stopped $e ) {
					$this->assertStringContainsString( ': there is no such key here.', $e->getMessage(), "$file, $key" );
					++$tried;
				}
			}
		}
		$this->assertGreaterThan( 200, $tried );
	}

	/**
	 * Every list whose rows can say that a line is wrong in core is one that the check for the import reads.
	 */
	public function test_the_import_reads_every_list_that_can_stop_it(): void {
		$forms = ( new \ReflectionClassConstant( Schema::class, 'FILES' ) )->getValue();
		$this->assertIsArray( $forms );
		$this->assertIsArray( $forms['exceptions.json'] );
		$can = array_filter( $forms['exceptions.json'], static fn( mixed $form ): bool => str_contains( (string) json_encode( $form ), '"in_core' ) );
		$this->assertEqualsCanonicalizing( array_keys( UnclearCode::LISTS ), array_keys( $can ) );
		$this->assertSame( 0, substr_count( (string) json_encode( array_diff_key( $forms, array( 'exceptions.json' => 1 ) ) ), '"in_core' ), 'No other file has one.' );
	}

	/**
	 * A value that has a form.
	 *
	 * @param mixed $form The form.
	 */
	private static function example( mixed $form ): mixed {
		if ( is_array( $form ) ) {
			$value = array();
			foreach ( $form as $key => $inner ) {
				$value[ '[]' === $key ? 0 : ( '{}' === $key ? 'a' : rtrim( (string) $key, '?' ) ) ] = self::example( $inner );
			}
			return $value;
		}
		return match ( $form ) {
			'number'                => 1,
			'id'                    => str_repeat( 'a', 40 ),
			'true', 'true or false' => true,
			default                 => explode( '|', is_string( $form ) ? $form : '' )[0],
		};
	}

	/**
	 * The example, once for each way to put a mark into a key of one of its objects.
	 *
	 * @param mixed $form The form.
	 * @return \Generator<string, mixed> Keyed by the wrong key.
	 */
	private static function with_marks( mixed $form ): \Generator {
		if ( ! is_array( $form ) ) {
			return;
		}
		$good = (array) self::example( $form );
		foreach ( $form as $key => $inner ) {
			$name = '[]' === $key ? 0 : ( '{}' === $key ? 'a' : rtrim( (string) $key, '?' ) );
			foreach ( self::with_marks( $inner ) as $wrong => $value ) {
				yield "$name $wrong" => array( $name => $value ) + $good;
			}
		}
		if ( isset( $form['[]'] ) || isset( $form['{}'] ) ) {
			return; // A list has no keys, and an object with any keys has no wrong one.
		}
		foreach ( array( '?', '[]', '{}' ) as $mark ) {
			yield $mark => $good + array( $mark => 'a' );
			foreach ( $good as $name => $value ) {
				yield "$name$mark" => $good + array( "$name$mark" => $value );
			}
		}
	}

	/**
	 * The tool does not guess what a file with another name is.
	 */
	public function test_an_unknown_file(): void {
		$this->expectException( Stopped::class );
		$this->expectExceptionMessage( 'the tool does not know a file with this name' );
		Schema::check( 'other.json', array() );
	}
}
