<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\Unit;

use Automattic\WooCommerce\WooPaymentsPort\Config;
use Automattic\WooCommerce\WooPaymentsPort\Json;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Edit;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\OtherFiles;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rewriter;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\UnclearCode;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\Folders;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\RuleCase;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\RulesPage;
use Automattic\WooCommerce\WooPaymentsPort\Tests\Support\TinyExtension;
use PHPUnit\Framework\TestCase;

/**
 * Every rule against its examples in tests/fixtures/rules.
 */
final class RulesTest extends TestCase {

	/**
	 * The examples.
	 *
	 * @return array<string, array{RuleCase}>
	 */
	public static function cases(): array {
		return array_map( static fn( RuleCase $example ): array => array( $example ), RuleCase::all() );
	}

	/**
	 * A rule turns before.php into after.php.
	 *
	 * After you change a rule on purpose, `ACCEPT=1 composer test` writes the new after.php files. Review them with `git diff`.
	 *
	 * @dataProvider cases
	 * @param RuleCase $example The example.
	 */
	public function test_example( RuleCase $example ): void {
		$result = $example->run();
		if ( '1' === getenv( 'ACCEPT' ) ) {
			$example->accept( $result );
		}
		$this->assertSame( $example->expected(), $result, $example->shows );
	}

	/**
	 * No rule goes without an example.
	 */
	public function test_every_rule_has_an_example(): void {
		$with_example = array_unique( array_map( static fn( RuleCase $example ): string => $example->rule, array_values( RuleCase::all() ) ) );
		$this->assertEqualsCanonicalizing( array_map( static fn( string $rule ): string => $rule::ID, Rewriter::RULES ), $with_example );
	}

	/**
	 * The generated page says what the code does now.
	 */
	public function test_the_page_is_up_to_date(): void {
		$this->assertStringEqualsFile( TinyExtension::PACKAGE . '/docs/RULES.md', RulesPage::text(), 'Run `composer docs` and commit docs/RULES.md.' );
	}

