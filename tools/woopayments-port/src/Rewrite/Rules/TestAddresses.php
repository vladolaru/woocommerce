<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rules;

use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Context;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Edit;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\FileReferences;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\SourceFile;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\StaticCallbacks;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Scalar\String_;

/**
 * Lets the tests ask the extension's class for scripts, styles and images where such a file is. In core these files are not
 * beside the main file, so an address that counts from there is wrong.
 */
final class TestAddresses implements Rule {

	public const ID = 'test-addresses';

	/** {@inheritdoc} */
	public static function purpose(): string {
		return 'In a test, turns `plugins_url( \'assets/a.svg\', WCPAY_PLUGIN_FILE )` into `AssetLocator::get_url( \'assets/a.svg\' )`, because in core only that class knows where these files are. Only this exact form changes, with a plain text that begins with one of the folders in "asset_folders" in config/rewriter.json. Any other call of `plugins_url()` in a test stays as it is and is listed for a person. A commit of the extension from before that class is left alone.';
	}

	/** {@inheritdoc} */
	public function edits( SourceFile $file, FileReferences $names, Context $context ): array {
		$edits = array();
		foreach ( self::calls( $file, $context ) as $call ) {
			$path = self::path( $call, $context );
			if ( $path ) {
				$class   = $names->imported( $call, $context->config->text( 'asset_class' ) );
				$edits[] = new Edit( $call->name->getStartFilePos(), $call->name->getEndFilePos() + 1, "$class::get_url", self::ID );
				$edits[] = new Edit( $path->getEndFilePos() + 1, $call->getArgs()[1]->getEndFilePos() + 1, '', self::ID );
			}
		}
		return $edits;
	}

	/**
	 * The calls in a test that the rule leaves to a person.
	 *
	 * @param SourceFile $file    The file.
	 * @param Context    $context The extension, its new names and paths, and the settings.
	 * @return list<array{file: string, line: int, code: string, why: string}>
	 */
	public static function left( SourceFile $file, Context $context ): array {
		$left = array();
		foreach ( self::calls( $file, $context ) as $call ) {
			if ( ! self::path( $call, $context ) ) {
				$left[] = array(
					'file' => $file->path,
					'line' => $call->getStartLine(),
					'code' => $file->line( $call->getStartLine() ),
					'why'  => 'an address in a form that the tool does not convert; if the file is one of the extension\'s, ask AssetLocator for it',
				);
			}
		}
		return $left;
	}

	/**
	 * Whether this rule, and not PathLiterals, looks at the addresses in a file.
	 *
	 * @param SourceFile $file    The file.
	 * @param Context    $context The extension, its new names and paths, and the settings.
	 */
	public static function covers( SourceFile $file, Context $context ): bool {
		return $context->layout->is_test( $file->path ) && $context->names->has_class( $context->config->text( 'asset_class' ) );
	}

	/**
	 * The calls of `plugins_url()` in a file that this rule covers.
	 *
	 * @param SourceFile $file    The file.
	 * @param Context    $context The extension, its new names and paths, and the settings.
	 * @return list<Expr\FuncCall>
	 */
	private static function calls( SourceFile $file, Context $context ): array {
		return self::covers( $file, $context ) ? array_values( array_filter( $file->nodes( Expr\FuncCall::class ), static fn( Expr\FuncCall $call ): bool => 'plugins_url' === StaticCallbacks::called( $call ) ) ) : array();
	}

	/**
	 * The path in a call of exactly the form that the rule converts, or null.
	 *
	 * @param Expr\FuncCall $call    The call.
	 * @param Context       $context The extension, its new names and paths, and the settings.
	 */
	private static function path( Expr\FuncCall $call, Context $context ): ?String_ {
		$arguments = $call->isFirstClassCallable() ? array() : $call->getArgs();
		if ( 2 !== count( $arguments ) || array_filter( $arguments, static fn( Arg $argument ): bool => $argument->unpack || $argument->name ) ) {
			return null;
		}
		[ $path, $plugin ] = array_column( $arguments, 'value' );
		$is_ours           = $plugin instanceof Expr\ConstFetch && 'WCPAY_PLUGIN_FILE' === $plugin->name->toString();
		return $is_ours && $path instanceof String_ && array_filter( $context->config->texts( 'asset_folders' ), static fn( string $folder ): bool => str_starts_with( $path->value, $folder ) ) ? $path : null;
	}
}
