<?php
class WC_Payments {
	public function start() {
		remove_action( 'init', [ 'WC_Payments_Account', 'refresh' ] );
		remove_action( 'init', 'WC_Payments_Account::refresh' );
	}
}