	/**
	 * Code the rules cannot handle: where it is, the code, part of the reason, and the line that the message must name.
	 *
	 * @return array<string, array{string, string, string, int}>
	 */
	public static function unsupported(): array {
		$file   = 'includes/class-wc-payments.php';
		$method = static fn( string $code ): string => "<?php\nclass WC_Payments {\n\tfunction a( \$b ) {\n\t\t$code\n\t}\n}\n";
		$name   = 'exactly the name of a class';
		$hook   = 'may be a hook callback';
		$folder = 'cannot see which file it leads to';
		$form   = 'in a form that the rules do not know';
		$runs   = 'runs when the class file loads';
		$start  = 'cannot see where the path starts';
		$domain = 'no text domain as a plain text';
		return array(
			// Names of classes.
			'a callback whose class is only known at run time' => array( $file, $method( "add_action( 'init', [ static::class, 'b' ] );" ), 'known only when the code runs', 4 ),
			'a callback in a variable'                     => array( $file, $method( "\$c = [ WC_Payments_Account::class, 'b' ]; add_action( 'init', \$c );" ), $hook, 4 ),
			'a callback of whatever class calls it'        => array( $file, $method( "add_action( 'init', [ get_called_class(), 'b' ] );" ), 'known only when the code runs', 4 ),
			'a callback of the class of an object'         => array( $file, $method( "add_action( 'init', [ \$this::class, 'b' ] );" ), 'known only when the code runs', 4 ),
			'an autoloader that comes from a call'         => array( $file, $method( 'spl_autoload_register( $this->loader() );' ), 'result of a call', 4 ),
			'a callback in a variable, with a text'        => array( $file, $method( "\$c = [ 'WC_Payments_Account', 'b' ];" ), $hook, 4 ),
			'a callback in a property'                     => array( $file, $method( "\$this->c = [ __CLASS__, 'b' ];" ), $hook, 4 ),
			'a callback given to an unknown function'      => array( $file, $method( "\$this->hook( [ self::class, 'b' ] );" ), $hook, 4 ),
			'a callback that comes from a call'            => array( $file, $method( "add_action( 'init', \$this->callback() );" ), 'result of a call', 4 ),
			'a class name in a comparison'                 => array( $file, $method( "return 'WC_Payments_Account' === \$b;" ), $name, 4 ),
			'a class name in a variable'                   => array( $file, $method( "\$c = 'WC_Payments_Account'; new \$c();" ), $name, 4 ),
			'a class name in an unknown function'          => array( $file, $method( "\$this->log( 'WC_Payments_Account' );" ), $name, 4 ),
			'a class name in a constant'                   => array( $file, "<?php\nclass WC_Payments {\n\tconst A = 'WC_Payments_Account';\n}\n", $name, 3 ),
			'a class name in a nowdoc'                     => array( $file, "<?php\nclass WC_Payments {\n\tfunction a() {\n\t\treturn class_exists( <<<'A'\nWC_Payments_Account\nA );\n\t}\n}\n", 'heredoc or nowdoc', 4 ),
			'a namespace in a text'                        => array( $file, $method( "return 'WCPay\\\\Exceptions\\\\' . \$b;" ), 'beginning of a class name', 4 ),
			'the namespace itself, where it changes'       => array( 'includes/exceptions/class-api-exception.php', "<?php\nnamespace WCPay\\Exceptions;\nclass API_Exception {\n\tfunction a() {\n\t\treturn __NAMESPACE__ . '\\\\Other';\n\t}\n}\n", 'The namespace of this file changes', 5 ),
			'a class name made from parts'                 => array( $file, $method( 'return "WCPay\\\\Exceptions\\\\{$b}";' ), 'puts a class name together', 4 ),
			'a function used by its full name'             => array( $file, "<?php\nnamespace WCPay\\Other;\nnew \\WC_Payments_Account( \\WCPay\\Exceptions\\code() );\n", 'is not imported', 3 ),
			'a function used by its short name'            => array( $file, "<?php\nnamespace WCPay;\nclass WC_Payments_Extra {\n\tfunction a() {\n\t\treturn format_amount( 1 );\n\t}\n}\n", 'is not imported', 5 ),
			'a function used by a part of its name'        => array( $file, "<?php\nnamespace WCPay\\Exceptions;\nuse WCPay as Pay;\nPay\\format_amount( 1 );\nclass A {}\n", 'is not imported', 4 ),
			'a constant in a namespace'                    => array( 'includes/new.php', "<?php\nnamespace WCPay;\nconst A = 1;\n", 'This constant is in a namespace', 3 ),
			'a callback with a method that is not text'    => array( $file, $method( "add_action( 'init', [ WC_Payments_Account::class, \$b ] );" ), $form, 4 ),
			'a callback with keys'                         => array( $file, $method( "add_action( 'init', array( 0 => WC_Payments_Account::class, 1 => 'b' ) );" ), $form, 4 ),
			'a callback with one of two classes'           => array( $file, $method( "add_action( 'init', [ \$b ? WC_Payments_Account::class : self::class, 'b' ] );" ), $form, 4 ),
			'a callback glued to a text'                   => array( $file, $method( "add_action( 'init', WC_Payments_Account::class . '::b' );" ), $form, 4 ),
			'a callback with __CLASS__ glued to a text'    => array( $file, $method( "add_filter( 'a', __CLASS__ . '::b' );" ), $form, 4 ),
			'a callback glued to a text, in a variable'    => array( $file, $method( "\$c = __CLASS__ . '::b'; remove_action( 'init', \$c );" ), 'glues `::` to a class name', 4 ),
			'a callback with self glued to a text'         => array( $file, $method( "\$c = self::class . '::b';" ), 'glues `::` to a class name', 4 ),
			'a callback glued in double quotes'            => array( $file, $method( '$c = WC_Payments_Account::class . "::$b";' ), 'glues `::` to a class name', 4 ),
			'a variable callback, method not a text'       => array( $file, $method( "\$c = [ WC_Payments_Account::class, \$b ]; add_action( 'init', \$c );" ), $hook, 4 ),
			'a callback given by name'                     => array( $file, $method( "add_action( callback: \$this->c(), hook_name: 'init' );" ), 'by name or from a list', 4 ),
			'a callback in a list of arguments'            => array( $file, $method( "add_action( ...[ 'init', WC_Payments_Account::class . '::b' ] );" ), 'by name or from a list', 4 ),
			'a class name glued with a dot'                => array( $file, $method( "\$c = 'WC_Payments_' . \$b; new \$c();" ), 'puts a class name together', 4 ),
			'a class name glued in quotes'                 => array( $file, $method( '$c = "WC_Payments_{$b}"; new $c();' ), 'puts a class name together', 4 ),
			'a class name glued with sprintf'              => array( $file, $method( "\$c = sprintf( 'WC_Payments_%s', \$b ); new \$c();" ), 'puts a class name together', 4 ),
			// Paths.
			'a path with a variable'                       => array( $file, $method( "return __DIR__ . '/class-' . \$b . '.php';" ), 'different places in core', 4 ),
			'a path that is all variable'                  => array( $file, $method( 'return WCPAY_ABSPATH . $b;' ), $folder, 4 ),
			'a path in double quotes'                      => array( $file, $method( 'return __DIR__ . "/class-{$b}.php";' ), 'different places in core', 4 ),
			'a path that starts in double quotes'          => array( $file, $method( '$c = __DIR__; return "$c/a.php";' ), $folder, 4 ),
			'a path made with sprintf'                     => array( $file, $method( "return sprintf( '%s/a.php', __DIR__ );" ), $folder, 4 ),
			'a path given to a function'                   => array( $file, $method( 'return glob( trailingslashit( __DIR__ ) );' ), $folder, 4 ),
			'a path variable that is set twice'            => array( $file, $method( "\$c = __DIR__; if ( \$b ) { \$c = \$b; } return \$c . '/a.php';" ), 'more than once', 4 ),
			'a path variable that is also a parameter'     => array( $file, "<?php\nclass WC_Payments {\n\tfunction a( \$c ) {\n\t\treturn \$c . '/a.php';\n\t}\n\tfunction b() {\n\t\t\$c = __DIR__;\n\t}\n}\n", 'more than once', 4 ),
			'the folder above a path variable'             => array( $file, $method( "\$c = __DIR__ . '/class-wc-payments-account.php'; return dirname( \$c );" ), $folder, 4 ),
			'a folder whose files scatter'                 => array( $file, $method( "return WCPAY_ABSPATH . 'includes/';" ), 'different places in core', 4 ),
			'a file that is not there'                     => array( $file, $method( "return WCPAY_ABSPATH . 'includes/none.php';" ), 'are not in the extension', 4 ),
			'a path with escaped characters'               => array( $file, $method( 'return __DIR__ . "/wcpay\\x2dfunctions.php";' ), 'escaped characters', 4 ),
			'an address of a file that moves away'         => array( $file, $method( "return plugins_url( 'includes/wcpay-functions.php', WCPAY_PLUGIN_FILE );" ), 'this address does not lead to the file', 4 ),
			'an address glued to the plugin folder'        => array( $file, $method( "return plugin_dir_url( WCPAY_PLUGIN_FILE ) . 'includes/wcpay-functions.php';" ), $start, 4 ),
			'an address glued to a folder address'         => array( $file, $method( "return plugins_url( '/', WCPAY_PLUGIN_FILE ) . 'includes/' . \$b;" ), $start, 4 ),
			'an address with the plugin folder in it'      => array( $file, $method( "return plugins_url( 'woocommerce-payments/includes/wcpay-functions.php' );" ), 'this address does not lead to the file', 4 ),
			'a path in a variable'                         => array( $file, $method( "\$c = 'includes/wcpay-functions.php'; return \$b . \$c;" ), $start, 4 ),
			'a file that core removes'                     => array( $file, $method( "require __DIR__ . '/retired/class-more.txt';" ), 'core does not carry them', 4 ),
			'a single file that core removes'              => array( $file, $method( "return WCPAY_ABSPATH . 'templates/gone.php';" ), 'core does not carry them', 4 ),
			'a removed folder in one that moves'           => array( $file, $method( "return WCPAY_ABSPATH . 'templates/retired';" ), 'core does not carry them', 4 ),
			'a path given to an unknown function'          => array( $file, $method( "\$this->load( 'includes/wcpay-functions.php' );" ), $start, 4 ),
			'a folder that core removes'                   => array( $file, $method( "return WCPAY_ABSPATH . 'includes/retired';" ), 'core does not carry them', 4 ),
			'a template that core removes'                 => array( $file, $method( "wc_get_template( 'retired/survey.php', [], '', \$b );" ), 'does not carry this template', 4 ),
			'an address that is glued together'            => array( $file, $method( "return plugins_url( 'includes/' . \$b . '.php', WCPAY_PLUGIN_FILE );" ), 'this address does not lead to the file', 4 ),
			'an address in a variable'                     => array( $file, $method( 'return plugins_url( $b, WCPAY_PLUGIN_FILE );' ), 'start of this address', 4 ),
			'an address from another main file text'       => array( $file, $method( "return plugins_url( 'includes/wcpay-functions.php', \$b->file() );" ), 'this address does not lead to the file', 4 ),
			'an asset that is not there'                   => array( $file, $method( "return AssetLocator::get_url( 'assets/images/none.svg' );" ), 'does not have this file', 4 ),
			'an asset whose folder is not there'           => array( $file, $method( 'return AssetLocator::get_path( "assets/images/none/{$b}.svg" );' ), 'does not have this file', 4 ),
			'an asset in an unknown folder'                => array( $file, $method( "return \$this->settings->get_asset_url( 'client/index.js' );" ), 'knows no other folder', 4 ),
			'an asset of a kind without a place'           => array( $file, $method( "return AssetLocator::get_url( 'assets/js/a.js' );" ), 'knows no other folder', 4 ),
			'an asset with a slash in front'               => array( $file, $method( "return AssetLocator::get_url( '/dist/' );" ), 'knows no other folder', 4 ),
			'an asset in a variable'                       => array( $file, $method( 'return AssetLocator::get_url( $b );' ), 'knows no other folder', 4 ),
			'an asset one call up'                         => array( $file, $method( "self::register_script_with_dependencies( 'a', 'assets/images/none', [] );" ), 'does not have this file', 4 ),
			'the address of an image, from the main file'  => array( $file, $method( "return plugins_url( 'assets/images/a.svg', WCPAY_PLUGIN_FILE );" ), 'it counts from WooCommerce\'s folder', 4 ),
			'the class that finds assets, in another form' => array( 'src/Internal/PluginManagement/AssetLocator.php', "<?php\nnamespace WCPay\\Internal\\PluginManagement;\nclass AssetLocator {\n\tfunction get_url( \$file ) {\n\t\treturn plugins_url( \$file, __FILE__ );\n\t}\n}\n", 'must have the code `plugins_url( $file, WCPAY_PLUGIN_FILE )` exactly once', 1 ),
			'an asset that is not there, in a test'        => array( 'tests/unit/test-new.php', "<?php\nAssetLocator::get_url( 'assets/images/none.svg' );\n", 'does not have this file', 2 ),
			'a path variable that a loop sets'             => array( $file, $method( "\$c = __DIR__; foreach ( \$b as \$c ) {} return \$c . '/a.php';" ), 'more than once', 4 ),
			'a path variable that is global'               => array( $file, $method( "global \$c; \$c = __DIR__; return \$c . '/a.php';" ), 'more than once', 4 ),
			'a path variable that is static'               => array( $file, $method( "static \$c; \$c = __DIR__; return \$c . '/a.php';" ), 'more than once', 4 ),
			'a path variable that is a reference'          => array( $file, $method( "\$c = __DIR__; \$c = &\$b; return \$c . '/a.php';" ), 'more than once', 4 ),
			'an unknown use of __FILE__'                   => array( $file, $method( 'return plugins_url( $b, __FILE__ );' ), 'what the code does with its path', 4 ),
			'the path of the file in a variable'           => array( $file, $method( '$c = __FILE__; return dirname( $c );' ), 'what the code does with its path', 4 ),
			'a path variable that grows'                   => array( $file, $method( "\$c = __DIR__; \$c .= '/b'; return \$c . '/a.php';" ), 'more than once', 4 ),
			// Text domains.
			'a text without a text domain'                 => array( $file, $method( "return __( 'Pay' );" ), $domain, 4 ),
			'a text with another text domain'              => array( $file, $method( "return _x( 'Pay', 'a button', 'other' );" ), $domain, 4 ),
			'a text domain in a variable'                  => array( $file, $method( "return __( 'Pay', \$b );" ), $domain, 4 ),
			'a text domain with a name'                    => array( $file, $method( "return __( text: 'Pay', domain: 'woocommerce-payments' );" ), $domain, 4 ),
			'translations that are loaded'                 => array( $file, $method( "load_plugin_textdomain( 'woocommerce-payments', false, 'a' );" ), 'loads or drops translations', 4 ),
			'translations of another kind that are loaded' => array( $file, $method( "load_textdomain( 'woocommerce-payments', 'a' );" ), 'loads or drops translations', 4 ),
			'translations of a must-use plugin'            => array( $file, $method( "load_muplugin_textdomain( 'woocommerce-payments', 'a' );" ), 'loads or drops translations', 4 ),
			'translations of a theme'                      => array( $file, $method( "load_theme_textdomain( 'woocommerce-payments', 'a' );" ), 'loads or drops translations', 4 ),
			'translations of a script'                     => array( $file, $method( "load_script_textdomain( 'a', 'woocommerce-payments' );" ), 'loads or drops translations', 4 ),
			'translations that are dropped'                => array( $file, $method( "unload_textdomain( 'woocommerce-payments' );" ), 'loads or drops translations', 4 ),
			'a text domain behind a list of arguments'     => array( $file, $method( "return __( ...\$b, ...[ 'woocommerce-payments' ] );" ), $domain, 4 ),
			'a text domain behind an unpacked argument'    => array( $file, $method( "return _x( 'Pay', ...\$b, 'woocommerce-payments' );" ), $domain, 4 ),
			'in a script: the domain in a constant'        => array( 'client/a.tsx', "b();\nsprintf( __( 'Extension status: %s', TEXT_DOMAIN ), String( isActive( 'woocommerce-payments' ) ) );\n", $domain, 2 ),
			'in a script: the domain of another plugin'    => array( 'client/a.tsx', "b();\n__( 'Pay', 'other' );\nis( 'woocommerce-payments' );\n", $domain, 2 ),
			'in a script: no domain'                       => array( 'client/a.tsx', "b();\n__( 'Pay' );\nis( 'woocommerce-payments' );\n", $domain, 2 ),
			'in a script: no domain and nothing else'      => array( 'client/a.tsx', "b();\n__( 'Pay' );\n", $domain, 2 ),
			'in a script: the domain in a cast'            => array( 'client/a.tsx', "b();\n__( 'Pay', 'woocommerce-payments' as string );\n", $domain, 2 ),
			'in a script: spread arguments'                => array( 'client/a.tsx', "b();\n__( ...texts );\nis( 'woocommerce-payments' );\n", $domain, 2 ),
			'in a script: spread arguments before the domain' => array( 'client/a.tsx', "b();\n_x( ...texts, 'woocommerce-payments', 'woocommerce-payments' );\n", $domain, 2 ),
			'in a script: a text domain with a variable in it' => array( 'client/a.tsx', "b();\n__( 'Pay', `woocommerce-\${ name }` );\nis( 'woocommerce-payments' );\n", $domain, 2 ),
			'in a script: another call in the place of the domain' => array( 'client/a.tsx', "b();\n_x( 'Pay', __( 'a', 'woocommerce-payments' ), 'woocommerce-payments' + '' );\n", $domain, 2 ),
			'in a script: a member of an object, by its key' => array( 'client/a.tsx', "b();\ni18n[ '__' ]( 'Pay' );\n", $domain, 2 ),
			'in a script: a translation function under another name' => array( 'client/a.tsx', "b();\nimport { __ as t } from '@wordpress/i18n';\nt( 'Pay', 'woocommerce-payments' );\n", 'without calling it by its name', 2 ),
			'in a script: a translation function taken out under another name' => array( 'client/a.tsx', "b();\nconst { __: t } = wp.i18n;\n", 'without calling it by its name', 2 ),
			'in a script: a translation function as a value' => array( 'client/a.tsx', "b();\nconst t = i18n.__;\n", 'without calling it by its name', 2 ),
			'in a script: a translation function as a value, by its key' => array( 'client/a.tsx', "b();\nconst t = i18n[ '__' ];\n", 'without calling it by its name', 2 ),
			'in a script: a translation function through call, by its key' => array( 'client/a.tsx', "b();\ni18n[ '__' ].call( null, 'Pay', 'woocommerce-payments' );\n", 'without calling it by its name', 2 ),
			'in a script: a translation function taken out by its key' => array( 'client/a.tsx', "b();\nconst { '__': t } = i18n;\n", 'without calling it by its name', 2 ),
			'in a script: a translation function taken out by a computed key' => array( 'client/a.tsx', "b();\nconst { [ '__' ]: t } = i18n;\n", 'without calling it by its name', 2 ),
			'in a script: a translation function imported by its key' => array( 'client/a.tsx', "import { '__' as t } from '@wordpress/i18n';\n", 'without calling it by its name', 1 ),
			'in a script with another ending: no domain'   => array( 'client/a.mts', "b();\n__( 'Pay' );\n", $domain, 2 ),
			'in a script: a translation function that is passed on' => array( 'client/a.tsx', "b();\ntexts.map( __ );\n", 'without calling it by its name', 2 ),
			'in a script: a translation function in an object' => array( 'client/a.tsx', "b();\nconst tools = { __ };\n", 'without calling it by its name', 2 ),
			'in a script: a translation function through call' => array( 'client/a.tsx', "b();\n__.call( null, 'Pay', 'woocommerce-payments' );\n", 'without calling it by its name', 2 ),
			'in a script: code that is not valid'          => array( 'client/a.js', "b();\n<<<<<<< ours\n__( 'Pay', 'woocommerce-payments' );\n", 'The parser cannot read this script: ', 2 ),
			// Tests.
			'a property that core\'s test base has'        => array( 'tests/unit/test-class-wc-payments-account-a.php', "<?php\nclass A_Test extends WCPAY_UnitTestCase {\n\tprivate \$cache;\n}\n", 'test base has a property with this name', 3 ),
			// Files that load.
			'an include of an unknown file'                => array( $file, $method( 'include $b;' ), 'cannot work out which file', 4 ),
			'an include that shares its line'              => array( $file, $method( "\$c = 1; include __DIR__ . '/class-wc-payments-account.php';" ), 'other code shares it', 4 ),
			'a condition nobody reviewed'                  => array( $file, "<?php\nclass WC_Payments {\n\tfunction a() {\n\t\tif ( \$this->b() ) {\n\t\t\tinclude __DIR__ . '/class-wc-payments-account.php';\n\t\t}\n\t}\n}\n", 'removable_conditions', 5 ),
			'a condition with an else'                     => array( $file, "<?php\nclass WC_Payments {\n\tfunction a() {\n\t\tif ( is_admin() ) {\n\t\t\tinclude __DIR__ . '/class-wc-payments-account.php';\n\t\t} else {\n\t\t\t\$this->b();\n\t\t}\n\t}\n}\n", 'would be empty', 5 ),
			'a class file that includes functions'         => array( $file, "<?php\nrequire_once __DIR__ . '/wcpay-functions.php';\nclass WC_Payments {}\n", 'would load later than now', 2 ),
			'a class file that runs code'                  => array( $file, "<?php\nclass WC_Payments {}\nWC_Payments::init();\n", $runs, 3 ),
			'a guard that does something'                  => array( $file, "<?php\nif ( ! start_payments() ) {\n\treturn;\n}\nclass WC_Payments {}\n", $runs, 2 ),
			'a guard with an else'                         => array( $file, "<?php\nif ( ! defined( 'ABSPATH' ) ) {\n\texit;\n} else {\n\tstart_payments();\n}\nclass WC_Payments {}\n", $runs, 2 ),
			'a guard with a value that is stored'          => array( $file, "<?php\nif ( ! ( \$a = defined( 'ABSPATH' ) ) ) {\n\texit;\n}\nclass WC_Payments {}\n", $runs, 2 ),
			'a guard that does something and exits'        => array( $file, "<?php\ndefined( 'ABSPATH' ) || start_payments();\nclass WC_Payments {}\n", $runs, 2 ),
			'a guard that exits with a call'               => array( $file, "<?php\ndefined( 'ABSPATH' ) || exit( log_it() );\nclass WC_Payments {}\n", $runs, 2 ),
			'a class in an else'                           => array( 'includes/class-new.php', "<?php\nif ( defined( 'A' ) ) {\n\tclass WC_Payments_Extra {}\n} else {\n\tclass WC_Payments_Extra {}\n}\n", 'where the rules do not look', 5 ),
			'a class in a function'                        => array( 'includes/new.php', "<?php\nfunction a() {\n\tclass WC_Payments_Extra {}\n}\n", 'where the rules do not look', 3 ),
			'an enum'                                      => array( 'includes/new.php', "<?php\nnamespace WCPay;\nenum Extra {}\n", 'no rule for enums', 3 ),
			'a class in a folder that is not for classes'  => array( 'multi-currency/class-new.php', "<?php\nnamespace WCPay\\MultiCurrency;\nclass Extra {}\n", 'outside the folders under "class_folders"', 3 ),
			'two classes in a file'                        => array( 'includes/class-new.php', "<?php\nclass WC_Payments_Extra {}\nclass WC_Payments_Two {}\n", 'more than one class', 3 ),
			'a class with code behind it'                  => array( $file, "<?php\nclass WC_Payments {} ?>\n", 'has more code on it', 2 ),
			'a class with a comment that ends PHP'         => array( $file, "<?php\nclass WC_Payments {} // Done. ?>\n", 'has more code on it', 2 ),
		);
	}

