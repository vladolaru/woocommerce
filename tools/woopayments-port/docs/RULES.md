# The rewriting rules

This page is generated from the code and its fixtures: `composer docs`. A test fails when it is out of date.

Each rule looks at the original source and lists edits; it does not see what the other rules do. The examples show one rule on its own, so the "after" is not finished code. All of them are in `tests/fixtures/rules/`, with the file before and after.

## `left-out-classes`

Core leaves out some classes on purpose: `config/layout.json` lists their files. For each place where carried code uses one, `left_out_classes` in `config/exceptions.json` has the lines of the extension and what core has instead, which can be nothing. A use without a row stops the run. The name in a comment, or in an import that nothing needs, is listed for a person.

A public method stays, because other code may call it. What it did with the class goes, and so does what its comment says about that.

Before:

```php
class WC_Payments {
	/**
	 * Adds a link to the list.
	 *
	 * @deprecated 11.5.0 Use WC_Payments_Retired::add_link() instead.
	 *
	 * @param array $links The links.
	 * @return array The links, with ours first.
	 */
	public function add_link( $links ) {
		wc_deprecated_function( __METHOD__, '11.5.0', 'WC_Payments_Retired::add_link' );

		return ( new WC_Payments_Retired() )->add_link( $links );
	}
}
```

After:

```php
class WC_Payments {
	/**
	 * Does nothing.
	 *
	 * @deprecated 11.5.0 There is no such list in WooCommerce.
	 *
	 * @param array $links The links.
	 * @return array The same links.
	 */
	public function add_link( $links ) {
		wc_deprecated_function( __METHOD__, '11.5.0' );

		return $links;
	}
}
```

Also covered:

- [`02-nothing-instead`](../tests/fixtures/rules/left-out-classes/02-nothing-instead): With nothing in core instead, the lines go, and so do the blank lines that would be left over.

## `test-addresses`

In a test, turns `plugins_url( 'assets/a.svg', WCPAY_PLUGIN_FILE )` into `AssetLocator::get_url( 'assets/a.svg' )`, because in core only that class knows where these files are. Only this exact form changes, with a plain text that begins like a row of "asset_places" in config/rewriter.json. Any other call of `plugins_url()` in a test stays as it is and is listed for a person. This rule leaves a commit of the extension from before that class alone. There the rule `path-literals` looks at the calls.

The address of an image and of a built script. The last call is in another form, so it stays and is listed. The rule `imports` adds the `use` line.

Before:

```php
use WCPay\Exceptions\API_Exception;

class WC_Payments_Icons_Test extends WP_UnitTestCase {
	public function test_icons() {
		$icon = '<img src="' . plugins_url( 'assets/images/check.svg', WCPAY_PLUGIN_FILE ) . '">';
		$this->assertSame(
			\plugins_url(
				"dist/index.js",
				WCPAY_PLUGIN_FILE
			),
			$icon
		);
		$other = plugins_url( 'assets/' . $icon, WCPAY_PLUGIN_FILE );
	}
}
```

After:

```php
use WCPay\Exceptions\API_Exception;

class WC_Payments_Icons_Test extends WP_UnitTestCase {
	public function test_icons() {
		$icon = '<img src="' . AssetLocator::get_url( 'assets/images/check.svg' ) . '">';
		$this->assertSame(
			AssetLocator::get_url(
				"dist/index.js"
			),
			$icon
		);
		$other = plugins_url( 'assets/' . $icon, WCPAY_PLUGIN_FILE );
	}
}
```

Also covered:

- [`02-the-short-name-is-taken`](../tests/fixtures/rules/test-addresses/02-the-short-name-is-taken): When the file has another class of that short name, the full name is written.

## `hook-callbacks`

A static hook callback written as `[ X::class, 'method' ]` gets the old class name as a text. WordPress finds a static callback by its class name, so a plugin that removes our callback by the old name keeps working. A pair that is stored in a variable stops the run, because the tool cannot see where it goes.

