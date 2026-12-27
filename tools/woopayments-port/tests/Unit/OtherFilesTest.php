<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\Unit;

use Automattic\WooCommerce\WooPaymentsPort\Config;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\TinyExtension;
use PHPUnit\Framework\TestCase;

/**
 * What people repair in core, because the rules only list it: broken references outside PHP, old class names in heredocs and
 * in unknown doc tags, and addresses in tests.
 */
final class OtherFilesTest extends TestCase {

	/**
	 * References in scripts and stylesheets that no longer lead to the same file. The rule for stylesheets corrects the address of a
	 * file that core carries, and nothing else.
	 */
	public function test_broken_references_outside_php(): void {
		$files  = array(
			'client/a/style.scss'           => "@import 'names/from/the/build';\n@import './look';\na { background: url( '../../assets/images/b.svg' ); }\n@import '../../includes/c.css';\nb { background: url( '../retired-page/d.svg' ); }\n",
			'client/retired-page/d.svg'     => '<svg/>',
			'includes/c.css'                => '',
			'client/a/_look.scss'           => '',
			'client/a/index.js'             => "import './style.scss';\nimport '..';\nimport '../a/index';\nrequire( '../../assets/images/b.svg?asset' );\nimport '../../dist/built';\nimport '../../package.json';\nimport '../retired-page';\n",
			'client/retired-page/index.tsx' => '',
			'assets/images/b.svg'           => '<svg/>',
		);
		$result = TinyExtension::rewrite( $files );
		$this->assertSame(
			array(
				array( 'client/a/index.js', 4, 'leads to assets/images/b.svg in the extension' ),
				array( 'client/a/index.js', 6, 'leads to package.json in the extension' ),
				array( 'client/a/index.js', 7, 'leads to client/retired-page/index.tsx in the extension, which core does not carry' ),
				array( 'client/a/style.scss', 4, 'leads to includes/c.css in the extension' ),
				array( 'client/a/style.scss', 5, 'leads to client/retired-page/d.svg in the extension, which core does not carry' ),
			),
			array_map( static fn( array $place ): array => array( $place['file'], $place['line'], $place['why'] ), $result->broken )
		);
		$this->assertArrayHasKey( 'plugins/woocommerce/client/woopayments/client/a/index.js', $result->kept );
		$this->assertStringContainsString( "url( '../../../../assets/images/woopayments/b.svg' ); }\n@import '../../includes/c.css';\nb { background: url( '../retired-page/d.svg' ); }", $result->written['plugins/woocommerce/client/woopayments/client/a/style.scss']['text'] );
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
		$this->assertArrayHasKey( 'plugins/woocommerce/tests/php/src/Internal/WooPayments/test-new.php', $result->kept );
	}

	/**
	 * An old class name behind a doc tag that no rule reads is on the list, once for each line. Free text is not on it, nor is
	 * a tag that holds free text, a tag that a rule reads, another plugin's class, and a short name that stays right.
	 */
	public function test_old_class_names_in_unknown_doc_tags(): void {
		$tags   = array(
			'@new-tag \\WC_Payments_Account<\\WCPay\\Logger>',
			'@phpstan-new-tag Name of WC_Payments_Account, and WC_Payments_Account again',
			'@new-tag WCPay\\Logger',
			'@new-tag Other',
			'@new-tag Logger, WC_Order, $WC_Payments_Account, wc_payments_account',
			'@param WC_Payments_Account $a WC_Payments_Account.',
			'@todo WC_Payments_Account',
			'@deprecated Use WC_Payments_Account.',
			'WC_Payments_Account',
		);
		$result = TinyExtension::rewrite(
			array(
				'includes/class-wc-payments-account.php' => "<?php\nclass WC_Payments_Account {}\n",
				'includes/class-logger.php'              => "<?php\nnamespace WCPay;\nuse WC_Payments_Account as Other;\n/**\n * " . implode( "\n * ", $tags ) . "\n */\nclass Logger {}\n",
			)
		);
		$why    = 'no rule reads this doc tag, and it holds old class names: ';
		$this->assertSame(
			array(
				array( 'includes/class-logger.php', 5, "* $tags[0]", $why . '\WC_Payments_Account, \WCPay\Logger' ),
				array( 'includes/class-logger.php', 6, "* $tags[1]", $why . 'WC_Payments_Account' ),
				array( 'includes/class-logger.php', 7, "* $tags[2]", $why . 'WCPay\Logger' ),
				array( 'includes/class-logger.php', 8, "* $tags[3]", $why . 'Other' ),
			),
			array_map( array_values( ... ), $result->broken )
		);
	}