	/**
	 * The rewriter stops at code it has no rule for, instead of guessing, and says where the code is.
	 *
	 * @dataProvider unsupported
	 * @param string $path    Where the code is.
	 * @param string $code    The code.
	 * @param string $message Part of the reason.
	 * @param int    $line    The line that the message must name.
	 */
	public function test_unsupported_code_stops_the_run( string $path, string $code, string $message, int $line ): void {
		try {
			TinyExtension::rewrite(
				array(
					$path                             => $code,
					'includes/retired/class-more.txt' => '',
					'templates/retired/survey.php'    => '',
				)
			);
			$this->fail( 'The run did not stop.' );
		} catch ( Stopped $e ) {
			$this->assertStringContainsString( $message, $e->getMessage() );
			$this->assertStringContainsString( "$path line $line:", $e->getMessage() );
		}
	}

	/**
	 * Trees that make no sense.
	 *
	 * @return array<string, array{array<string, string>, array<string, string>, string}>
	 */
	public static function impossible(): array {
		$path = 'includes/class-new.php';
		$new  = array( $path => "<?php\nclass WC_Payments_Extra {}\n" );
		$test = 'tests/unit/test-a.php';
		$rows = static fn( string ...$names ): array => array_combine( $names, array_map( static fn( string $name ): string => '\\Automattic\\WooCommerce\\Tests\\Internal\\WooPayments\\' . $name, $names ) );
		return array(
			'a class next to a function'              => array( array( $path => "<?php\nclass WC_Payments_Extra {}\nfunction a() {}\n" ), array(), 'declares a class and a function' ),
			'a class that is declared twice'          => array( array( $path => "<?php\nclass WC_Payments {}\n" ), array(), 'is declared twice' ),
			'code that does not parse'                => array( array( $path => "<?php\nclass {\n" ), array(), 'not valid PHP' ),
			'code that the rules would break'         => array( array( 'includes/class-wc-payments.php' => "<?php declare( strict_types=1 ); class WC_Payments {}\n" ), array(), 'The rules turn includes/class-wc-payments.php into code that is not valid PHP' ),
			'two classes with one new name'           => array( $new, array( 'WC_Payments_Extra' => 'Account' ), 'would both be named' ),
			'one namespace that goes to two places'   => array(
				array(
					'includes/a.php' => "<?php\nnamespace WCPay\\Exceptions;\nclass Other {}\n",
				),
				array( 'WCPay\\Exceptions\\Other' => 'Elsewhere\\Other' ),
				'go to two places',
			),
			'a short name for two classes'            => array( array( 'includes/a.php' => "<?php\nnamespace WCPay\\Exceptions;\nuse WCPay\\Other\\Account;\nuse WC_Payments_Account as Account;\nnew Account();\n" ), array(), 'would mean two classes' ),
			'a namespace with braces'                 => array( array( 'includes/a.php' => "<?php\nnamespace WCPay {\n\tclass Foo_Bar {}\n}\n" ), array(), 'namespaces with braces are not supported' ),
			'a group import that splits'              => array(
				array(
					'includes/a.php' => "<?php\nnamespace WCPay\\Exceptions\\Deep;\nclass Thing {}\n",
					'includes/b.php' => "<?php\nuse WCPay\\Exceptions\\{API_Exception, Deep\\Thing};\nnew API_Exception();\n",
				),
				array( 'WCPay\\Exceptions\\Deep\\Thing' => 'Elsewhere\\Thing' ),
				'moves away from the rest of its `use` group',
			),
			'a main file without a version'           => array(
				array(
					'woocommerce-payments.php' => '<?php
/**
 * WC requires at least: 7.6
 * Requires at least: 6.0
 * Another Version: 1.0
 */
',
				),
				array(),
				'has no line " * Version: <version>"',
			),
			'a class in the place of a generated one' => array( array( 'includes/class-a.php' => "<?php\nclass WC_Payments_A {}\n" ), array( 'WC_Payments_A' => 'Legacy\\ExtensionHeader' ), 'includes/class-a.php and a generated file would both go to' ),
			'a file without a place in core'          => array( array( 'assets/css/new.css' => 'a {}' ), array(), 'These files have no place in core: assets/css/new.css. Decide where' ),
			'a name outside the known namespaces'     => array( array( $test => "<?php\nclass A_Test {}\n" ), array( 'A_Test' => '\\Elsewhere\\A_Test' ), 'which is in none of the namespaces' ),
			'a test file with two rows'               => array( array( $test => "<?php\nclass A_Test {}\nclass B_Test {}\n" ), $rows( 'A_Test', 'B_Test' ), 'exactly one of its classes must have a row' ),
			'two helpers with one old name'           => array(
				array(
					$test                   => "<?php\nclass A_Test {}\nclass Double {}\n",
					'tests/unit/test-b.php' => "<?php\nclass B_Test {}\nclass Double {}\n",
				),
				array( 'B_Test' => '\\Automattic\\WooCommerce\\Tests\\Internal\\WooPayments\\Other\\B_Test' ) + $rows( 'A_Test' ),
				'the test class Double',
			),
			'two tests with one new name'             => array(
				array(
					$test                   => "<?php\nclass A_Test {}\n",
					'tests/unit/test-b.php' => "<?php\nclass B_Test {}\n",
				),
				array( 'B_Test' => $rows( 'A_Test' )['A_Test'] ) + $rows( 'A_Test' ),
				'is there already under the old or the new name',
			),
			'a test named like a product class'       => array( array( $test => "<?php\nclass WC_Payments_Account {}\n" ), array(), 'the test class WC_Payments_Account' ),
			'two files with one place'                => array(
				array(
					'multi-currency/a.css' => '',
					'woopayments/a.css'    => '',
				) + array(
					'includes/A.txt' => '',
					'includes/a.txt' => '',
				),
				array(),
				'would both go to',
			),
		);
	}

