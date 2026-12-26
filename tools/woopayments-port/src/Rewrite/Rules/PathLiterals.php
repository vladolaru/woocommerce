<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rules;

use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Context;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Edit;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\FilePaths;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\FileReferences;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\SourceFile;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\StaticCallbacks;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Scalar;

/**
 * Corrects paths to files that moved.
 */
final class PathLiterals implements Rule {

	public const ID = 'path-literals';

	/** {@inheritdoc} */
	public static function purpose(): string {
		return 'Corrects the text in `__DIR__ . \'/file.php\'` and similar expressions, so it leads to the same file from the new place. A path into a folder that the build makes, such as `dist`, is left alone. A path the tool cannot follow, for example one made with `sprintf()`, stops the run. So does the name of a script, style or image that the extension does not have.';
	}

	/** {@inheritdoc} */
	public function edits( SourceFile $file, FileReferences $names, Context $context ): array {
		$edits = array();
		$paths = new FilePaths( $file, $context );
		foreach ( $paths->starts() as $start ) {
			$path = SourceFile::parent( $start );
			if ( $path instanceof Concat && $path->left === $start ) {
				$edits[] = $this->corrected( $file, $path, $paths->folder( $start ), $paths->new_root, $context );
			} elseif ( ! $paths->is_complete( $start ) ) {
				$context->tree->unclear->is_judged( 'paths', $file, $start, 'A path starts here, but not as `<folder> . \'text\'`, so the tool cannot see which file it leads to.' );
			}
		}
		$this->require_right_addresses( $file, $paths, $context );
		$this->require_known_starts( $file, $paths, $context );
		$this->require_known_assets( $file, $context );
		return array_values( array_filter( $edits ) );
	}

	/**
	 * The change to the text of one path, or null when it needs none or is unclear.
	 *
	 * @param SourceFile                           $file    The file.
	 * @param Concat                               $path    The folder and what follows it.
	 * @param array{old: string, new: string}|null $folder  The folder.
	 * @param string                               $root    Where the extension's root folder is in core.
	 * @param Context                              $context The extension, its new names and paths, and the settings.
	 */
	private function corrected( SourceFile $file, Concat $path, ?array $folder, string $root, Context $context ): ?Edit {
		$text  = $path->right;
		$known = self::known_text( $text );
		if ( null === $folder || null === $known ) {
			$context->tree->unclear->is_judged( 'paths', $file, $path, null === $folder ? 'The variable that starts this path gets a value more than once in the file, so the tool cannot see which file it leads to.' : 'What follows the folder is known only when the code runs, so the tool cannot see which file it leads to.' );
			return null;
		}
		$now   = FilePaths::normalize( "{$folder['new']}/$known" );
		$place = $this->new_place( FilePaths::normalize( "{$folder['old']}/$known" ), $now, $root, $context );
		if ( $place === $now ) {
			return null;
		}
		$is_plain = in_array( $file->text( $text ), array( "'$known'", "\"$known\"" ), true );
		if ( null === $place || ! $is_plain ) {
			$context->tree->unclear->is_judged( 'paths', $file, $path, null === $place ? 'The files this path can mean go to different places in core, or are not in the extension, or core does not carry them.' : 'This path must change, but its text has variables or escaped characters in it.' );
			return null;
		}
		$new = ( str_starts_with( $known, '/' ) ? '/' : '' ) . FilePaths::relative( $folder['new'], $place ) . ( str_ends_with( $known, '/' ) ? '/' : '' );
		return new Edit( $text->getStartFilePos() + 1, $text->getEndFilePos(), $new, self::ID );
	}

	/**
	 * Where a path must lead in core, or null when that is not known.
	 *
	 * @param string  $target  Where it leads in the extension.
	 * @param string  $now     Where it would lead in core if its text stayed as it is.
	 * @param string  $root    Where the extension's root folder is in core.
	 * @param Context $context The extension, its new names and paths, and the settings.
	 */
	private function new_place( string $target, string $now, string $root, Context $context ): ?string {
		if ( $context->layout->is_built( $target ) || ( '' === $target && $now === $root ) ) {
			return $now;
		}
		// The include of a class file goes away, so it does not matter where that file is.
		if ( ! isset( $context->tree->class_files[ $target ] ) && ( $context->layout->is_removed( $target ) || $context->layout->is_removed( "$target/" ) ) ) {
			return null;
		}
		// When the extension has no such file, or this is only the start of a name, it is fine when the folder around it moved as one piece.
		for ( $above = $target; '' !== $above && '.' !== $above; $above = dirname( $above ) ) {
			$place = $context->placement->of( $above );
			if ( null !== $place ) {
				return $place . substr( $target, strlen( $above ) );
			}
		}
		return null;
	}