	/**
	 * In a test, a call of `plugins_url()` in another form than the rule converts stays as it is and is on the list. Without
	 * the class that the rule needs, as in older commits, nothing is converted and nothing listed. Product code is not the
	 * rule's. In both of these another rule stops.
	 */
	public function test_addresses_in_tests(): void {
		$locator = array( 'src/Internal/PluginManagement/AssetLocator.php' => (string) file_get_contents( TinyExtension::FIXTURES . '/rules/asset-places/01-the-class/before.php' ) );
		$calls   = array(
			'plugins_url( $a, WCPAY_PLUGIN_FILE )',
			"plugins_url( 'assets/images/' . \$a, WCPAY_PLUGIN_FILE )",
			'plugins_url( "assets/images/$a", WCPAY_PLUGIN_FILE )',
			"plugins_url( 'assets/images/a.svg', WC_PLUGIN_FILE )",
			"plugins_url( 'assets/images/a.svg', __FILE__ )",
			"plugins_url( 'assets/images/a.svg' )",
			"plugins_url( 'client/a.svg', WCPAY_PLUGIN_FILE )",
			"plugins_url( '/assets/images/a.svg', WCPAY_PLUGIN_FILE )",
			"plugins_url( path: 'assets/images/a.svg', plugin: WCPAY_PLUGIN_FILE )",
			"plugins_url( 'assets/images/a.svg', ...WCPAY_PLUGIN_FILE )",
			'plugins_url( ... )',
		);
		$code    = "<?php\n" . implode( ";\n", $calls ) . ";\n";
		$result  = TinyExtension::rewrite( $locator + array( 'tests/unit/test-new.php' => $code ) );
		$this->assertSame( array_map( static fn( string $call ): string => "$call;", $calls ), array_column( $result->broken, 'code' ) );
		$this->assertSame( range( 2, count( $calls ) + 1 ), array_column( $result->broken, 'line' ) );
		$this->assertArrayHasKey( 'plugins/woocommerce/tests/php/src/Internal/WooPayments/test-new.php', $result->kept );

		$code  = "<?php\nplugins_url( 'assets/images/a.svg', WCPAY_PLUGIN_FILE );\n";
		$image = array( 'assets/images/a.svg' => '<svg/>' );
		foreach ( array( array( 'tests/unit/test-new.php' => $code ), $locator + array( 'includes/new.php' => $code ) ) as $files ) {
			try {
				TinyExtension::rewrite( $image + $files );
				$this->fail( 'The rule PathLiterals has to stop at this.' );
			} catch ( Stopped $e ) {
				$this->assertStringContainsString( 'In core this address does not lead to the file', $e->getMessage() );
			}
		}
	}

	/**
	 * Each path that core removes has a reason, and none is about subscriptions: core gets that code as the extension has it.
	 */
	public function test_the_removed_paths(): void {
		$layout = Config::read( TinyExtension::PACKAGE . '/config/layout.json' );
		$this->assertStringContainsString( 'No code about subscriptions belongs here', $layout->text( 'about_removed_from_core' ) );
		foreach ( $layout->rows( 'removed_from_core' ) as $row ) {
			$this->assertStringNotContainsString( 'subscription', $row->text( 'path' ) );
			$this->assertNotSame( '', trim( $row->text( 'reason' ) ), $row->text( 'path' ) );
		}
	}
}