	/**
	 * The rewriter stops at a tree that cannot become core code.
	 *
	 * @dataProvider impossible
	 * @param array<string, string> $files   Files to add to the extension.
	 * @param array<string, string> $names   Names to add to the table.
	 * @param string                $message Part of the reason.
	 */
	public function test_impossible_trees_stop_the_run( array $files, array $names, string $message ): void {
		$this->expectException( Stopped::class );
		$this->expectExceptionMessage( $message );
		TinyExtension::rewrite( $files, $names );
	}

	/**
	 * Each function that identifies a callback by its class name keeps the old one. A function that uses it on the spot gets the
	 * new one.
	 */
	public function test_functions_that_take_a_callback(): void {
		$path = 'includes/class-wc-payments.php';
		$code = static fn( string $call ): string => TinyExtension::rewrite( array( $path => "<?php\nclass WC_Payments {\n\tfunction a( \$b ) {\n\t\t$call;\n\t}\n}\n" ) )->written['plugins/woocommerce/src/Internal/WooPayments/WooPayments.php']['text'];
		foreach ( array( 'add_action', 'add_filter', 'remove_action', 'remove_filter', 'has_action', 'has_filter', 'register_deactivation_hook' ) as $function ) {
			$this->assertStringContainsString( "$function( 'a', [ 'WC_Payments_Account', 'b' ] );", $code( "$function( 'a', [ WC_Payments_Account::class, 'b' ] )" ) );
		}
		$this->assertStringContainsString( "spl_autoload_register( [ 'WC_Payments_Account', 'b' ] );", $code( "spl_autoload_register( [ WC_Payments_Account::class, 'b' ] )" ) );
		foreach ( array( 'call_user_func( %s, $b )', 'is_callable( %s )', 'array_map( %s, $b )', '$this->array_map_recursive( $b, %s )', '$this->assertSame( %s, $b )' ) as $call ) {
			$this->assertStringContainsString( sprintf( $call, "[ Account::class, 'b' ]" ) . ';', $code( sprintf( $call, "[ WC_Payments_Account::class, 'b' ]" ) ) );
		}
	}

