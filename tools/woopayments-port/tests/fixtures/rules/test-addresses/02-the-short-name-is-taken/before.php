<?php
use Their\AssetLocator;

class WC_Payments_Icons_Test extends WP_UnitTestCase {
	public function test_icons() {
		$this->assertSame( AssetLocator::a(), plugins_url( 'assets/images/check.svg', WCPAY_PLUGIN_FILE ) );
	}
}
