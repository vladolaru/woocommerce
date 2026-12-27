<?php
use WC_Payments_Retired;
use WC_Payments_Account;

class WC_Payments {
	protected $provides = [
		WC_Payments::class,
		WC_Payments_Account::class,
		WC_Payments_Retired::class,
	];

	public function register() {
		$this->add( WC_Payments_Account::class );

		$this->add( WC_Payments_Retired::class );
	}
}