A static callback passed to a hook function keeps the old name as a text. A callback on an object is left alone.

Before:

```php
class WC_Payments {
	public static function init( $account ) {
		add_action( 'init', [ WC_Payments_Account::class, 'refresh' ] );
		add_action( 'init', [ __CLASS__, 'start' ] );
		add_action( 'init', [ $account, 'country' ] );
	}
}
```

After:

```php
class WC_Payments {
	public static function init( $account ) {
		add_action( 'init', [ 'WC_Payments_Account', 'refresh' ] );
		add_action( 'init', [ 'WC_Payments', 'start' ] );
		add_action( 'init', [ $account, 'country' ] );
	}
}
```

Also covered:

- [`02-stored`](../tests/fixtures/rules/hook-callbacks/02-stored): A static callback kept in a class constant is compared by name later, so it keeps the old name too.

## `namespace-lines`

Changes the namespace line to the new namespace, and adds one to a file whose classes had none. A file that only declares functions keeps its namespace, because PHP has no alias for a function.

A class without a namespace gets one, below the file comment.

Before:

```php
/**
 * Class WC_Payments_Account
 */

defined( 'ABSPATH' ) || exit;

class WC_Payments_Account {}
```

After:

```php
/**
 * Class WC_Payments_Account
 */

namespace Automattic\WooCommerce\Internal\WooPayments;

defined( 'ABSPATH' ) || exit;

class WC_Payments_Account {}
```

Also covered:

- [`02-changed`](../tests/fixtures/rules/namespace-lines/02-changed): An old namespace becomes the new one.
- [`03-functions-keep-theirs`](../tests/fixtures/rules/namespace-lines/03-functions-keep-theirs): A file with functions keeps its namespace, because the functions keep their names. Nothing changes.
- [`04-below-the-file-comment`](../tests/fixtures/rules/namespace-lines/04-below-the-file-comment): The first comment is about the file, so the line goes below it, also when the comment of the class touches it.

## `imports`

Changes `use` statements to the new names, and adds one for each class that is now in another namespace than the file. When two classes would get the same short name in a file, the import keeps the old short name with `as`.

The import gets the new name. The file gets a namespace, so WC_Logger, which has none, now needs an import.

Before:

```php
use WCPay\Exceptions\API_Exception;

class WC_Payments {
	public function log( WC_Logger $logger, API_Exception $error ) {}
}
```

After:

```php
use Automattic\WooCommerce\Internal\WooPayments\Exceptions\ApiException;
use WC_Logger;

class WC_Payments {
	public function log( WC_Logger $logger, API_Exception $error ) {}
}
```

Also covered:

- [`02-same-short-name`](../tests/fixtures/rules/imports/02-same-short-name): Two classes would both be called ApiException in this file, so one import keeps its old short name.
- [`03-group`](../tests/fixtures/rules/imports/03-group): A grouped import changes its shared part and each name.
- [`04-functions-and-constants`](../tests/fixtures/rules/imports/04-functions-and-constants): Functions keep their namespace, and constants of other packages are left alone.
- [`05-links-need-none`](../tests/fixtures/rules/imports/05-links-need-none): A comment that only points to a class of WooCommerce gets no import. Nothing changes.

## `class-declarations`

Gives a class, interface or trait its new short name from the name table where it is declared.

A class gets its new short name.

Before:

```php
class WC_Payments_Account {}
```

After:

```php
class Account {}
```

## `test-classes`

Makes `setUp`, `tearDown`, `setUpBeforeClass` and `tearDownAfterClass` of a test public, because core's test base has them public and PHP then refuses anything less. A test property with the name of one in core's test base stops the run.

A test gets the name and namespace of the class it tests, and core's test base. What else the file declares goes along.

Before:

```php
/**
 * Class WC_Payments_Account_Fees_Test
 */

/**
 * An account with a fee.
 */
class Account_Double extends WC_Payments_Account {
}

/**
 * A helper with no parent can have any property.
 */
class Fees_Log {
	public $cache;
}

/**
 * Unit tests.
 */
class WC_Payments_Account_Fees_Test extends WP_UnitTestCase {
	private $cache_key = 'a';

	protected function setUp(): void {
		parent::setUp();
		$this->account = new Account_Double( new WC_Logger() );
		require_once __DIR__ . '/../../includes/wcpay-functions.php';
	}

	protected static function setUpBeforeClass(): void {
	}

	protected function tearDown(): void {
	}

	protected static function tearDownAfterClass(): void {
	}

	protected function data() {
		return $this->createMock( 'Account_Double' );
	}
}
```

After:

```php
/**
 * Class WC_Payments_Account_Fees_Test
 */

/**
 * An account with a fee.
 */
class Account_Double extends WC_Payments_Account {
}

/**
 * A helper with no parent can have any property.
 */
class Fees_Log {
	public $cache;
}

/**
 * Unit tests.
 */
class WC_Payments_Account_Fees_Test extends WP_UnitTestCase {
	private $cache_key = 'a';

	public function setUp(): void {
		parent::setUp();
		$this->account = new Account_Double( new WC_Logger() );
		require_once __DIR__ . '/../../includes/wcpay-functions.php';
	}

	public static function setUpBeforeClass(): void {
	}

	public function tearDown(): void {
	}

	public static function tearDownAfterClass(): void {
	}

	protected function data() {
		return $this->createMock( 'Account_Double' );
	}
}
```

## `class-names`

Writes the new name wherever code uses a class, as short as the file's imports allow. A name that still means the same class is left alone. A class without a namespace, such as WC_Order, is imported or gets a leading backslash once the file has a namespace.

Every use of a renamed class changes. `self` and a class of WooCommerce core stay as they are, because an import covers the second.

Before:

```php
class WC_Payments {
	public function start( WC_Payments_Account $account ): self {
		$copy = new WC_Payments_Account( new WC_Logger() );
		if ( $account instanceof \WC_Payments_Account ) {
			return WC_Payments::start( $copy );
		}
		return $this;
	}
}
```

After:

```php
class WC_Payments {
	public function start( Account $account ): self {
		$copy = new Account( new WC_Logger() );
		if ( $account instanceof \Automattic\WooCommerce\Internal\WooPayments\Account ) {
			return WooPayments::start( $copy );
		}
		return $this;
	}
}
```

Also covered:

- [`02-short-name-taken`](../tests/fixtures/rules/class-names/02-short-name-taken): The new short name Account already means another class in this file, so ours is written in full.

## `doc-comment-names`

Writes the new name in the types of tags such as `@param`, `@return` and `@template`, and in tags that point to a class, such as `@see`, so static analysis and editors keep working. Free text is left alone. A tag that the rule does not know, with an old class name behind it, is listed for a person.

Types and links change. The sentence is free text and stays.

Before:

```php
class WC_Payments {
	/**
	 * Gives WC_Payments_Account to the caller.
	 *
	 * @see WC_Payments_Account::country()
	 *
	 * @param array<string, WC_Payments_Account>|null $accounts All accounts.
	 * @return WC_Payments_Account|WP_Error
	 */
	public function first( $accounts ) {}
}
```

After:

```php
class WC_Payments {
	/**
	 * Gives WC_Payments_Account to the caller.
	 *
	 * @see Account::country()
	 *
	 * @param array<string, Account>|null $accounts All accounts.
	 * @return Account|WP_Error
	 */
	public function first( $accounts ) {}
}
```

Also covered:

- [`02-other-tags`](../tests/fixtures/rules/doc-comment-names/02-other-tags): Types in `@method`, `@property` and `@template` change too. The name of a template stays, also when a class has the same name.
- [`03-templates`](../tests/fixtures/rules/doc-comment-names/03-templates): What a template must be, and what it is by default. The text behind that stays.
- [`04-class-and-hooked`](../tests/fixtures/rules/doc-comment-names/04-class-and-hooked): The class that a comment is about, and the methods that a hook calls. WooCommerce's own stay.

## `names-in-strings`

Writes the new name in a string that is exactly a class name or `Class::member`, where a class name belongs: in `class_exists`, `interface_exists`, `trait_exists`, `method_exists`, `property_exists`, `is_a`, `is_subclass_of`, `is_callable`, `call_user_func`, `defined`, `constant`, `new ReflectionClass`, `new ReflectionMethod`, `new ReflectionProperty`, `getMockBuilder`, `createMock`, `createPartialMock`, `createStub`, `expectException`, `assertInstanceOf`, `assertNotInstanceOf`, `setExpectedDeprecated`, `assertSame`, `assertEquals`, `assertContains`, `assertNotContains`. Array keys and hook callbacks keep the old name, because other code looks them up by it. Anywhere else such a string stops the run. A class name inside a longer text is left alone. If that text is a heredoc or nowdoc, it can be code, so it is on the list of places that a person must correct, in the output of `import`, `port` and `rewrite`.

A text that is exactly a class name changes. An array key and a longer text stay.

Before:

```php
class WC_Payments {
	public function check( $services ) {
		class_exists( 'WC_Payments_Account' );
		is_callable( 'WC_Payments_Account::country' );
		is_a( $this, "\\WCPay\\Exceptions\\API_Exception" );
		$services['WC_Payments_Account'] = 'See WC_Payments_Account';
	}
}
```

After:

```php
class WC_Payments {
	public function check( $services ) {
		class_exists( 'Automattic\WooCommerce\Internal\WooPayments\Account' );
		is_callable( 'Automattic\WooCommerce\Internal\WooPayments\Account::country' );
		is_a( $this, "\\Automattic\\WooCommerce\\Internal\\WooPayments\\Exceptions\\ApiException" );
		$services['WC_Payments_Account'] = 'See WC_Payments_Account';
	}
}
```

Also covered:

- [`02-hook-callback`](../tests/fixtures/rules/names-in-strings/02-hook-callback): A class name in a hook callback stays, for the reason given at hook-callbacks. Nothing changes.
- [`03-array-keys`](../tests/fixtures/rules/names-in-strings/03-array-keys): A question about an array key keeps the old name, as the key itself does. Nothing changes.

## `path-literals`

Corrects the text in `__DIR__ . '/file.php'` and similar expressions, so it leads to the same file from the new place. A path into a folder that the build makes, such as `dist`, is left alone. A path the tool cannot follow, for example one made with `sprintf()`, stops the run. So does the name of a script, style or image that the extension does not have.

The path leads to the same file from the new place. Built files are not part of the import, so the last path stays.

Before:

```php
$exception = include __DIR__ . '/exceptions/class-api-exception.php';
$root      = dirname( __DIR__ );
$script    = file_get_contents( $root . '/client/index.js' );
$main      = WCPAY_ABSPATH . 'includes/wcpay-functions.php';
$built     = __DIR__ . '/../dist/index.asset.php';
```

After:

```php
$exception = include __DIR__ . '/../../src/Internal/WooPayments/Exceptions/ApiException.php';
$root      = dirname( __DIR__ );
$script    = file_get_contents( $root . '/../client/woopayments/client/index.js' );
$main      = WCPAY_ABSPATH . 'includes/woopayments/wcpay-functions.php';
$built     = __DIR__ . '/../dist/index.asset.php';
```

Also covered:

- [`02-other-forms`](../tests/fixtures/rules/path-literals/02-other-forms): More ways to name a folder. The last slash of a folder stays.

## `asset-places`