	/**
	 * Includes that stay: a class file that a test includes itself, and a file of WordPress.
	 */
	public function test_includes_that_stay(): void {
		$test = "require_once __DIR__ . '/../../includes/class-wc-payments-account.php';";
		$file = 'tests/unit/bootstrap.php';
		$this->assertStringContainsString( "/Account.php';", TinyExtension::contents( TinyExtension::rewrite( array( $file => "<?php\n$test\n" ) ) )['plugins/woocommerce/tests/php/src/Internal/WooPayments/bootstrap.php'] );
		$line = "require_once ABSPATH . 'wp-admin/includes/plugin.php';";
		$code = "<?php\nclass WC_Payments {\n\tfunction a() {\n\t\t$line\n\t}\n}\n";
		$this->assertStringContainsString( $line, TinyExtension::rewrite( array( 'includes/class-wc-payments.php' => $code ) )->written['plugins/woocommerce/src/Internal/WooPayments/WooPayments.php']['text'] );
	}

	/**
	 * Code next to the stops above that the rules do know, so they must not stop at it.
	 */
	public function test_known_code_does_not_stop_the_run(): void {
		$code   = "<?php\ndefined( 'ABSPATH' ) || exit;\nif ( ! interface_exists( X::class ) && isset( \$_GET['a'] ) && 'b' === \$_GET['a'] ) {\n\twp_die();\n}\n"
			. "class WC_Payments {\n\tfunction a( \$b ) {\n\t\t\$c = WCPAY_ABSPATH . 'dist/a.asset.php';\n\t\t\$d = __DIR__ . '/data';\n\t\t\$e = \$d . '/a.json';\n\t\t\$f = \"\$d/{\$b}.json\";\n"
			. "\t\tarray_map( [ self::class, 'a' ], \$b );\n\t\tfile_exists( \$c );\n\t\treturn plugins_url( \"dist/{\$b}.svg\", WCPAY_PLUGIN_FILE );\n\t}\n} // Done.\n";
		$result = TinyExtension::rewrite(
			array(
				'includes/class-wc-payments.php' => $code,
				'includes/data/a.json'           => '{}',
				'includes/data/b.json'           => '{}',
			)
		)->written['plugins/woocommerce/src/Internal/WooPayments/WooPayments.php']['text'];
		$this->assertStringContainsString( "\$d = __DIR__ . '/../../../includes/woopayments/data';", $result );
		$this->assertStringContainsString( "\$e = \$d . '/a.json';", $result, 'The variable already leads to the new place.' );
		$this->assertStringContainsString( "array_map( [ self::class, 'a' ]", $result );

		$code   = "<?php\nuse function WCPay\\format_amount;\nclass WC_Payments {\n\tconst M = 'a';\n\tfunction a( \$b ) {\n\t\tformat_amount( strlen( \$b ) );\n\t\tadd_action( 'a', [ \$this, self::M ] );\n"
			. "\t\tadd_action( \$this->hook(), [ \$this, 'a' ] );\n\t\tadd_action( 'a', function () { new WC_Payments_Account(); } );\n\t\tadd_action( 'a', static fn() => WC_Payments_Account::class );\n\t\t\$c = 'WC_' . \$b;\n\t\t\$d = sprintf( 'WC_%s', \$b );\n"
			. "\t\t\$e = \"\$b WC_Payments_\";\n\t\t\$f = __( ... );\n\t\t\$g = [ 'a/b/', 'includes/exceptions' ];\n\t\t\$h = [ \\WC_Order::class, \$b ];\n\t\t\$i = \\WC_Order::class . '::x';\n\t\t\$j = [ self::M, \$b ];\n\t\t\$k = self::class . 'x';\n\t\twc_get_template( 'emails/a.php', [], '', WCPAY_ABSPATH . 'templates/' );\n\t\treturn is_subclass_of( \$b, 'WC_Payments_Account' );\n\t}\n}\n";
		$result = TinyExtension::rewrite(
			array(
				'includes/class-wc-payments.php' => $code,
				'templates/emails/a.php'         => '',
			)
		)->written['plugins/woocommerce/src/Internal/WooPayments/WooPayments.php']['text'];
		$this->assertStringContainsString( "is_subclass_of( \$b, 'Automattic\\WooCommerce\\Internal\\WooPayments\\Account' )", $result );
		$this->assertStringContainsString( '[ $this, self::M ]', $result );
	}

