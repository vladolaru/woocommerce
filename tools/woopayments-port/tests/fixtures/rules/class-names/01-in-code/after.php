<?php
class WC_Payments {
	public function start( Account $account ): self {
		$copy = new Account( new WC_Logger() );
		if ( $account instanceof \Automattic\WooCommerce\Internal\WooPayments\Account ) {
			return WooPayments::start( $copy );
		}
		return $this;
	}
}