Gives the class `AssetLocator` a table with the places that scripts, styles, images and fonts have in core, and lets its two methods read it. The table is "asset_places" in config/rewriter.json. Every other file asks this class, so none of them changes. The run stops when the class does not have the two lines that the rule knows.

The whole class. A name that is in none of the rows counts from WooCommerce's folder: tests name their own files like that.

Before:

```php
/**
 * Class AssetLocator
 *
 * @package WooCommerce\Payments
 */

namespace WCPay\Internal\PluginManagement;

/**
 * Decides where the scripts, styles and images of WooPayments are served from. Nothing else should.
 *
 * Only for the files in `dist/`, `assets/` and `includes/subscriptions/assets/`. This is not an extension point.
 */
class AssetLocator {
	/**
	 * Returns the URL of a file.
	 *
	 * @param string $file Path of the file in the plugin, e.g. `dist/index.js`.
	 * @return string
	 */
	public static function get_url( string $file ): string {
		return plugins_url( $file, WCPAY_PLUGIN_FILE );
	}

	/**
	 * Returns the path of a file on disk.
	 *
	 * @param string $file Path of the file in the plugin, e.g. `dist/index.js`.
	 * @return string
	 */
	public static function get_path( string $file ): string {
		return WCPAY_ABSPATH . $file;
	}
}
```

After:

```php
/**
 * Class AssetLocator
 *
 * @package WooCommerce\Payments
 */

namespace WCPay\Internal\PluginManagement;

/**
 * Decides where the scripts, styles and images of WooPayments are served from. Nothing else should.
 *
 * Only for the files in `dist/`, `assets/` and `includes/subscriptions/assets/`. This is not an extension point.
 */
class AssetLocator {
	/**
	 * Where core serves the files from: how a path begins in the extension, and how it begins in WooCommerce's folder.
	 */
	private const PLACES = [
		'dist/'                              => 'assets/client/woopayments/',
		'assets/css/'                        => 'assets/css/woopayments-',
		'assets/fonts/'                      => 'assets/fonts/',
		'assets/images/'                     => 'assets/images/woopayments/',
		'includes/subscriptions/assets/css/' => 'assets/css/woopayments-subscriptions-',
		'includes/subscriptions/assets/js/'  => 'assets/js/admin/woopayments-subscriptions-',
	];

	/**
	 * Returns the URL of a file.
	 *
	 * @param string $file Path of the file in the plugin, e.g. `dist/index.js`.
	 * @return string
	 */
	public static function get_url( string $file ): string {
		return plugins_url( self::get_place( $file ), WC_PLUGIN_FILE );
	}

	/**
	 * Returns the path of a file on disk.
	 *
	 * @param string $file Path of the file in the plugin, e.g. `dist/index.js`.
	 * @return string
	 */
	public static function get_path( string $file ): string {
		return dirname( WC_PLUGIN_FILE ) . '/' . self::get_place( $file );
	}

	/**
	 * Returns the place of a file, counted from WooCommerce's folder.
	 *
	 * @param string $file Path of the file in the extension.
	 * @return string
	 */
	private static function get_place( string $file ): string {
		foreach ( self::PLACES as $start => $place ) {
			if ( 0 === strpos( $file, $start ) ) {
				return $place . substr( $file, strlen( $start ) );
			}
		}
		return $file;
	}
}
```

## `stylesheet-addresses`

In a stylesheet, corrects an address such as `url( '../images/a.svg' )`, so it leads to the same file in core. In a stylesheet that core's build writes to another folder than its source, the address counts from the folder of the built file, because the browser reads that one. Only an address that begins with a dot changes. One that leads to a file that core does not carry stays, and is listed for a person.

Core's build writes this stylesheet to `assets/css/`. The fonts are beside that folder, as in the extension, so their address stays. The images have a folder of their own. An address that led to nothing in the extension stays too.

Before:

```css
@font-face {
	font-family: 'WCPay';
	src: url( '../fonts/WCPay.eot?#iefix' ) format( 'embedded-opentype' );
}

.visa {
	background: url( '../images/cards/visa.svg' );
}

.query {
	background: url( '../images/cards/visa.svg?v=1#a' );
}

.gone {
	background: url( '../images/cards/gone.svg' );
}

.other {
	background: url( 'data:image/svg+xml;utf8,<svg/>' );
}
```

After:

```css
@font-face {
	font-family: 'WCPay';
	src: url( '../fonts/WCPay.eot?#iefix' ) format( 'embedded-opentype' );
}

.visa {
	background: url( '../images/woopayments/cards/visa.svg' );
}

.query {
	background: url( '../images/woopayments/cards/visa.svg?v=1#a' );
}

.gone {
	background: url( '../images/cards/gone.svg' );
}

.other {
	background: url( 'data:image/svg+xml;utf8,<svg/>' );
}
```

Also covered:

- [`02-a-stylesheet-of-the-client`](../tests/fixtures/rules/stylesheet-addresses/02-a-stylesheet-of-the-client): The client's build reads the source, so the address counts from there. An address without a dot in front is a name of that build and stays.

## `text-domains`

Writes `woocommerce` for the text domain `woocommerce-payments` where a translation call takes it: `__`, `_e`, `_x`, `_ex`, `_n`, `_nx`, `_n_noop`, `_nx_noop`, `esc_html__`, `esc_html_e`, `esc_html_x`, `esc_attr__`, `esc_attr_e`, `esc_attr_x`, `translate`, `translate_nooped_plural`, `translate_with_gettext_context`, `translate_with_context`, `_c`, `_nc`, `has_translation`, `wp_set_script_translations`, `wp_set_script_module_translations`. The same text elsewhere is the slug of the extension and stays. A call with another text domain, with none or with one that is not a plain text stops the run, and so does code that loads translations. In scripts, core's TypeScript parser finds the calls with the names that the functions in `@wordpress/i18n` have, also when they are a member of an object. A function of ours with such a name counts too. The rule replaces exactly the text of the domain. There, a script that the parser cannot read stops the run too, and so does a translation function that gets another name or is passed on.

Only the text domain of a translation call changes. The same text elsewhere is the slug of the extension.

Before:

```php
/**
 * Class WC_Payments
 */

class WC_Payments {
	public function texts( $count ) {
		wp_set_script_translations( 'WCPAY_DASH_APP', 'woocommerce-payments' );
		wp_set_script_module_translations( 'wcpay/route', 'woocommerce-payments' );
		has_translation( 'Order', 'woocommerce-payments' );
		as_schedule_single_action( time(), 'wcpay_refresh', [], 'woocommerce-payments' );
		esc_html_e( 'Order', 'woocommerce' );
		return [
			__( 'woocommerce-payments', 'woocommerce-payments' ),
			translate_with_gettext_context( 'Order', 'In a list', 'woocommerce-payments' ),
			translate_with_context( 'Order|In a list', 'woocommerce-payments' ),
			_c( 'Order|In a list', 'woocommerce-payments' ),
			_nc( '%d order|In a list', '%d orders|In a list', $count, 'woocommerce-payments' ),
			_nx( '%d payout', '%d payouts', $count, 'In a list', "woocommerce-payments" ),
		];
	}
}
```

After:

```php
/**
 * Class WC_Payments
 */

class WC_Payments {
	public function texts( $count ) {
		wp_set_script_translations( 'WCPAY_DASH_APP', 'woocommerce' );
		wp_set_script_module_translations( 'wcpay/route', 'woocommerce' );
		has_translation( 'Order', 'woocommerce' );
		as_schedule_single_action( time(), 'wcpay_refresh', [], 'woocommerce-payments' );
		esc_html_e( 'Order', 'woocommerce' );
		return [
			__( 'woocommerce-payments', 'woocommerce' ),
			translate_with_gettext_context( 'Order', 'In a list', 'woocommerce' ),
			translate_with_context( 'Order|In a list', 'woocommerce' ),
			_c( 'Order|In a list', 'woocommerce' ),
			_nc( '%d order|In a list', '%d orders|In a list', $count, 'woocommerce' ),
			_nx( '%d payout', '%d payouts', $count, 'In a list', 'woocommerce' ),
		];
	}
}
```

