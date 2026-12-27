<?php
use function WCPay\format_amount;
use const Vendor\LIMIT;

class WC_Payments {
	public function total() {
		return format_amount( LIMIT );
	}
}
