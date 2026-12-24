<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rules;

use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Context;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Edit;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\FileReferences;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\SourceFile;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use PhpParser\Node\Expr\Include_;
use PhpParser\Node\Stmt\Expression;

/**
 * Starts the loader of old class names.
 */
final class OldNameLoader implements Rule {

	/** {@inheritdoc} */
	public static function id(): string {
		return 'old-name-loader';
	}

	/** {@inheritdoc} */
	public static function purpose(): string {
		return 'Adds one line to the main file, right after the autoloader, that registers the generated map of old class names. With it, using an old name loads the class even when nothing has loaded it yet.';
	}

	/** {@inheritdoc} */
	public function edits( SourceFile $file, FileReferences $names, Context $context ): array {
		if ( $file->path !== $context->config->text( 'main_file' ) ) {
			return array();
		}
		foreach ( $file->statements as $statement ) {
			if ( $statement instanceof Expression && $statement->expr instanceof Include_ && str_contains( $file->text( $statement ), $context->config->text( 'autoloader' ) ) ) {
				$position = $statement->getEndFilePos() + 1;
				$class    = $context->config->text( 'namespace' ) . '\\' . $context->config->text( 'old_names_class' );
				return array( new Edit( $position, $position, "\n\\$class::register();", self::id() ) );
			}
		}
		throw new Stopped( "$file->path no longer loads {$context->config->text( 'autoloader' )} at its top level, so there is no place to register the old names." );
	}
}
