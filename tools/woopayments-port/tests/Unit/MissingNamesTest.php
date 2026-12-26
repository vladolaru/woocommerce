<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\Unit;

use Automattic\WooCommerce\WooPaymentsPort\Config;
use Automattic\WooCommerce\WooPaymentsPort\Json;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\Folders;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\TinyExtension;
use PHPUnit\Framework\TestCase;

/**
 * Carried code that uses a name of the extension which no carried file declares.
 */
final class MissingNamesTest extends TestCase {

	/** Files that core does not carry. They declare one thing of each kind. */
	private const NOT_CARRIED = array(
		'includes/retired/functions.php' => "<?php\nfunction wcpay_renew() {}\ndefine( 'WCPAY_RENEWS', 1 );\nconst WCPAY_ALSO = 1;\n",
		'tests/fixtures/retired.php'     => "<?php\nclass WC_Payments_Account_Double {}\n",
		'packages/tool/class-helper.php' => "<?php\nnamespace WCPay\\Tool;\nclass Helper {}\n",
	);

	/**
	 * Code in a carried file, and what it uses that is missing, by line.
	 *
	 * @return array<string, array{string, string, array<int, string>}>
	 */
	public static function code(): array {
		$file   = 'includes/class-wc-payments.php';
		$class  = 'class WC_Payments_Retired';
		$method = static fn( string $code ): string => "<?php\nuse WC_Payments_Retired as Unused;\nclass WC_Payments {\n\t/** @var WC_Payments_Retired */\n\tfunction a( \$b ) {\n\t\t$code\n\t}\n}\n";
		return array(
			// A class that core removes.
			'a new object'                         => array( $file, $method( 'new WC_Payments_Retired();' ), array( 6 => $class ) ),
			'a trait or parent'                    => array( $file, "<?php\nclass WC_Payments extends WC_Payments_Retired {}\n", array( 2 => $class ) ),
			'an existence check'                   => array( $file, $method( "return class_exists( 'WC_Payments_Retired' );" ), array( 6 => $class ) ),
			'a member in a text'                   => array( $file, $method( "return defined( 'WC_Payments_Retired::A' );" ), array( 6 => $class ) ),
			'a hook callback'                      => array( $file, $method( "add_action( 'init', [ WC_Payments_Retired::class, 'a' ] );" ), array( 6 => $class ) ),
			// Others that are missing.
			'a class that the extension deleted'   => array( $file, "<?php\nuse WCPay\\Internal\\Service\\Level3Service;\nclass WC_Payments {\n\tfunction a( Level3Service \$b ) {}\n}\n", array( 4 => 'class WCPay\Internal\Service\Level3Service' ) ),
			'a class in a folder that stays out'   => array( $file, $method( 'new \WCPay\Tool\Helper();' ), array( 6 => 'class WCPay\Tool\Helper' ) ),
			'a deleted class with another prefix'  => array( $file, $method( 'new WC_REST_Payments_Gone_Controller();' ), array( 6 => 'class WC_REST_Payments_Gone_Controller' ) ),
			'a deleted class, known by its row'    => array( $file, $method( 'new Odd_Renewals();' ), array( 6 => 'class Odd_Renewals' ) ),
			'a class that only tests have'         => array( $file, $method( 'new WC_Payments_Test_Double();' ), array( 6 => 'class WC_Payments_Test_Double' ) ),
			'a class, in a test'                   => array( 'tests/unit/a.php', "<?php\nnew WC_Payments_Account_Double();\n", array( 2 => 'class WC_Payments_Account_Double' ) ),
			'a function'                           => array( $file, $method( 'return wcpay_renew();' ), array( 6 => 'function wcpay_renew' ) ),
			'a function as a callback'             => array( $file, $method( "add_action( 'init', 'wcpay_renew' );" ), array( 6 => 'function wcpay_renew' ) ),
			'two constants'                        => array(
				$file,
				$method( "return WCPAY_RENEWS;\n\t\treturn WCPAY_ALSO;" ),
				array(
					6 => 'constant WCPAY_RENEWS',
					7 => 'constant WCPAY_ALSO',
				),
			),
			// Not a missing name, or not one that does harm.
			'the real class of another plugin'     => array( $file, $method( "return class_exists( 'WC_Subscriptions' ) && WC_Subscriptions::\$b;" ), array() ),
			'an include that the rules delete'     => array( $file, $method( "require_once __DIR__ . '/retired/class-wc-payments-retired.php';\n\t\t\$b();" ), array() ),
			'a function that is still there'       => array( 'includes/b.php', "<?php\nfunction wcpay_renew() {}\nwcpay_renew();\nadd_action( 'init', 'wcpay_renew' );\n", array() ),
			'names that a store can declare'       => array( $file, $method( "return defined( 'WCPAY_RENEWS' ) && WCPAY_RENEWS && function_exists( 'wcpay_renew' ) ? wcpay_renew() : 1;" ), array() ),
			'a class that is gone, named by tests' => array( 'tests/unit/a.php', "<?php\nclass_exists( 'WC_Payments_Gone' );\n", array() ),
			'a class of the tests, in a test'      => array( 'tests/unit/a.php', "<?php\nnew WC_Payments_Test_Double();\n", array() ),
			'a function that tests declare too'    => array( 'includes/b.php', "<?php\nfunction wcpay_shared() {}\nWCPAY_Shared();\n", array() ),
			'a constant that is still there'       => array( 'includes/b.php', "<?php\nconst WCPAY_MINE = 1;\nreturn WCPAY_MINE;\n", array() ),
			'a function named like a class'        => array( 'includes/b.php', "<?php\nfunction WC_Payments_Things() {}\nreturn function_exists( 'WC_Payments_Things' );\n", array() ),
			'the name of a hook'                   => array( $file, $method( "add_action( 'wcpay_gone', \$b );" ), array() ),
			'names of options and hooks'           => array( $file, $method( "return [ get_option( 'wc_payments_gone' ), 'wcpay_gone', 'includes/retired.php' ];" ), array() ),
		);
	}

