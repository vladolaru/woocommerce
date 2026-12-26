<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\Unit;

use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\TinyExtension;
use PHPUnit\Framework\TestCase;

/**
 * The names and places of the extension's tests in core's test layout.
 */
final class TestNamesTest extends TestCase {

	/** The namespace of the tests in core. */
	private const SPACE = 'Automattic\\WooCommerce\\Tests\\Internal\\WooPayments\\';

	/** Where they are in core. */
	private const FOLDER = 'plugins/woocommerce/tests/php/src/Internal/WooPayments/';

	/**
	 * A test file, the class in it, and its new name below the namespace of the tests.
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public static function names(): array {
		return array(
			'in the same folder'                     => array( 'tests/unit/test-class-wc-payments-payout.php', 'WC_Payments_Payout_Test', 'PayoutTest' ),
			'one aspect of a class'                  => array( 'tests/unit/test-class-wc-payments-payout-fee-lines.php', 'Any_Test', 'PayoutFeeLinesTest' ),
			'the longest name wins'                  => array( 'tests/unit/test-class-wc-payments-payout-extra.php', 'Any_Test', 'Admin\\PayoutExtraTest' ),
			'with a namespace, in src'               => array( 'tests/unit/src/Internal/Service/ThingServiceTest.php', 'WCPay\\Tests\\Internal\\Service\\ThingServiceTest', 'Service\\ThingServiceTest' ),
			'the class file is named like the class' => array( 'tests/unit/service/test-class-thing-service.php', 'Test_Thing', 'Service\\ThingServiceTest' ),
			'includes/ goes before another folder'   => array( 'tests/unit/twice/test-class-wc-payments-twin.php', 'Any_Test', 'Twice\\TwinTest' ),
			'the only file with that name'           => array( 'tests/unit/elsewhere/test-class-wc-payments-payout.php', 'Any_Test', 'PayoutTest' ),
		);
	}

	/**
	 * The rules name a test after the class that its file name leads to, and its place follows from the name.
	 *
	 * @dataProvider names
	 * @param string $path  The test file.
	 * @param string $old_class The class in it.
	 * @param string $new_class The new name.
	 */
	public function test_names( string $path, string $old_class, string $new_class ): void {
		$result = $this->with_a_test( $path, $old_class );
		$place  = self::FOLDER . str_replace( '\\', '/', $new_class ) . '.php';
		$this->assertSame( $place, $result->paths[ $path ] );
		$this->assertSame( '\\' . self::SPACE . $new_class, $result->proposed[ $old_class ]['name'] );
		$parts = explode( '\\', self::SPACE . $new_class );
		$short = array_pop( $parts );
		$this->assertStringContainsString( 'namespace ' . implode( '\\', $parts ) . ';', $result->written[ $place ]['text'] );
		$this->assertStringContainsString( "\nclass $short extends \\WC_Unit_Test_Case {", str_replace( 'extends WC_Unit', 'extends \\WC_Unit', $result->written[ $place ]['text'] ) );
		// Tests get no old name: nothing outside looks for them.
		$this->assertStringNotContainsString( 'class_alias', $result->written[ $place ]['text'] );
		$this->assertStringNotContainsString( $short, $result->written['plugins/woocommerce/src/Internal/WooPayments/Legacy/OldNames.php']['text'] );
	}

	/**
	 * Test files that the rules cannot name, and a part of what the tool says.
	 *
	 * @return array<string, array{string, string, string}>
	 */
	public static function stops(): array {
		return array(
			'no class with that name'      => array( 'tests/unit/test-class-nothing.php', 'Nothing_Test', 'cannot tell which class this tests' ),
			'a helper'                     => array( 'tests/unit/helpers/class-wc-payments-payout.php', 'WC_Helper_New', 'cannot tell which class this tests' ),
			'a file name of no known form' => array( 'tests/unit/new.php', 'New_Test', 'cannot tell which class this tests' ),
			'a name that is taken'         => array( 'tests/unit/z/test-class-wc-payments-account.php', 'Other_Test', 'AccountTest, which WC_Payments_Account_Test already has' ),
		);
	}

	/**
	 * The tool stops instead, and says what to do.
	 *
	 * @dataProvider stops
	 * @param string $path  The test file.
	 * @param string $old_class The class in it.
	 * @param string $words What the tool says.
	 */
	public function test_stops( string $path, string $old_class, string $words ): void {
		$this->expectException( Stopped::class );
		$this->expectExceptionMessageMatches( '~^' . preg_quote( $path, '~' ) . ': .*' . preg_quote( $words, '~' ) . '.*Name it by hand~s' );
		$this->with_a_test( $path, $old_class );
	}

	/**
	 * With a row in the name table, all of them have a place.
	 *
	 * @dataProvider stops
	 * @param string $path  The test file.
	 * @param string $old_class The class in it.
	 */
	public function test_a_row_settles_it( string $path, string $old_class ): void {
		$this->assertSame( self::FOLDER . 'Helpers/Settled.php', $this->with_a_test( $path, $old_class, array( $old_class => '\\' . self::SPACE . 'Helpers\\Settled' ) )->paths[ $path ] );
	}

