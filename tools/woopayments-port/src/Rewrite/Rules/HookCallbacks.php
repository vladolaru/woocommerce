<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rules;

use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Context;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Edit;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\FileReferences;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\SourceFile;

/**
 * Keeps the old class name in static hook callbacks.
 */
final class HookCallbacks implements Rule {

	/** {@inheritdoc} */
	public static function id(): string {
		return 'hook-callbacks';
	}

	/** {@inheritdoc} */
	public static function purpose(): string {
		return 'A static hook callback written as `[ X::class, \'method\' ]` gets the old class name as a text. WordPress finds a static callback by its class name, so a plugin that removes our callback by the old name keeps working. A pair that is stored in a variable stops the run, because the tool cannot see where it goes.';
	}

	/** {@inheritdoc} */
	public function edits( SourceFile $file, FileReferences $names, Context $context ): array {
		$edits = array();
		foreach ( $names->callbacks as [ $class, $old ] ) {
			$edits[] = new Edit( $class->getStartFilePos(), $class->getEndFilePos() + 1, "'" . str_replace( '\\', '\\\\', $old ) . "'", self::id() );
		}
		return $edits;
	}
}
