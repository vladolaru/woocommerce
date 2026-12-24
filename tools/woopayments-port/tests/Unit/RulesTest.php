<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\Unit;

use Automattic\WooCommerce\WooPaymentsPort\Config;
use Automattic\WooCommerce\WooPaymentsPort\Json;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Edit;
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
		$this->assertEqualsCanonicalizing( array_map( static fn( string $rule ): string => $rule::id(), Rewriter::RULES ), $with_example );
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
		return array(
			// Names of classes.
			'a callback whose class is only known at run time' => array( $file, $method( "add_action( 'init', [ static::class, 'b' ] );" ), 'known only when the code runs', 4 ),
			'a callback in a variable'                  => array( $file, $method( "\$c = [ WC_Payments_Account::class, 'b' ]; add_action( 'init', \$c );" ), $hook, 4 ),
			'a callback of whatever class calls it'     => array( $file, $method( "add_action( 'init', [ get_called_class(), 'b' ] );" ), 'known only when the code runs', 4 ),
			'a callback of the class of an object'      => array( $file, $method( "add_action( 'init', [ \$this::class, 'b' ] );" ), 'known only when the code runs', 4 ),
			'an autoloader that comes from a call'      => array( $file, $method( 'spl_autoload_register( $this->loader() );' ), 'result of a call', 4 ),
			'a callback in a variable, with a text'     => array( $file, $method( "\$c = [ 'WC_Payments_Account', 'b' ];" ), $hook, 4 ),
			'a callback in a property'                  => array( $file, $method( "\$this->c = [ __CLASS__, 'b' ];" ), $hook, 4 ),
			'a callback given to an unknown function'   => array( $file, $method( "\$this->hook( [ self::class, 'b' ] );" ), $hook, 4 ),
			'a callback that comes from a call'         => array( $file, $method( "add_action( 'init', \$this->callback() );" ), 'result of a call', 4 ),
			'a class name in a comparison'              => array( $file, $method( "return 'WC_Payments_Account' === \$b;" ), $name, 4 ),
			'a class name in a variable'                => array( $file, $method( "\$c = 'WC_Payments_Account'; new \$c();" ), $name, 4 ),
			'a class name in an unknown function'       => array( $file, $method( "\$this->log( 'WC_Payments_Account' );" ), $name, 4 ),
			'a class name in a constant'                => array( $file, "<?php\nclass WC_Payments {\n\tconst A = 'WC_Payments_Account';\n}\n", $name, 3 ),
			'a class name in a nowdoc'                  => array( $file, "<?php\nclass WC_Payments {\n\tfunction a() {\n\t\treturn class_exists( <<<'A'\nWC_Payments_Account\nA );\n\t}\n}\n", 'heredoc or nowdoc', 4 ),
			'a namespace in a text'                     => array( $file, $method( "return 'WCPay\\\\Exceptions\\\\' . \$b;" ), 'beginning of a class name', 4 ),
			'the namespace itself, where it changes'    => array( 'includes/exceptions/class-api-exception.php', "<?php\nnamespace WCPay\\Exceptions;\nclass API_Exception {\n\tfunction a() {\n\t\treturn __NAMESPACE__ . '\\\\Other';\n\t}\n}\n", 'The namespace of this file changes', 5 ),
			'a class name made from parts'              => array( $file, $method( 'return "WCPay\\\\Exceptions\\\\{$b}";' ), 'puts a class name together', 4 ),
			'a function used by its full name'          => array( $file, "<?php\nnamespace WCPay\\Other;\nnew \\WC_Payments_Account( \\WCPay\\Exceptions\\code() );\n", 'is not imported', 3 ),
			'a function used by its short name'         => array( $file, "<?php\nnamespace WCPay;\nclass WC_Payments_Extra {\n\tfunction a() {\n\t\treturn format_amount( 1 );\n\t}\n}\n", 'is not imported', 5 ),
			'a function used by a part of its name'     => array( $file, "<?php\nnamespace WCPay\\Exceptions;\nuse WCPay as Pay;\nPay\\format_amount( 1 );\nclass A {}\n", 'is not imported', 4 ),
			'a constant in a namespace'                 => array( 'includes/new.php', "<?php\nnamespace WCPay;\nconst A = 1;\n", 'This constant is in a namespace', 3 ),
			'a callback with a method that is not text' => array( $file, $method( "add_action( 'init', [ WC_Payments_Account::class, \$b ] );" ), $form, 4 ),
			'a callback with keys'                      => array( $file, $method( "add_action( 'init', array( 0 => WC_Payments_Account::class, 1 => 'b' ) );" ), $form, 4 ),
			'a callback with one of two classes'        => array( $file, $method( "add_action( 'init', [ \$b ? WC_Payments_Account::class : self::class, 'b' ] );" ), $form, 4 ),
			'a callback glued to a text'                => array( $file, $method( "add_action( 'init', WC_Payments_Account::class . '::b' );" ), $form, 4 ),
			'a callback with __CLASS__ glued to a text' => array( $file, $method( "add_filter( 'a', __CLASS__ . '::b' );" ), $form, 4 ),
			'a class name glued with a dot'             => array( $file, $method( "\$c = 'WC_Payments_' . \$b; new \$c();" ), 'puts a class name together', 4 ),
			'a class name glued in quotes'              => array( $file, $method( '$c = "WC_Payments_{$b}"; new $c();' ), 'puts a class name together', 4 ),
			'a class name glued with sprintf'           => array( $file, $method( "\$c = sprintf( 'WC_Payments_%s', \$b ); new \$c();" ), 'puts a class name together', 4 ),
			// Paths.
			'a path with a variable'                    => array( $file, $method( "return __DIR__ . '/class-' . \$b . '.php';" ), 'different places in core', 4 ),
			'a path that is all variable'               => array( $file, $method( 'return WCPAY_ABSPATH . $b;' ), $folder, 4 ),
			'a path in double quotes'                   => array( $file, $method( 'return __DIR__ . "/class-{$b}.php";' ), 'different places in core', 4 ),
			'a path that starts in double quotes'       => array( $file, $method( '$c = __DIR__; return "$c/a.php";' ), $folder, 4 ),
			'a path made with sprintf'                  => array( $file, $method( "return sprintf( '%s/a.php', __DIR__ );" ), $folder, 4 ),
			'a path given to a function'                => array( $file, $method( 'return glob( trailingslashit( __DIR__ ) );' ), $folder, 4 ),
			'a path variable that is set twice'         => array( $file, $method( "\$c = __DIR__; if ( \$b ) { \$c = \$b; } return \$c . '/a.php';" ), 'more than once', 4 ),
			'a path variable that is also a parameter'  => array( $file, "<?php\nclass WC_Payments {\n\tfunction a( \$c ) {\n\t\treturn \$c . '/a.php';\n\t}\n\tfunction b() {\n\t\t\$c = __DIR__;\n\t}\n}\n", 'more than once', 4 ),
			'the folder above a path variable'          => array( $file, $method( "\$c = __DIR__ . '/class-wc-payments-account.php'; return dirname( \$c );" ), $folder, 4 ),
			'a folder whose files scatter'              => array( $file, $method( "return WCPAY_ABSPATH . 'includes/';" ), 'different places in core', 4 ),
			'a file that is not there'                  => array( $file, $method( "return WCPAY_ABSPATH . 'includes/none.php';" ), 'are not in the extension', 4 ),
			'a path with escaped characters'            => array( $file, $method( 'return __DIR__ . "/wcpay\\x2dfunctions.php";' ), 'escaped characters', 4 ),
			'an address of a file that moves away'      => array( $file, $method( "return plugins_url( 'includes/wcpay-functions.php', WCPAY_PLUGIN_FILE );" ), 'the address would be wrong', 4 ),
			'an address that is glued together'         => array( $file, $method( "return plugins_url( 'includes/' . \$b . '.php', WCPAY_PLUGIN_FILE );" ), 'the address would be wrong', 4 ),
			'an address in a variable'                  => array( $file, $method( 'return plugins_url( $b, WCPAY_PLUGIN_FILE );' ), 'start of this address', 4 ),
			'an address from another main file text'    => array( $file, $method( "return plugins_url( 'includes/wcpay-functions.php', \$b->file() );" ), 'the address would be wrong', 4 ),
			'an asset that is not there'                => array( $file, $method( "return AssetLocator::get_url( 'assets/none.svg' );" ), 'does not have this file', 4 ),
			'an asset whose folder is not there'        => array( $file, $method( 'return AssetLocator::get_path( "assets/none/{$b}.svg" );' ), 'does not have this file', 4 ),
			'an asset in an unknown folder'             => array( $file, $method( "return \$this->settings->get_asset_url( 'client/index.js' );" ), 'knows no other folder', 4 ),
			'an asset with a slash in front'            => array( $file, $method( "return AssetLocator::get_url( '/dist/' );" ), 'knows no other folder', 4 ),
			'an asset in a variable'                    => array( $file, $method( 'return AssetLocator::get_url( $b );' ), 'knows no other folder', 4 ),
			'an asset one call up'                      => array( $file, $method( "self::register_script_with_dependencies( 'a', 'assets/none', [] );" ), 'does not have this file', 4 ),
			'an asset that is not there, in a test'     => array( 'tests/unit/test-new.php', "<?php\nAssetLocator::get_url( 'assets/none.svg' );\n", 'does not have this file', 2 ),
			'a path variable that a loop sets'          => array( $file, $method( "\$c = __DIR__; foreach ( \$b as \$c ) {} return \$c . '/a.php';" ), 'more than once', 4 ),
			'a path variable that is global'            => array( $file, $method( "global \$c; \$c = __DIR__; return \$c . '/a.php';" ), 'more than once', 4 ),
			'a path variable that is static'            => array( $file, $method( "static \$c; \$c = __DIR__; return \$c . '/a.php';" ), 'more than once', 4 ),
			'a path variable that is a reference'       => array( $file, $method( "\$c = __DIR__; \$c = &\$b; return \$c . '/a.php';" ), 'more than once', 4 ),
			'an unknown use of __FILE__'                => array( $file, $method( 'return plugins_url( $b, __FILE__ );' ), 'what the code does with its path', 4 ),
			'the path of the file in a variable'        => array( $file, $method( '$c = __FILE__; return dirname( $c );' ), 'what the code does with its path', 4 ),
			'a path variable that grows'                => array( $file, $method( "\$c = __DIR__; \$c .= '/b'; return \$c . '/a.php';" ), 'more than once', 4 ),
			// Files that load.
			'an include of an unknown file'             => array( $file, $method( 'include $b;' ), 'cannot work out which file', 4 ),
			'an include that shares its line'           => array( $file, $method( "\$c = 1; include __DIR__ . '/class-wc-payments-account.php';" ), 'other code shares it', 4 ),
			'a condition nobody reviewed'               => array( $file, "<?php\nclass WC_Payments {\n\tfunction a() {\n\t\tif ( \$this->b() ) {\n\t\t\tinclude __DIR__ . '/class-wc-payments-account.php';\n\t\t}\n\t}\n}\n", 'removable_conditions', 5 ),
			'a condition with an else'                  => array( $file, "<?php\nclass WC_Payments {\n\tfunction a() {\n\t\tif ( is_admin() ) {\n\t\t\tinclude __DIR__ . '/class-wc-payments-account.php';\n\t\t} else {\n\t\t\t\$this->b();\n\t\t}\n\t}\n}\n", 'would be empty', 5 ),
			'a class file that includes functions'      => array( $file, "<?php\nrequire_once __DIR__ . '/wcpay-functions.php';\nclass WC_Payments {}\n", 'would load later than now', 2 ),
			'a class file that runs code'               => array( $file, "<?php\nclass WC_Payments {}\nWC_Payments::init();\n", $runs, 3 ),
			'a guard that does something'               => array( $file, "<?php\nif ( ! start_payments() ) {\n\treturn;\n}\nclass WC_Payments {}\n", $runs, 2 ),
			'a guard with an else'                      => array( $file, "<?php\nif ( ! defined( 'ABSPATH' ) ) {\n\texit;\n} else {\n\tstart_payments();\n}\nclass WC_Payments {}\n", $runs, 2 ),
			'a guard with a value that is stored'       => array( $file, "<?php\nif ( ! ( \$a = defined( 'ABSPATH' ) ) ) {\n\texit;\n}\nclass WC_Payments {}\n", $runs, 2 ),
			'a guard that does something and exits'     => array( $file, "<?php\ndefined( 'ABSPATH' ) || start_payments();\nclass WC_Payments {}\n", $runs, 2 ),
			'a guard that exits with a call'            => array( $file, "<?php\ndefined( 'ABSPATH' ) || exit( log_it() );\nclass WC_Payments {}\n", $runs, 2 ),
			'a class in an else'                        => array( 'includes/class-new.php', "<?php\nif ( defined( 'A' ) ) {\n\tclass WC_Payments_Extra {}\n} else {\n\tclass WC_Payments_Extra {}\n}\n", 'where the rules do not look', 5 ),
			'a class in a function'                     => array( 'includes/new.php', "<?php\nfunction a() {\n\tclass WC_Payments_Extra {}\n}\n", 'where the rules do not look', 3 ),
			'an enum'                                   => array( 'includes/new.php', "<?php\nnamespace WCPay;\nenum Extra {}\n", 'no rule for enums', 3 ),
			'two classes in a file'                     => array( 'includes/class-new.php', "<?php\nclass WC_Payments_Extra {}\nclass WC_Payments_Two {}\n", 'more than one class', 3 ),
			'a class with code behind it'               => array( $file, "<?php\nclass WC_Payments {} ?>\n", 'has more code on it', 2 ),
			'a class with a comment that ends PHP'      => array( $file, "<?php\nclass WC_Payments {} // Done. ?>\n", 'has more code on it', 2 ),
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
			TinyExtension::rewrite( array( $path => $code ) );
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
		return array(
			'a class next to a function'            => array( array( $path => "<?php\nclass WC_Payments_Extra {}\nfunction a() {}\n" ), array(), 'declares a class and a function' ),
			'a class that is declared twice'        => array( array( $path => "<?php\nclass WC_Payments {}\n" ), array(), 'is declared twice' ),
			'code that does not parse'              => array( array( $path => "<?php\nclass {\n" ), array(), 'not valid PHP' ),
			'code that the rules would break'       => array( array( 'includes/class-wc-payments.php' => "<?php declare( strict_types=1 ); class WC_Payments {}\n" ), array(), 'The rules turn includes/class-wc-payments.php into code that is not valid PHP' ),
			'two classes with one new name'         => array( $new, array( 'WC_Payments_Extra' => 'Account' ), 'would both be named' ),
			'one namespace that goes to two places' => array(
				array(
					'includes/a.php' => "<?php\nnamespace WCPay\\Exceptions;\nclass Other {}\n",
				),
				array( 'WCPay\\Exceptions\\Other' => 'Elsewhere\\Other' ),
				'go to two places',
			),
			'a short name for two classes'          => array( array( 'includes/a.php' => "<?php\nnamespace WCPay\\Exceptions;\nuse WCPay\\Other\\Account;\nuse WC_Payments_Account as Account;\nnew Account();\n" ), array(), 'would mean two classes' ),
			'a namespace with braces'               => array( array( 'includes/a.php' => "<?php\nnamespace WCPay {\n\tclass Foo_Bar {}\n}\n" ), array(), 'namespaces with braces are not supported' ),
			'a group import that splits'            => array(
				array(
					'includes/a.php' => "<?php\nnamespace WCPay\\Exceptions\\Deep;\nclass Thing {}\n",
					'includes/b.php' => "<?php\nuse WCPay\\Exceptions\\{API_Exception, Deep\\Thing};\nnew API_Exception();\n",
				),
				array( 'WCPay\\Exceptions\\Deep\\Thing' => 'Elsewhere\\Thing' ),
				'moves away from the rest of its `use` group',
			),
			'a main file without autoloader'        => array( array( 'woocommerce-payments.php' => "<?php\nrequire __DIR__ . '/includes/wcpay-functions.php';\n" ), array(), 'no place to register the old names' ),
			'two files with one place'              => array(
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
	 * Code next to the stops above that the rules do know, so they must not stop at it.
	 */
	public function test_known_code_does_not_stop_the_run(): void {
		$code   = "<?php\ndefined( 'ABSPATH' ) || exit;\nif ( ! interface_exists( X::class ) && isset( \$_GET['a'] ) && 'b' === \$_GET['a'] ) {\n\twp_die();\n}\n"
			. "class WC_Payments {\n\tfunction a( \$b ) {\n\t\t\$c = WCPAY_ABSPATH . 'dist/a.asset.php';\n\t\t\$d = __DIR__ . '/data';\n\t\t\$e = \$d . '/a.json';\n\t\t\$f = \"\$d/{\$b}.json\";\n"
			. "\t\tarray_map( [ self::class, 'a' ], \$b );\n\t\tfile_exists( \$c );\n\t\treturn plugins_url( \"assets/{\$b}.svg\", WCPAY_PLUGIN_FILE );\n\t}\n} // Done.\n";
		$result = TinyExtension::rewrite(
			array(
				'includes/class-wc-payments.php' => $code,
				'includes/data/a.json'           => '{}',
				'includes/data/b.json'           => '{}',
				'assets/a.svg'                   => '',
			)
		)->written['plugins/woocommerce/src/Internal/WooPayments/WooPayments.php']['text'];
		$this->assertStringContainsString( "\$d = __DIR__ . '/../../../includes/woopayments/data';", $result );
		$this->assertStringContainsString( "\$e = \$d . '/a.json';", $result, 'The variable already leads to the new place.' );
		$this->assertStringContainsString( "array_map( [ self::class, 'a' ]", $result );

		$code   = "<?php\nuse function WCPay\\format_amount;\nclass WC_Payments {\n\tconst M = 'a';\n\tfunction a( \$b ) {\n\t\tformat_amount( strlen( \$b ) );\n\t\tadd_action( 'a', [ \$this, self::M ] );\n"
			. "\t\tadd_action( \$this->hook(), [ \$this, 'a' ] );\n\t\tadd_action( 'a', function () { new WC_Payments_Account(); } );\n\t\tadd_action( 'a', static fn() => WC_Payments_Account::class );\n\t\t\$c = 'WC_' . \$b;\n\t\t\$d = sprintf( 'WC_%s', \$b );\n"
			. "\t\t\$e = \"\$b WC_Payments_\";\n\t\treturn is_subclass_of( \$b, 'WC_Payments_Account' );\n\t}\n}\n";
		$result = TinyExtension::rewrite( array( 'includes/class-wc-payments.php' => $code ) )->written['plugins/woocommerce/src/Internal/WooPayments/WooPayments.php']['text'];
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
			. "\tfunction a( \$b ) {\n\t\tAssetLocator::get_url( 'assets/a.svg' );\n\t\tAssetLocator::get_url( 'assets/' . \$b . '.svg' );\n\t\tAssetLocator::get_path( \"assets/{\$b}.svg\" );\n\t\tAssetLocator::get_url( 'dist/' );\n\t\tself::get_file_version( 'dist/a' );\n\t}\n}\n";
		$result  = TinyExtension::rewrite(
			array(
				$locator                         => "<?php\nnamespace WCPay\\Internal\\PluginManagement;\nclass AssetLocator {\n\tpublic static function get_url( string \$file ): string {\n\t\treturn plugins_url( \$file, WCPAY_PLUGIN_FILE );\n\t}\n\tpublic static function get_path( string \$file ): string {\n\t\treturn WCPAY_ABSPATH . \$file;\n\t}\n}\n",
				'includes/class-wc-payments.php' => $code,
				'assets/a.svg'                   => '',
				'tests/unit/test-assets.php'     => "<?php\nWC_Payments::get_file_version( 'tests/unit/none' );\n",
			),
			array( 'WCPay\\Internal\\PluginManagement\\AssetLocator' => 'PluginManagement\\AssetLocator' )
		)->written;
		$this->assertStringContainsString( 'return plugins_url( $file, WCPAY_PLUGIN_FILE );', $result['plugins/woocommerce/src/Internal/WooPayments/PluginManagement/AssetLocator.php']['text'] );
		$this->assertStringContainsString( "AssetLocator::get_url( 'assets/a.svg' );", $result['plugins/woocommerce/src/Internal/WooPayments/WooPayments.php']['text'], 'The names stay: only the class knows the places.' );
	}

	/**
	 * Two rules that change the same text stop the run. The one overlap that is allowed is a change inside deleted text.
	 */
	public function test_overlapping_edits(): void {
		$edits = array( new Edit( 0, 3, 'x', 'one' ), new Edit( 4, 9, '', 'two' ), new Edit( 5, 6, 'y', 'three' ) );
		$this->assertSame( 'x c', Edit::apply( 'aaa bbbbbc', Edit::in_order( Edit::without_deleted( $edits ) ), 'a.php' ) );
		$this->expectException( Stopped::class );
		$this->expectExceptionMessage( 'the rule two changes text that another rule already changed' );
		Edit::apply( 'aaa bbb', Edit::in_order( Edit::without_deleted( array( new Edit( 0, 5, 'x', 'one' ), new Edit( 4, 7, 'y', 'two' ) ) ) ), 'a.php' );
	}

	/**
	 * Every reviewed exception has a reason, and is on a list the code knows.
	 */
	public function test_every_exception_has_a_reason(): void {
		$lists = Json::read( TinyExtension::PACKAGE . '/config/exceptions.json' );
		$this->assertSame( array( ...array_keys( UnclearCode::LISTS ), 'removable_conditions', 'leftover_comments', 'removed_code' ), array_keys( $lists ) );
		$config = Config::read( TinyExtension::PACKAGE . '/config/exceptions.json' );
		foreach ( array_keys( $lists ) as $name ) {
			foreach ( $config->rows( (string) $name ) as $row ) {
				$this->assertNotSame( '', trim( $row->text( 'reason' ) ) );
			}
		}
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
