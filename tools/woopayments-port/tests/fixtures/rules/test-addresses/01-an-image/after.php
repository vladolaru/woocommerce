<?php
use WCPay\Exceptions\API_Exception;

class WC_Payments_Icons_Test extends WP_UnitTestCase {
	public function test_icons() {
		$icon = '<img src="' . AssetLocator::get_url( 'assets/images/check.svg' ) . '">';
		$this->assertSame(
			AssetLocator::get_url(
				"dist/index.js"
			),
			$icon
		);
		$other = plugins_url( 'assets/' . $icon, WCPAY_PLUGIN_FILE );
	}
}
