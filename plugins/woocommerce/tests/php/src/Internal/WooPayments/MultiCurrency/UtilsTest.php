<?php
/**
 * Class WCPay_Multi_Currency_Utils_Tests
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\MultiCurrency;

use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

/**
 * WCPay\MultiCurrency\Utils unit tests.
 */
class UtilsTest extends WooPaymentsUnitTestCase {
	/**
	 * WCPay\MultiCurrency\Utils instance.
	 *
	 * @var \Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\Utils
	 */
	private $utils;

	/**
	 * Pre-test setup
	 */
	public function set_up() {
		parent::set_up();

		$this->utils = new \Automattic\WooCommerce\Internal\WooPayments\MultiCurrency\Utils();
	}

	public function test_is_call_in_backtrace_return_false() {
		$this->assertFalse( $this->utils->is_call_in_backtrace( [ 'test' ] ) );
	}

	public function test_is_call_in_backtrace_return_true() {
		$this->assertTrue( $this->utils->is_call_in_backtrace( [ 'WCPay_Multi_Currency_Utils_Tests->test_is_call_in_backtrace_return_true' ] ) );
	}

	public function test_is_page_with_vars_return_false() {
		$this->assertFalse( $this->utils->is_page_with_vars( [ 'test' ], [ 'test' ] ) );
	}

	public function test_is_page_with_vars_return_true() {
		global $wp;
		$wp->query_vars = [
			'pagename'       => 'checkout',
			'order-received' => '42',
		];
		$this->assertTrue( $this->utils->is_page_with_vars( [ 'checkout' ], [ 'order-received' ] ) );
	}

	public function test_is_admin_api_request_returns_false() {
		$_SERVER['HTTP_REFERER'] = 'http://example.org/';
		$_SERVER['REQUEST_URI']  = trailingslashit( rest_get_url_prefix() );
		$this->assertFalse( $this->utils->is_admin_api_request() );
	}

	public function test_is_admin_api_request_returns_true() {
		$_SERVER['HTTP_REFERER'] = 'http://example.org/wp-admin/';
		$_SERVER['REQUEST_URI']  = trailingslashit( rest_get_url_prefix() );
		$this->assertTrue( $this->utils->is_admin_api_request() );
	}

	public function test_is_admin_api_request_returns_false_with_store_api() {
		$_SERVER['HTTP_REFERER'] = 'http://example.org/wp-admin/';
		$_SERVER['REQUEST_URI']  = trailingslashit( rest_get_url_prefix() ) . 'wc/store/v1/checkout';

		$this->assertFalse( $this->utils->is_admin_api_request() );

		unset( $_REQUEST['rest_route'] );
	}
}