	/**
	 * Stops at a web address made from a path that would have to change, and at uses of `__FILE__` that no rule knows.
	 * The extension's main file may use `__FILE__` freely: WordPress knows the plugin by it. An address counts from the main
	 * file, whatever expression names that file. In tests the rule TestAddresses looks at the addresses.
	 *
	 * @param SourceFile $file    The file.
	 * @param FilePaths  $paths   What path expressions in the file mean.
	 * @param Context    $context The extension, its new names and paths, and the settings.
	 */
	private function require_right_addresses( SourceFile $file, FilePaths $paths, Context $context ): void {
		$is_left = TestAddresses::covers( $file, $context );
		foreach ( $is_left ? array() : $file->nodes( Expr\FuncCall::class ) as $call ) {
			$arguments = 'plugins_url' === StaticCallbacks::called( $call ) && ! $call->isFirstClassCallable() ? $call->getArgs() : array();
			$plugin    = $arguments[1]->value ?? null;
			if ( ! isset( $arguments[0] ) || $plugin instanceof Scalar\MagicConst\File ) {
				continue;
			}
			$address = $arguments[0]->value;
			while ( $address instanceof Concat ) {
				$address = $address->left;
			}
			$known = self::known_text( $address );
			if ( null === $known ) {
				$context->tree->unclear->is_judged( 'paths', $file, $call, 'The start of this address is known only when the code runs, so the tool cannot see which file it leads to.' );
				continue;
			}
			$now = FilePaths::normalize( "$paths->new_root/$known" );
			if ( $this->new_place( FilePaths::normalize( $known ), $now, $paths->new_root, $context ) !== $now ) {
				$context->tree->unclear->is_judged( 'paths', $file, $call, 'The file of this address moves away from the extension\'s main file, so the address would be wrong.' );
			}
		}
		foreach ( $file->path === $context->config->text( 'main_file' ) ? array() : $file->nodes( Scalar\MagicConst\File::class ) as $constant ) {
			$argument = SourceFile::parent( $constant );
			$call     = $argument instanceof Node\Arg ? SourceFile::parent( $argument ) : null;
			if ( ( ! $call instanceof Expr || null === $paths->folder( $call ) ) && ! ( $is_left && 'plugins_url' === StaticCallbacks::called( $call ) ) ) {
				$context->tree->unclear->is_judged( 'paths', $file, $constant, 'This file moves, and the tool does not know what the code does with its path.' );
			}
		}
	}

	/**
	 * Stops at a text that is the path of a file or folder of the extension when the tool cannot see where the path starts,
	 * such as `plugin_dir_url( WCPAY_PLUGIN_FILE ) . 'includes/a.js'`. The same for the name of a template that core does not
	 * carry, which WooCommerce looks up by its path below the templates folder. In a test a wrong path cannot go unnoticed.
	 *
	 * @param SourceFile $file    The file.
	 * @param FilePaths  $paths   What path expressions in the file mean.
	 * @param Context    $context The extension, its new names and paths, and the settings.
	 */
	private function require_known_starts( SourceFile $file, FilePaths $paths, Context $context ): void {
		if ( $context->layout->is_test( $file->path ) ) {
			return;
		}
		$known   = array_map( SourceFile::parent( ... ), $paths->starts() );
		$checked = $context->config->map( 'asset_arguments' ) + array( 'plugins_url' => '1' );
		foreach ( array_merge( $file->nodes( Scalar\String_::class ), $file->nodes( Node\InterpolatedStringPart::class ) ) as $text ) {
			$path = str_contains( $text->value, '/' ) ? FilePaths::normalize( (string) preg_replace( '~^/?woocommerce-payments/~', '', $text->value ) ) : '';
			if ( isset( $context->tree->all_paths[ "templates/$path" ] ) && $context->layout->is_removed( "templates/$path" ) ) {
				$context->tree->unclear->is_judged( 'paths', $file, $text, 'Core does not carry this template.' );
			}
			if ( ! isset( $context->tree->files[ $path ] ) && ! ( str_ends_with( $text->value, '/' ) && isset( $context->tree->folders[ $path ] ) ) ) {
				continue;
			}
			$around = SourceFile::parent( $text );
			while ( ( $around instanceof Concat || $around instanceof Scalar\InterpolatedString ) && ! in_array( $around, $known, true ) ) {
				$around = SourceFile::parent( $around );
			}
			$is_checked = in_array( $around, $known, true ) || ( $around instanceof Node\Arg && isset( $checked[ StaticCallbacks::called( SourceFile::parent( $around ) ) ] ) );
			if ( ! $is_checked ) {
				$context->tree->unclear->is_judged( 'paths', $file, $text, 'This is the path of a file or folder of the extension, but the tool cannot see where the path starts.' );
			}
		}
	}