	/**
	 * The class that decides where scripts, styles and images are, as the extension has it, and the ways to ask it that do not
	 * stop the run: a file that is there, the beginning of one, a built file, and a helper that passes on what it was given. Tests may name files of their own.
	 */
	public function test_assets(): void {
		$locator = 'src/Internal/PluginManagement/AssetLocator.php';
		$code    = "<?php\nuse WCPay\\Internal\\PluginManagement\\AssetLocator;\nclass WC_Payments {\n\tpublic static function get_file_version( \$file ) {\n\t\treturn filemtime( AssetLocator::get_path( \$file . '.php' ) );\n\t}\n"
			. "\tfunction a( \$b ) {\n\t\tAssetLocator::get_url( 'assets/images/a.svg' );\n\t\tAssetLocator::get_url( 'assets/images/' . \$b . '.svg' );\n\t\tAssetLocator::get_path( \"assets/images/{\$b}.svg\" );\n\t\tAssetLocator::get_url( 'dist/' );\n\t\tself::get_file_version( 'dist/a' );\n\t}\n}\n";
		$result  = TinyExtension::rewrite(
			array(
				$locator                         => "<?php\nnamespace WCPay\\Internal\\PluginManagement;\nclass AssetLocator {\n\tpublic static function get_url( string \$file ): string {\n\t\treturn plugins_url( \$file, WCPAY_PLUGIN_FILE );\n\t}\n\tpublic static function get_path( string \$file ): string {\n\t\treturn WCPAY_ABSPATH . \$file;\n\t}\n}\n",
				'includes/class-wc-payments.php' => $code,
				'assets/images/a.svg'            => '',
				'tests/unit/test-assets.php'     => "<?php\nWC_Payments::get_file_version( 'tests/unit/none' );\n",
			),
			array( 'WCPay\\Internal\\PluginManagement\\AssetLocator' => 'PluginManagement\\AssetLocator' )
		)->written;
		$this->assertStringContainsString( 'return plugins_url( self::get_place( $file ), WC_PLUGIN_FILE );', $result['plugins/woocommerce/src/Internal/WooPayments/PluginManagement/AssetLocator.php']['text'] );
		$this->assertStringContainsString( "AssetLocator::get_url( 'assets/images/a.svg' );", $result['plugins/woocommerce/src/Internal/WooPayments/WooPayments.php']['text'], 'The names stay: only the class knows the places.' );
	}

