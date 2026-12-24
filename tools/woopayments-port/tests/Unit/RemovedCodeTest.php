<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\Unit;

use Automattic\WooCommerce\WooPaymentsPort\Config;
use Automattic\WooCommerce\WooPaymentsPort\Json;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\Folders;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\TinyExtension;
use PHPUnit\Framework\TestCase;

/**
 * What will not work in core although every rule did its job: uses of removed code, broken references outside PHP, and old class names in heredocs.
 */
final class RemovedCodeTest extends TestCase {

	/** Removed files for these tests. They declare one thing of each kind. */
	private const REMOVED = array(
		'includes/retired/functions.php'                 => "<?php\nfunction wcpay_renew() {}\ndefine( 'WCPAY_RENEWS', 1 );\nconst WCPAY_ALSO = 1;\n",
		'tests/unit/helpers/class-wc-helper-retired.php' => "<?php\nclass WC_Subscriptions {}\nclass WC_Payments_Account_Double {}\n",
		'client/retired-page/index.tsx'                  => '',
		'client/retired-page/_look.scss'                 => '',
	);

	/**
	 * Code in a carried file, and the removed things it uses, by line.
	 *
	 * @return array<string, array{string, string, array<int, string>}>
	 */
	public static function code(): array {
		$file   = 'includes/class-wc-payments.php';
		$class  = 'class WC_Payments_Retired from includes/retired/class-wc-payments-retired.php';
		$from   = ' from includes/retired/functions.php';
		$method = static fn( string $code ): string => "<?php\nuse WC_Payments_Retired as Unused;\nclass WC_Payments {\n\t/** @var WC_Payments_Retired */\n\tfunction a( \$b ) {\n\t\t$code\n\t}\n}\n";
		return array(
			'a new object'                       => array( $file, $method( 'new WC_Payments_Retired();' ), array( 6 => $class ) ),
			'a trait or parent'                  => array( $file, "<?php\nclass WC_Payments extends WC_Payments_Retired {}\n", array( 2 => $class ) ),
			'an existence check'                 => array( $file, $method( "return class_exists( 'WC_Payments_Retired' );" ), array( 6 => $class ) ),
			'a member in a text'                 => array( $file, $method( "return defined( 'WC_Payments_Retired::A' );" ), array( 6 => $class ) ),
			'a hook callback'                    => array( $file, $method( "add_action( 'init', [ WC_Payments_Retired::class, 'a' ] );" ), array( 6 => $class ) ),
			'a function'                         => array( $file, $method( 'return wcpay_renew();' ), array( 6 => "function wcpay_renew$from" ) ),
			'a function as a callback'           => array( $file, $method( "add_action( 'init', 'wcpay_renew' );" ), array( 6 => "function wcpay_renew$from" ) ),
			'two constants'                      => array(
				$file,
				$method( "return WCPAY_RENEWS;\n\t\treturn WCPAY_ALSO;" ),
				array(
					6 => "constant WCPAY_RENEWS$from",
					7 => "constant WCPAY_ALSO$from",
				),
			),
			'a constant in a text'               => array( $file, $method( "return defined( 'WCPAY_RENEWS' );" ), array( 6 => "constant WCPAY_RENEWS$from" ) ),
			'an include'                         => array( $file, $method( "require __DIR__ . '/retired/functions.php';" ), array( 6 => 'file includes/retired/functions.php' ) ),
			'a removed folder'                   => array( $file, $method( "return WCPAY_ABSPATH . 'client/retired-page';" ), array( 6 => 'file client/retired-page' ) ),
			'a file in a text'                   => array( $file, $method( "return \$b( '/client/retired-page/index.tsx' );" ), array( 6 => 'file client/retired-page/index.tsx' ) ),
			'an import in a script'              => array( 'client/a.js', "import './b';\nimport '../client/retired-page';\n", array( 2 => 'file client/retired-page/index.tsx' ) ),
			'a stand-in of the tests, in a test' => array( 'tests/unit/a.php', "<?php\nnew WC_Subscriptions();\n", array( 2 => 'class WC_Subscriptions from tests/unit/helpers/class-wc-helper-retired.php' ) ),
			// Not a use of removed code.
			'the real class of another plugin'   => array( $file, $method( "return class_exists( 'WC_Subscriptions' ) && WC_Subscriptions::\$b;" ), array() ),
			'an include that the rules delete'   => array( $file, $method( "require_once __DIR__ . '/retired/class-wc-payments-retired.php';\n\t\t\$b();" ), array() ),
			'a function that is still there'     => array( 'includes/b.php', "<?php\nfunction wcpay_renew() {}\nwcpay_renew();\n", array() ),
			'another name'                       => array( $file, $method( "return [ wcpay_renews(), 'WC_Payments_Retired_X', 'includes/retired.php' ];" ), array() ),
		);
	}