	/**
	 * Stops at the name of a script, style or image that the extension does not have. One class of the extension, AssetLocator,
	 * decides where these files are; core changes that class by hand. So the names stay as they are, but each must be a file in
	 * one of the folders that the class is for. Built files cannot be checked: they are not in the repository.
	 *
	 * @param SourceFile $file    The file. A test may also name files of its own, outside those folders.
	 * @param Context    $context The extension, its new names and paths, and the settings.
	 */
	private function require_known_assets( SourceFile $file, Context $context ): void {
		$is_product   = $file->path === $context->config->text( 'main_file' ) || null !== $context->layout->class_folder( $file->path );
		$takes_a_name = $context->config->map( 'asset_arguments' );
		foreach ( array( Expr\StaticCall::class, Expr\MethodCall::class ) as $type ) {
			foreach ( $file->nodes( $type ) as $call ) {
				$position = $takes_a_name[ StaticCallbacks::called( $call ) ] ?? null;
				$name     = null === $position || $call->isFirstClassCallable() ? null : ( $call->getArgs()[ (int) $position - 1 ]->value ?? null );
				$start    = $name;
				while ( $start instanceof Concat ) {
					$start = $start->left;
				}
				// One of these methods may pass on what it was given. Its own callers are checked.
				if ( null === $start || ( $start instanceof Expr\Variable && isset( $takes_a_name[ self::method_around( $call ) ] ) ) ) {
					continue;
				}
				$known    = (string) self::known_text( $start );
				$is_whole = $name instanceof Scalar\String_ && ! str_ends_with( $known, '/' );
				$folders  = array_filter( $context->config->texts( 'asset_folders' ), static fn( string $folder ): bool => str_starts_with( $known, $folder ) );
				$files    = array_filter( array_keys( $context->tree->files ), static fn( string $path ): bool => $is_whole ? $path === $known : str_starts_with( $path, $known ) );
				if ( $folders ? ! $files && ! $context->layout->is_built( $known ) : $is_product ) {
					$context->tree->unclear->is_judged( 'paths', $file, $call, ! $folders ? 'This must begin with one of the folders in "asset_folders" in config/rewriter.json, as plain text. The class that finds these files in core knows no other folder.' : 'The extension does not have this file.' );
				}
			}
		}
	}

	/**
	 * The lowercase name of the method that some code is in, or nothing.
	 *
	 * @param Node $code The code.
	 */
	private static function method_around( Node $code ): string {
		do {
			$code = SourceFile::parent( $code );
		} while ( $code && ! $code instanceof Node\Stmt\ClassMethod );
		return $code ? $code->name->toLowerString() : '';
	}

	/**
	 * A text, or the part of it before its first variable; null for any other expression.
	 *
	 * @param Expr $expression The expression.
	 */
	private static function known_text( Expr $expression ): ?string {
		if ( $expression instanceof Scalar\InterpolatedString ) {
			$first = $expression->parts[0];
			return $first instanceof Node\InterpolatedStringPart ? $first->value : null;
		}
		return $expression instanceof Scalar\String_ ? $expression->value : null;
	}
}
