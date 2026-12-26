<?php
/**
 * Ends with an error while a folder that the tests made is still there. `composer check` runs it last.
 *
 * @package Automattic\WooCommerce\WooPaymentsPort
 */

declare( strict_types=1 );

require __DIR__ . '/../vendor/autoload.php';

$left = Automattic\WooCommerce\WooPaymentsPort\Tests\Support\Folders::left();
if ( $left ) {
	fwrite( STDERR, "The tests left these folders behind. Find out why, unless a run was killed or is still going, and delete them:\n" . implode( "\n", $left ) . "\n" );
	exit( 1 );
}
