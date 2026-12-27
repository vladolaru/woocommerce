<?php
class WC_Payments {
	public function start( WC_Payments_Account $account ): self {
		$copy = new WC_Payments_Account( new WC_Logger() );
		if ( $account instanceof \WC_Payments_Account ) {
			return WC_Payments::start( $copy );
		}
		return $this;
	}
}