	/**
	 * Text domains in a script: every form that the extension's client uses, and next to them what must stay.
	 */
	public function test_text_domains_in_scripts(): void {
		$text = "import { __, _n } from '@wordpress/i18n';\n// Not __( 'SAME' ), and `Größe` before a call.\n/* translators: %d: count */\n_n(\n\t'%d (one)',\n\t'%d payments',\n\tcount,\n\t\"SLUG\",\n);\ni18n.__( `It's`, 'SLUG' );\n__( 'Ours already', 'woocommerce' );\nsetLocaleData( data, 'SLUG' );\nis( 'woocommerce-payments', 1 );\nis( 'woocommerce-payments' );\njest.mock( 'i18n', () => ( { __: ( text ) => text, _n( one ) { return one; } } ) );\nwp.i18n[ '__' ]( 'Größe', /* why */ 'SLUG' /* not */ );\n( 0, i18n._x )( 'Pay', 'verb', `SLUG` );\nconst source = { slug: 'woocommerce-payments' };\n";
		$path = 'client/new.jsx';
		$code = TinyExtension::rewrite(
			array(
				$path => strtr(
					$text,
					array(
						'SLUG' => 'woocommerce-payments',
						'SAME' => 'woocommerce-payments',
					)
				),
			)
		)->written['plugins/woocommerce/client/woopayments/client/new.jsx'];
		$this->assertSame(
			strtr(
				$text,
				array(
					'SLUG' => 'woocommerce',
					'SAME' => 'woocommerce-payments',
				)
			),
			$code['text']
		);
		$this->assertSame( array(), TinyExtension::rewrite( array( 'client/a.css' => "a { b: is( 'woocommerce-payments' ); }\n" ) )->edits['client/a.css'] ?? array() );
	}

