<?php
class WC_Payments {
	public static function init( $account ) {
		add_action( 'init', [ WC_Payments_Account::class, 'refresh' ] );
		add_action( 'init', [ __CLASS__, 'start' ] );
		add_action( 'init', [ $account, 'country' ] );
	}
}
