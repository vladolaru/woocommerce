<?php
class WC_Payments {
	public static function init( $account ) {
		add_action( 'init', [ 'WC_Payments_Account', 'refresh' ] );
		add_action( 'init', [ 'WC_Payments', 'start' ] );
		add_action( 'init', [ $account, 'country' ] );
	}
}