## `old-name-aliases`

Adds a line below each class that makes its old name an alias, so plugins that use the old name keep working. The line does nothing unless the built-in's start-up code has turned old names on, or when the old name already exists.

The line does nothing unless the constant is defined, or when the old name exists already.

Before:

```php
class WC_Payments_Account {}
```

After:

```php
class WC_Payments_Account {}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WC_Payments_Account', false ) || \class_alias( Account::class, 'WC_Payments_Account', false );
```

Also covered:

- [`02-declared-in-a-condition`](../tests/fixtures/rules/old-name-aliases/02-declared-in-a-condition): When the class itself is only declared under a condition, the line checks that it was. An interface has its own check.
- [`03-trait`](../tests/fixtures/rules/old-name-aliases/03-trait): A trait has its own check too.

## `class-file-includes`

Deletes `include` and `require` statements of files that only declare one class, because core's autoloader now loads them. An `if` that held nothing else goes too when its condition is on the reviewed list in config/exceptions.json. An include the tool cannot work out stops the run, and so does a class file that includes something else when it loads.

The include of a class file goes, with the blank line it would leave behind. The include of a file with functions stays.

Before:

```php
class WC_Payments {
	public function start() {
		include_once __DIR__ . '/class-wc-payments-account.php';

		require_once __DIR__ . '/wcpay-functions.php';
	}
}
```

After:

```php
class WC_Payments {
	public function start() {
		require_once __DIR__ . '/wcpay-functions.php';
	}
}
```

Also covered:

- [`02-emptied-condition`](../tests/fixtures/rules/class-file-includes/02-emptied-condition): The `if` held only the include and its condition has no side effects, so it goes with its comment.
- [`03-leftover-comment`](../tests/fixtures/rules/class-file-includes/03-leftover-comment): A comment that only headed removed includes goes when it is on the reviewed list.
- [`04-comment-stays`](../tests/fixtures/rules/class-file-includes/04-comment-stays): The same comment stays when code is left under it.

## References in commit messages

In core, `#123` in an old message would link to core's own 123, and `Fixes #123` would close it. So the tool rewrites such texts. It also takes the `@` away in front of a word, because GitHub would notify whoever has that name. Credit lines such as `Co-authored-by` stay as they are.

**Every `#N` in an old message becomes a link with `/issues/N`, also when N is a pull request.** `Fix the button (#10)` becomes `Fix the button (https://redirect.github.com/Automattic/woocommerce-payments/issues/10)`.

- **Why that is right:** GitHub leads `/issues/N` to the pull request when N is one. Tried on 2026-12-27 with 14 numbers, 7 pull requests and 7 issues: each link opened the right page. A link to `redirect.github.com` closes nothing and leaves no entry on the other side. That is from a trial of 2026-12-12 in two test repositories; its report, `spike-github-reference-behaviour.md`, is with the WooPayments team and not in this repository.
- **What it costs:** the address of a link to a pull request says "issues".
- **What it spares:** a list of all pull request numbers that someone must keep up to date, and any contact with GitHub. The output is the same on every machine and on every day.

An address that a message writes out in full keeps its kind. The tool's own line `WooPayments-PR` says `/pull/N`, because there the tool knows it.

## What a port makes of a changed image, font or stylesheet

