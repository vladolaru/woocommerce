<?php
use Their\AssetLocator;

class WC_Payments_Icons_Test extends WP_UnitTestCase {
	public function test_icons() {
		$this->assertSame( AssetLocator::a(), \Automattic\WooCommerce\Internal\WooPayments\PluginManagement\AssetLocator::get_url( 'assets/images/check.svg' ) );
	}
}
