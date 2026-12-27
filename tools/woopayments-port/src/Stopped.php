<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort;

/**
 * The tool cannot go on safely. The message is written for the person at the terminal: what is wrong and what to do.
 */
class Stopped extends \RuntimeException {
}