| The extension changes | What the port does |
| --- | --- |
| An image or a font, new or old | It adds or changes the file in `plugins/woocommerce/assets/images/woopayments/` or `plugins/woocommerce/assets/fonts/`. |
| `assets/css/admin.css`, `assets/css/success.css`, or the stylesheet or script in `includes/subscriptions/assets/` | It changes the source in `plugins/woocommerce/client/legacy/`, with the addresses in a stylesheet corrected. Core's build makes the rest. |
| `assets/css/admin.rtl.css` or `assets/css/success.rtl.css`, also as `admin-rtl.css` and `success-rtl.css` | Nothing. The port says: `Not ported, files that core's build makes itself; nothing to do`. |
| A new stylesheet in `assets/css/`, or any other new file without a place in core | The port stops, because core has no place for the file. The message says what to do: add a row for it to `config/layout.json` first, and port again. |

## What the rules do not see

A rule stops at code it does not know. In these cases it cannot tell that there is anything to know, or a stop would hit ordinary code all the time. Nothing warns you about them.

- **A class name that exists only when the code runs:** `get_class( $this )`, `static::class`, or `X::class` given to a filter. The value is the new name there. A plugin that compares it with the old name as a text no longer matches; one that uses `is_a()` or `new` still works.
- **A class held in a variable:** `add_action( 'init', [ $class, 'run' ] )`. Most such variables hold objects, so the tool lets all of them pass.
- **A class name in other letters:** `'wc_payments'` for `WC_Payments`. PHP accepts it in code. In a text the tool looks for the exact name only, because such words are also option names and slugs.
- **A class name inside a longer text,** such as `'WC_Payments,WC_Payments_Account'` or code for `eval()`. At the extension's commit `2933f7e6b7a0` its product code has two, both in messages for developers.
- **An array key `X::class` that is read by the old name as a text.** The key gets the new name, the text does not. The other way around too: a key that is the old name as a text, read by `X::class` or `get_class()`. There was none in product code at that commit.
- **A path that is put together from pieces the tool cannot recognize.** A text that is by itself a file or folder of ours stops the run, wherever it stands in product code. `$folder . '/' . $name` with other pieces does not.
- **A question whether one of our functions or constants exists,** `function_exists( 'wcpay_gone' )`, when nothing declares it. A store may declare it, so the tool lets it pass, with the uses in the same file.
- **A name that begins with the short prefix `WC_`** and is put together while the code runs, such as `'WC_' . $type`. That is how code names WooCommerce's own classes. Longer beginnings of our own names stop the run.
- **The result of a call that is given to an object's method** with the name of a hook function, `$loader->add_action( 'init', $this->callback() )`. The same with WordPress's own function stops the run.
- **Whether core has the script or stylesheet at the place that `AssetLocator` gives.** Core's build writes these files, and the tool does not run it. It only knows the names that the build gives them. A test in core can check it: does the class find one known file for each row of its table?
- **A text domain outside a translation call,** such as `'woocommerce-payments' === $domain`. It looks like the slug, so it stays. Five test lines do this. They are marked `"in_core": "repair"` in `config/exceptions.json`; a new one would not be.
- **A translation function that is called by its name as a text,** in PHP: `call_user_func( '__', ... )`, `array_map( '__', ... )`. And places for a text domain that are no translation call: the hook `gettext_woocommerce-payments`, `is_textdomain_loaded()`, a key `'domain' =>` in an array, `textdomain` in a `block.json`. In scripts: a function that is looked up while the code runs, `i18n[ name ]( ... )`.
- **The beginning of a class name,** as in `str_starts_with( $class, 'WCPay' )`, and patterns that match class names.
- **A class name that becomes part of a key,** such as `__CLASS__ . '_done'` for an option. The key would change with the class, and what a store saved under the old one is lost.
- **A test that names another test's method in a comment,** with `@dataProvider` or `@depends`. The class name there stays the old one.
- **Whether a converted test passes in core.** Its class, place, base class and paths are right as PHP. What it expects of the store can still differ.
- **PHP code in files with another ending than `.php`.** They move as they are.
- **Paths in scripts and stylesheets that a build tool resolves,** such as `wcpay/utils`. Core's build has to define them.