	/**
	 * Every use stops the run, with its line. Comments, unused imports and deleted code do not count.
	 *
	 * @dataProvider code
	 * @param string             $path     The carried file.
	 * @param string             $code     Its code.
	 * @param array<int, string> $expected What is missing, by line.
	 */
	public function test_missing_names( string $path, string $code, array $expected ): void {
		$double = array( 'tests/fixtures/double.php' => "<?php\nclass WC_Payments_Test_Double {}\nfunction wcpay_shared() {}\n" );
		$this->assertSame( $expected, $this->missing( array( $path => $code ) + self::NOT_CARRIED + $double ) );
	}

	/**
	 * A person can accept a use. One row covers one line: the same text further down needs a row of its own.
	 */
	public function test_an_accepted_use(): void {
		$file  = 'includes/new.php';
		$line  = 'new WC_Payments_Retired();';
		$row   = array(
			'file'   => $file,
			'line'   => $line,
			'reason' => 'For now.',
		);
		$lines = function ( array $rows ) use ( $file, &$line ): array {
			$folder = Folders::make();
			Folders::write( $folder, array( 'exceptions.json' => (string) json_encode( array( 'missing_names' => $rows ) + Json::read( TinyExtension::PACKAGE . '/config/exceptions.json' ) ) ) );
			return array_keys( $this->missing( array( $file => "<?php\n$line\n$line\n" ), Config::read( "$folder/exceptions.json" ) ) );
		};
		$this->assertSame( array( 2, 3 ), $lines( array() ) );
		$this->assertSame( array( 3 ), $lines( array( $row ) ) );
		$this->assertSame( array(), $lines( array( $row, $row ) ) );
		$this->assertSame( array( 2, 3 ), $lines( array( array( 'file' => 'includes/other.php' ) + $row ) ) );
		// Two uses on one line need one row.
		$line = 'new WC_Payments_Retired( new WC_Payments_Retired() );';
		$this->assertSame( array( 3 ), $lines( array( array( 'line' => $line ) + $row ) ) );
	}

	/**
	 * What the run stops at, by line.
	 *
	 * @param array<string, string> $files      Files to add to the extension.
	 * @param Config|null           $exceptions Other exceptions than the package's.
	 * @return array<int, string>
	 */
	private function missing( array $files, ?Config $exceptions = null ): array {
		try {
			TinyExtension::rewrite( $files, array( 'Odd_Renewals' => 'OddRenewals' ), $exceptions );
			return array();
		} catch ( Stopped $e ) {
			preg_match_all( '/ line (\d+): .*\n  This uses the (.+), and no file that core carries declares it\./', $e->getMessage(), $found );
			$this->assertStringContainsString( ' in ' . count( $found[1] ) . ' places', str_replace( ' in 1 place,', ' in 1 places,', $e->getMessage() ) );
			return array_combine( array_map( 'intval', $found[1] ), $found[2] );
		}
	}
}
