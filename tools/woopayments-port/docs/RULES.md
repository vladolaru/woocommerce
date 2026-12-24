# The rewriting rules

This page is generated from the code and its fixtures: `composer docs`. A test fails when it is out of date.

Each rule looks at the original source and lists edits; it does not see what the other rules do. The examples show one rule on its own, so the "after" is not finished code. All of them are in `tests/fixtures/rules/`, with the file before and after.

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

Writes the new name in the types of tags such as `@param` and `@return`, and in tags that point to a class, such as `@see`, so static analysis and editors keep working. Free text is left alone.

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
$script    = file_get_contents( $root . '/../client/woopayments/index.js' );
$main      = WCPAY_ABSPATH . '../includes/woopayments/wcpay-functions.php';
$built     = __DIR__ . '/../dist/index.asset.php';
```

Also covered:

- [`02-other-forms`](../tests/fixtures/rules/path-literals/02-other-forms): More ways to name a folder. The last slash of a folder stays.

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

## `old-name-loader`

Adds one line to the main file, right after the autoloader, that registers the generated map of old class names. With it, using an old name loads the class even when nothing has loaded it yet.

The map of old names is registered right after the autoloader.

Before:

```php
require_once __DIR__ . '/vendor/autoload_packages.php';

add_action( 'init', 'start' );
```

After:

```php
require_once __DIR__ . '/vendor/autoload_packages.php';
\Automattic\WooCommerce\Internal\WooPayments\Legacy\OldNames::register();

add_action( 'init', 'start' );
```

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

## What the rules do not see

A rule stops at code it does not know. In these cases it cannot tell that there is anything to know, or a stop would hit ordinary code all the time. Nothing warns you about them.

- **A class name that exists only when the code runs:** `get_class( $this )`, `static::class`, or `X::class` given to a filter. The value is the new name there. A plugin that compares it with the old name as a text no longer matches; one that uses `is_a()` or `new` still works.
- **A class held in a variable:** `add_action( 'init', [ $class, 'run' ] )`. Most such variables hold objects, so the tool lets all of them pass.
- **A class name in other letters:** `'wc_payments'` for `WC_Payments`. PHP accepts it in code. In a text the tool looks for the exact name only, because such words are also option names and slugs.
- **A class name inside a longer text,** such as `'WC_Payments,WC_Payments_Account'` or code for `eval()`. At the extension's commit `2933f7e6b7a0` its product code has two, both in messages for developers.
- **An array key `X::class` that is read by the old name as a text.** The key gets the new name, the text does not. There was none in product code at that commit.
- **A path that starts from another constant,** such as `WP_PLUGIN_DIR . '/woocommerce-payments/...'`, or from the folder of the main file, `dirname( WCPAY_PLUGIN_FILE )`. There was none in product code at that commit that leads to one of the extension's files.
- **A name that begins with the short prefix `WC_`** and is put together while the code runs, such as `'WC_' . $type`. That is how code names WooCommerce's own classes. Longer beginnings of our own names stop the run.
- **The result of a call that is given to an object's method** with the name of a hook function, `$loader->add_action( 'init', $this->callback() )`. The same with WordPress's own function stops the run.
- **Where core serves a script, style or image from.** The class `AssetLocator` decides that, and a person changes it in core. If that class and the folders in `config/layout.json` disagree, the tool cannot see it. A test in core can: does the class find one known file in each folder?
- **A removed template that code loads by its name,** `wc_get_template( 'folder/file.php' )`. There is one: the class `Admin` loads `plugins-page/plugins-page-wrapper.php`, which core does not carry.
- **PHP code in files with another ending than `.php`.** They move as they are.
- **Methods that come from a removed trait or parent class.** The line that uses the trait or parent is reported, the calls are not.
- **Paths in scripts and stylesheets that a build tool resolves,** such as `wcpay/utils`. Core's build has to define them.
