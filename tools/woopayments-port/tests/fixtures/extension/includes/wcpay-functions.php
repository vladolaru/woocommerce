<?php
/**
 * Functions.
 */

namespace WCPay;

/**
 * Formats an amount.
 *
 * @param int $amount The amount.
 */
function format_amount( int $amount ): string {
	return number_format( $amount / 100, 2 );
}
