<?php
use WCPay\Exceptions\API_Exception;

class WC_Payments_Icons_Test extends WP_UnitTestCase {
	public function test_icons() {
		$icon = '<img src="' . plugins_url( 'assets/images/check.svg', WCPAY_PLUGIN_FILE ) . '">';
		$this->assertSame(
			\plugins_url(
				"dist/index.js",
				WCPAY_PLUGIN_FILE
			),
			$icon
		);
		$other = plugins_url( 'assets/' . $icon, WCPAY_PLUGIN_FILE );
	}
}
