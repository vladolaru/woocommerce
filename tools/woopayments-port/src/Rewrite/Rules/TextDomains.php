<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rules;

use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Context;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Edit;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\FileReferences;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\ScriptFile;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\SourceFile;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\StaticCallbacks;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\UnclearCode;
use Automattic\WooCommerce\WooPaymentsPort\Scripts\ScriptParser;
use PhpParser\Node\Expr;
use PhpParser\Node\Scalar\String_;

/**
 * Gives translation calls core's text domain, in PHP and in scripts.
 *
 * The extension's text domain is also its slug, so the text alone decides nothing: only its place in a known call does.
 */
final class TextDomains implements Rule {

	/** The text domains of the extension and of core. */
	public const OLD  = 'woocommerce-payments';
	private const NEW = 'woocommerce';

	/** The functions that take a text domain, and the position of that argument. */
	private const TAKES_A_DOMAIN = array(
		'__'                                => 1,
		'_e'                                => 1,
		'_x'                                => 2,
		'_ex'                               => 2,
		'_n'                                => 3,
		'_nx'                               => 4,
		'_n_noop'                           => 2,
		'_nx_noop'                          => 3,
		'esc_html__'                        => 1,
		'esc_html_e'                        => 1,
		'esc_html_x'                        => 2,
		'esc_attr__'                        => 1,
		'esc_attr_e'                        => 1,
		'esc_attr_x'                        => 2,
		'translate'                         => 1,
		'translate_nooped_plural'           => 2,
		'translate_with_gettext_context'    => 2,
		'translate_with_context'            => 1,
		'_c'                                => 1,
		'_nc'                               => 3,
		'has_translation'                   => 1,
		'wp_set_script_translations'        => 1,
		'wp_set_script_module_translations' => 1,
	);

	/** The functions that load or drop translations. Core does that for its own text domain. */
	private const LOADS = array( 'load_plugin_textdomain', 'load_muplugin_textdomain', 'load_theme_textdomain', 'load_textdomain', 'load_script_textdomain', 'unload_textdomain' );

	public const ID = 'text-domains';

	/** {@inheritdoc} */
	public static function purpose(): string {
		return 'Writes `' . self::NEW . '` for the text domain `' . self::OLD . '` where a translation call takes it: ' . implode( ', ', array_map( static fn( string $name ): string => "`$name`", array_keys( self::TAKES_A_DOMAIN ) ) ) . '. The same text elsewhere is the slug of the extension and stays. A call with another text domain, with none or with one that is not a plain text stops the run, and so does code that loads translations. In scripts, core\'s TypeScript parser finds the calls with the names that the functions in `@wordpress/i18n` have, also when they are a member of an object. A function of ours with such a name counts too. The rule replaces exactly the text of the domain. There, a script that the parser cannot read stops the run too, and so does a translation function that gets another name or is passed on.';
	}

	/** {@inheritdoc} */
	public function edits( SourceFile $file, FileReferences $names, Context $context ): array {
		$edits   = array();
		$unclear = $context->tree->unclear;
		foreach ( $file->nodes( Expr\FuncCall::class ) as $call ) {
			$function = StaticCallbacks::called( $call );
			if ( in_array( $function, self::LOADS, true ) ) {
				$unclear->is_judged( 'text_domains', $file, $call, 'This loads or drops translations. Core does that itself for the text domain that carried code has there.' );
			}
			if ( ! isset( self::TAKES_A_DOMAIN[ $function ] ) || $call->isFirstClassCallable() ) {
				continue;
			}
			$arguments = $call->getArgs();
			$argument  = $arguments[ self::TAKES_A_DOMAIN[ $function ] ] ?? null;
			$is_plain  = ! array_filter( $arguments, static fn( $any ): bool => null !== $any->name || $any->unpack );
			$domain    = $is_plain && $argument && $argument->value instanceof String_ ? $argument->value : null;
			if ( null === $domain || ! in_array( $domain->value, array( self::OLD, self::NEW ), true ) ) {
				$unclear->is_judged( 'text_domains', $file, $call, 'This translation call has no text domain as a plain text, or one that is not ours.' );
			} elseif ( self::OLD === $domain->value ) {
				$edits[] = new Edit( $domain->getStartFilePos(), $domain->getEndFilePos() + 1, "'" . self::NEW . "'", self::ID );
			}
		}
		return $edits;
	}

	/**
	 * The edits for a script. The parser finds the calls; which argument is the text domain is in translation-calls.cjs.
	 *
	 * @param ScriptFile   $file    The script.
	 * @param ScriptParser $parser  The parser for scripts.
	 * @param UnclearCode  $unclear Collects what the rule does not know.
	 * @return list<Edit>
	 */
	public static function in_script( ScriptFile $file, ScriptParser $parser, UnclearCode $unclear ): array {
		$edits = array();
		$found = $parser->read( $file );
		if ( '' !== $found->text( 'error' ) ) {
			$unclear->add( $file, $found->number( 'line' ), "The parser cannot read this script: {$found->text( 'error' )}", 'Correct it in the extension.' );
		}
		foreach ( $found->rows( 'others' ) as $use ) {
			$unclear->is_judged( 'text_domains', $file, $use->number( 'line' ), 'This uses a translation function without calling it by its name, so the tool cannot find the calls.' );
		}
		foreach ( $found->rows( 'calls' ) as $call ) {
			if ( ! in_array( $call->text( 'domain' ), array( self::OLD, self::NEW ), true ) ) {
				$unclear->is_judged( 'text_domains', $file, $call->number( 'line' ), 'This translation call has no text domain as a plain text, or one that is not ours.' );
			} elseif ( self::OLD === $call->text( 'domain' ) ) {
				$edits[] = new Edit( $call->number( 'start' ), $call->number( 'end' ), self::NEW, self::ID );
			}
		}
		return Edit::in_order( $edits );
	}
}
