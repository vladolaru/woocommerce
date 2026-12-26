<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\Support;

use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rewriter;

/**
 * Writes docs/RULES.md from the rules' own descriptions and their examples, so the page cannot say anything else.
 */
final class RulesPage {

	/** What the rules cannot see. Everything else that they do not know stops the run. */
	private const LIMITS = <<<'TEXT'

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
- **Where core serves a script, style or image from.** The class `AssetLocator` decides that, and a person changes it in core. If that class and the folders in `config/layout.json` disagree, the tool cannot see it. A test in core can: does the class find one known file in each folder?
- **A text domain outside a translation call,** such as `'woocommerce-payments' === $domain`. It looks like the slug, so it stays. Five test lines do this. They are marked `"in_core": "repair"` in `config/exceptions.json`; a new one would not be.
- **A translation function that is called by its name as a text,** in PHP: `call_user_func( '__', ... )`, `array_map( '__', ... )`. And places for a text domain that are no translation call: the hook `gettext_woocommerce-payments`, `is_textdomain_loaded()`, a key `'domain' =>` in an array, `textdomain` in a `block.json`. In scripts: a function that is looked up while the code runs, `i18n[ name ]( ... )`.
- **The beginning of a class name,** as in `str_starts_with( $class, 'WCPay' )`, and patterns that match class names.
- **A class name that becomes part of a key,** such as `__CLASS__ . '_done'` for an option. The key would change with the class, and what a store saved under the old one is lost.
- **A test that names another test's method in a comment,** with `@dataProvider` or `@depends`. The class name there stays the old one.
- **Whether a converted test passes in core.** Its class, place, base class and paths are right as PHP. What it expects of the store can still differ.
- **PHP code in files with another ending than `.php`.** They move as they are.
- **Paths in scripts and stylesheets that a build tool resolves,** such as `wcpay/utils`. Core's build has to define them.

TEXT;

	/**
	 * The page.
	 */
	public static function text(): string {
		$cases = array();
		foreach ( RuleCase::all() as $case ) {
			$cases[ $case->rule ][] = $case;
		}
		$text = "# The rewriting rules\n\nThis page is generated from the code and its fixtures: `composer docs`. A test fails when it is out of date.\n\nEach rule looks at the original source and lists edits; it does not see what the other rules do. The examples show one rule on its own, so the \"after\" is not finished code. All of them are in `tests/fixtures/rules/`, with the file before and after.\n";
		foreach ( Rewriter::RULES as $rule ) {
			$id    = $rule::ID;
			$text .= "\n## `$id`\n\n{$rule::purpose()}\n";
			foreach ( $cases[ $id ] ?? array() as $number => $case ) {
				$text .= 0 === $number
					? "\n{$case->shows}\n\nBefore:\n\n```php\n" . self::body( $case->before() ) . "```\n\nAfter:\n\n```php\n" . self::body( $case->expected() ) . "```\n"
					: ( 1 === $number ? "\nAlso covered:\n\n" : '' ) . "- [`$case->name`](../tests/fixtures/rules/$id/$case->name): $case->shows\n";
			}
		}
		return $text . self::LIMITS;
	}

	/**
	 * An example without its opening tag.
	 *
	 * @param string $code The code.
	 */
	private static function body( string $code ): string {
		return ltrim( substr( $code, strlen( '<?php' ) ), "\n" );
	}
}
