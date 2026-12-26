<?php
/**
 * Writes docs/RULES.md. Run it with `composer docs`.
 *
 * @package WooCommerce\WooPaymentsPort
 */

declare( strict_types=1 );

require dirname( __DIR__ ) . '/vendor/autoload.php';

file_put_contents( dirname( __DIR__ ) . '/docs/RULES.md', Automattic\WooCommerce\WooPaymentsPort\Tests\Support\RulesPage::text() );
