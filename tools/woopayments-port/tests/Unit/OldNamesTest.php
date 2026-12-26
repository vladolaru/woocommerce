<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\Unit;

use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\TinyExtension;
use PHPUnit\Framework\TestCase;

/**
 * The generated class that keeps old names working, while it runs.
 */
final class OldNamesTest extends TestCase {

	/**
	 * An old name whose class has a parent that is not loaded: PHP says that it does not exist, as in the extension, and the
	 * request goes on. Once the parent is there, the name works. Any other error in the file still shows.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_a_parent_that_is_not_there(): void {
		define( 'BUILT_IN_RUNS', true );
		$file    = $this->load( "'Old_Retry' => 'New_Retry', 'Old_List' => 'New_List', 'Old_Broken' => 'New_Broken'," );
		$classes = array(
			'New_Retry'  => 'class New_Retry extends Their_Retry {}',
			'New_List'   => 'class New_List implements Their_List {}',
			'New_Broken' => 'throw new \Error( "Something else." );',
		);
		spl_autoload_register(
			static function ( string $name ) use ( $classes, $file ): void {
				if ( isset( $classes[ $name ] ) ) {
					file_put_contents( $file, "<?php\n$classes[$name]\n" );
					include $file;
				}
			}
		);
		( new \ReflectionMethod( 'Built_In\Old_Names', 'register' ) )->invoke( null );
		$this->assertFalse( class_exists( 'Old_Retry' ) );
		$this->assertFalse( class_exists( 'Old_List' ) );
		file_put_contents( $file, "<?php\nclass Their_Retry {}\ninterface Their_List {}\n" );
		include $file;
		$this->assertTrue( class_exists( 'Old_Retry' ) );
		$this->assertTrue( class_exists( 'Old_List' ) );
		$this->expectExceptionMessage( 'Something else.' );
		class_exists( 'Old_Broken' );
	}

	/**
	 * An autoloader that was there before and knows the old name too, such as the extension's, is not asked.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_it_answers_before_the_others(): void {
		define( 'BUILT_IN_RUNS', true );
		$this->load( "'Old_Account' => 'New_Account'," );
		spl_autoload_register(
			static function ( string $name ): void {
				if ( in_array( $name, array( 'Old_Account', 'New_Account' ), true ) ) {
					eval( "class $name {}" ); // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Two empty classes of this test.
				}
			}
		);
		( new \ReflectionMethod( 'Built_In\Old_Names', 'register' ) )->invoke( null );
		$this->assertTrue( is_a( 'Old_Account', 'New_Account', true ) );
	}

	/**
	 * Loads the class that the template makes.
	 *
	 * @param string $rows The rows of its map.
	 * @return string The file it came from.
	 */
	private function load( string $rows ): string {
		$code = strtr(
			(string) file_get_contents( TinyExtension::PACKAGE . '/templates/OldNames.php.template' ),
			array(
				'{{namespace}}'        => 'Built_In',
				'{{class}}'            => 'Old_Names',
				'{{runtime constant}}' => 'BUILT_IN_RUNS',
				'{{rows}}'             => $rows,
			)
		);
		$file = (string) tempnam( sys_get_temp_dir(), 'old-names' );
		file_put_contents( $file, $code );
		require $file;
		return $file;
	}
}
