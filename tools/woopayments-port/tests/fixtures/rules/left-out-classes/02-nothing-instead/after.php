<?php
use WC_Payments_Account;

class WC_Payments {
	protected $provides = [
		WC_Payments::class,
		WC_Payments_Account::class,
	];

	public function register() {
		$this->add( WC_Payments_Account::class );
	}
}