	/**
	 * Two new tests cannot get one name, and the rows come in the order of the old names.
	 */
	public function test_two_new_tests(): void {
		$double = array(
			'tests/unit/test-class-wc-payments-account-b.php' => "<?php\nclass Z_Test {}\n",
			'tests/unit/test-class-wc-payments-account-c.php' => "<?php\nclass A_Test {}\n",
		);
		$rows   = TinyExtension::rewrite( $double )->proposed;
		$this->assertSame( array( 'A_Test', 'Z_Test' ), array_keys( $rows ) );
		$this->assertSame( 'rules', $rows['A_Test']['how'] );
		$this->expectException( Stopped::class );
		$this->expectExceptionMessage( 'AccountBTest, which Z_Test already has' );
		TinyExtension::rewrite( $double + array( 'tests/unit/z/test-class-wc-payments-account-b.php' => "<?php\nclass Y_Test {}\n" ) );
	}

	/**
	 * A test names a class of its own file as a text, and calls a function that stands next to a class in a namespace.
	 */
	public function test_names_in_a_test(): void {
		$path   = 'tests/unit/test-class-wc-payments-account-b.php';
		$result = TinyExtension::rewrite( array( $path => "<?php\nnamespace WCPay\\Tests;\nfunction one() {}\nclass Double {}\nclass B_Test {\n\tfunction a() {\n\t\tone();\n\t\treturn is_a( \$this, 'WCPay\\Tests\\Double' );\n\t}\n}\n" ) );
		$this->assertStringContainsString( "is_a( \$this, 'Automattic\\WooCommerce\\Tests\\Internal\\WooPayments\\Double' )", $result->written[ self::FOLDER . 'AccountBTest.php' ]['text'] );
	}

	/**
	 * A stand-in for a class of another plugin moves and keeps its name, and so do the files that tests read.
	 */
	public function test_what_only_moves(): void {
		$files  = array(
			'tests/fixtures/captured-payments/fx.json' => 'fixtures/captured-payments/fx.json',
			'tests/unit/fixtures/report.php'           => 'fixtures/unit/report.php',
			'tests/unit/test-data/ip.json'             => 'fixtures/test-data/ip.json',
		);
		$result = TinyExtension::rewrite( array_map( static fn(): string => "<?php\nclass WC_Subscriptions {}\n", array_filter( $files, static fn( string $path ): bool => 'tests/unit/fixtures/report.php' !== $path, ARRAY_FILTER_USE_KEY ) ) + array( 'tests/unit/fixtures/report.php' => "<?php\nreturn 1;\n" ) );
		foreach ( $files as $path => $place ) {
			$this->assertSame( self::FOLDER . $place, $result->paths[ $path ] );
			$this->assertArrayHasKey( self::FOLDER . $place, $result->kept );
		}
		// Core's autoloader for development reads every class below tests/php/src/, so the stand-ins must not be there.
		$stubs  = array(
			'tests/unit/helpers/class-wc-helper-subscriptions.php' => 'Stubs/class-wc-helper-subscriptions.php',
			'tests/fixtures/child-processes/hooks.php' => 'child-processes/hooks.php',
		);
		$result = TinyExtension::rewrite( array_map( static fn(): string => "<?php\nclass WC_Subscriptions {}\n", $stubs ) );
		foreach ( $stubs as $path => $place ) {
			$this->assertSame( "plugins/woocommerce/tests/php/helpers/WooPayments/$place", $result->paths[ $path ] );
		}
	}

	/**
	 * The small extension with three more classes and one more test.
	 *
	 * @param string                $path      The test file.
	 * @param string                $old_class The class in it.
	 * @param array<string, string> $names     Rows of the name table.
	 */
	private function with_a_test( string $path, string $old_class, array $names = array() ): \Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rewritten {
		$parts = explode( '\\', $old_class );
		$short = array_pop( $parts );
		return TinyExtension::rewrite(
			array(
				'includes/class-wc-payments-payout.php' => "<?php\nclass WC_Payments_Payout {}\n",
				'includes/admin/class-wc-payments-payout-extra.php' => "<?php\nclass WC_Payments_Payout_Extra {}\n",
				'includes/twice/class-wc-payments-twin.php' => "<?php\nclass WC_Payments_Twin {}\n",
				'src/twice/class-wc-payments-twin.php'  => "<?php\nclass WC_Payments_Other_Twin {}\n",
				'src/Internal/Service/ThingService.php' => "<?php\nnamespace WCPay\\Internal\\Service;\nclass ThingService {}\n",
				$path                                   => "<?php\n" . ( $parts ? 'namespace ' . implode( '\\', $parts ) . ";\n" : '' ) . "class $short extends \\WP_UnitTestCase {}\n",
			),
			$names
		);
	}
}
