<?php
use Automattic\WooCommerce\Internal\WooPayments\Exceptions\ApiException as API_Exception;
use Vendor\ApiException;

class WC_Payments {
	public function report( API_Exception $ours, ApiException $theirs ) {}
}