	/**
	 * Every ending that a script can have is read, for text domains and for paths.
	 */
	public function test_the_endings_of_scripts(): void {
		foreach ( array( 'js', 'jsx', 'mjs', 'cjs', 'ts', 'tsx', 'mts', 'cts' ) as $ending ) {
			$code = TinyExtension::rewrite( array( "client/a.$ending" => "__( 'Pay', 'woocommerce-payments' );\n" ) )->written[ "plugins/woocommerce/client/woopayments/client/a.$ending" ];
			$this->assertSame( "__( 'Pay', 'woocommerce' );\n", $code['text'], $ending );
			$this->assertTrue( OtherFiles::reads( "client/a.$ending" ), $ending );
		}
		$this->assertTrue( OtherFiles::reads( 'client/a.scss' ) );
		$this->assertFalse( OtherFiles::reads( 'client/a.json' ) );
	}

	/**
	 * Two rules that change the same text stop the run. The one overlap that is allowed is a change inside text that goes, or
	 * that a person has written for core.
	 */
	public function test_overlapping_edits(): void {
		$edits = array( new Edit( 0, 3, 'x', 'one' ), new Edit( 4, 9, '', 'two' ), new Edit( 5, 6, 'y', 'three' ) );
		$this->assertSame( 'x c', Edit::apply( 'aaa bbbbbc', Edit::in_order( Edit::without_covered( $edits ) ), 'a.php' ) );
		$this->assertSame( 'aaa zc', Edit::apply( 'aaa bbbbbc', Edit::in_order( Edit::without_covered( array( new Edit( 5, 6, 'y', 'one' ), new Edit( 4, 9, 'z', 'two', true ) ) ) ), 'a.php' ) );
		$this->expectException( Stopped::class );
		$this->expectExceptionMessage( 'the rule two changes text that another rule already changed' );
		Edit::apply( 'aaa bbb', Edit::in_order( Edit::without_covered( array( new Edit( 0, 5, 'x', 'one' ), new Edit( 4, 7, 'y', 'two' ) ) ) ), 'a.php' );
	}

	/**
	 * Every reviewed exception has a reason, and is on a list the code knows.
	 */
	public function test_every_exception_has_a_reason(): void {
		$lists = Json::read( TinyExtension::PACKAGE . '/config/exceptions.json' );
		$this->assertEqualsCanonicalizing( array( ...array_keys( UnclearCode::LISTS ), 'left_out_classes', 'removable_conditions', 'leftover_comments' ), array_keys( $lists ) );
		$config = Config::read( TinyExtension::PACKAGE . '/config/exceptions.json' );
		foreach ( array_keys( $lists ) as $name ) {
			foreach ( $config->rows( (string) $name ) as $row ) {
				$this->assertNotSame( '', trim( $row->text( 'reason' ) ) );
			}
		}
	}

	/**
	 * What a row decides: a text under "class_names" gets the new name, also twice on a line, and a pair under
	 * "hook_callbacks" keeps the old one.
	 */
	public function test_what_an_exception_decides(): void {
		$file   = 'includes/class-wc-payments.php';
		$lines  = array(
			'class_names'    => "\$c = array( 'WC_Payments_Account', 'WC_Payments_Account', 1 );",
			'hook_callbacks' => "\$d = array( WC_Payments_Account::class, 'b' );",
		);
		$rows   = array_map(
			static fn( string $line ): array => array(
				array(
					'file'   => $file,
					'line'   => $line,
					'reason' => 'For the test.',
				),
			),
			$lines
		);
		$folder = Folders::make();
		Folders::write( $folder, array( 'exceptions.json' => (string) json_encode( $rows + Json::read( TinyExtension::PACKAGE . '/config/exceptions.json' ) ) ) );
		$result = TinyExtension::rewrite( array( $file => "<?php\nclass WC_Payments {\n\tfunction a() {\n\t\t" . implode( "\n\t\t", $lines ) . "\n\t}\n}\n" ), array(), Config::read( "$folder/exceptions.json" ) )->written['plugins/woocommerce/src/Internal/WooPayments/WooPayments.php']['text'];
		$name   = TinyExtension::ROOT . '\\Account';
		$this->assertStringContainsString( "\$c = array( '$name', '$name', 1 );", $result );
		$this->assertStringContainsString( "\$d = array( 'WC_Payments_Account', 'b' );", $result );
	}

	/**
	 * An exception holds for its own file only: the same line in another file stops the run.
	 */
	public function test_an_exception_is_for_one_file(): void {
		$row = Config::read( TinyExtension::PACKAGE . '/config/exceptions.json' )->rows( 'includes' )[0];
		$add = static fn( string $path ): array => array( $path => "<?php\n" . $row->text( 'line' ) . "\n" );
		TinyExtension::rewrite( $add( $row->text( 'file' ) ) );
		$this->expectException( Stopped::class );
		$this->expectExceptionMessage( 'includes/other.php line 2' );
		TinyExtension::rewrite( $add( 'includes/other.php' ) );
	}
}