	/**
	 * Every use is found, with its line. Comments, imports and deleted code do not count.
	 *
	 * @dataProvider code
	 * @param string             $path     The carried file.
	 * @param string             $code     Its code.
	 * @param array<int, string> $expected The removed things, by line.
	 */
	public function test_uses_of_removed_code( string $path, string $code, array $expected ): void {
		$uses = TinyExtension::rewrite( array( $path => $code ) + self::REMOVED )->uses_removed;
		$this->assertSame( $expected, array_column( $uses, 'uses', 'line' ) );
		$this->assertSame( $expected ? array( $path ) : array(), array_values( array_unique( array_column( $uses, 'file' ) ) ) );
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
		$lines = static function ( array $rows ) use ( $file, $line ): array {
			$folder = Folders::make();
			Folders::write( $folder, array( 'exceptions.json' => (string) json_encode( array( 'removed_code' => $rows ) + Json::read( TinyExtension::PACKAGE . '/config/exceptions.json' ) ) ) );
			return array_column( TinyExtension::rewrite( array( $file => "<?php\n$line\n$line\n" ), array(), Config::read( "$folder/exceptions.json" ) )->uses_removed, 'line' );
		};
		$this->assertSame( array( 2, 3 ), $lines( array() ) );
		$this->assertSame( array( 3 ), $lines( array( $row ) ) );
		$this->assertSame( array(), $lines( array( $row, $row ) ) );
		$this->assertSame( array( 2, 3 ), $lines( array( array( 'file' => 'includes/other.php' ) + $row ) ) );
	}

	/**
	 * References in scripts and stylesheets that no longer lead to the same file. The files themselves do not change.
	 */
	public function test_broken_references_outside_php(): void {
		$files  = array(
			'client/a/style.scss' => "@import 'names/from/the/build';\n@import './look';\na { background: url( '../../assets/images/b.svg' ); }\n",
			'client/a/_look.scss' => '',
			'client/a/index.js'   => "import './style.scss';\nimport '..';\nimport '../a/index';\nrequire( '../../assets/images/b.svg?asset' );\nimport '../../dist/built';\nimport '../../package.json';\n",
			'assets/images/b.svg' => '<svg/>',
		);
		$result = TinyExtension::rewrite( $files );
		$this->assertSame(
			array(
				array( 'client/a/index.js', 4, 'leads to assets/images/b.svg in the extension' ),
				array( 'client/a/index.js', 6, 'leads to package.json in the extension' ),
				array( 'client/a/style.scss', 3, 'leads to assets/images/b.svg in the extension' ),
			),
			array_map( static fn( array $place ): array => array( $place['file'], $place['line'], $place['why'] ), $result->broken )
		);
		$this->assertSame( array(), $result->uses_removed );
		$this->assertArrayHasKey( 'plugins/woocommerce/client/woopayments/a/style.scss', $result->kept );
	}

	/**
	 * Old class names in heredocs and nowdocs are on the same list, once for each text. The text itself does not change. An
	 * ordinary quoted text, a variable and another plugin's class are not on it.
	 */
	public function test_old_class_names_in_heredocs(): void {
		$account = "<?php\nclass WC_Payments_Account {}\n";
		$logger  = "<?php\nnamespace WCPay;\nclass Logger {}\n";
		$code    = "<?php\n\$message = 'See WC_Payments_Account for more.';\n\$code = <<<'PHP'\nnew WC_Payments_Account( new \\WCPay\\Logger() );\nWC_Payments_Account::init();\nPHP;\n\$other = <<<PHP\nnew WC_Order( \$WC_Payments_Account, 'WC_Payments_Account_Extra' );\nPHP;\n\$last = <<<PHP\n{\$message} WCPay\\\\Logger::log();\nPHP;\n";
		$result  = TinyExtension::rewrite(
			array(
				'includes/class-wc-payments-account.php' => $account,
				'includes/class-logger.php'              => $logger,
				'tests/unit/test-new.php'                => $code,
			)
		);
		$this->assertSame(
			array(
				array( 'tests/unit/test-new.php', 3, "\$code = <<<'PHP'", 'holds old class names: WC_Payments_Account, WCPay\Logger' ),
				array( 'tests/unit/test-new.php', 10, '$last = <<<PHP', 'holds old class names: WCPay\Logger' ),
			),
			array_map( array_values( ... ), $result->broken )
		);
		$this->assertArrayHasKey( 'plugins/woocommerce/tests/woopayments/unit/test-new.php', $result->kept );
	}

	/**
	 * Each path that core removes has a reason, and none is about subscriptions: core gets that code as the extension has it.
	 */
	public function test_the_removed_paths(): void {
		$layout = Config::read( TinyExtension::PACKAGE . '/config/layout.json' );
		$this->assertStringContainsString( 'core deletes no subscriptions code', $layout->text( 'about_removed_from_core' ) );
		foreach ( $layout->rows( 'removed_from_core' ) as $row ) {
			$this->assertStringNotContainsString( 'subscription', $row->text( 'path' ) );
			$this->assertNotSame( '', trim( $row->text( 'reason' ) ), $row->text( 'path' ) );
		}
	}
}
