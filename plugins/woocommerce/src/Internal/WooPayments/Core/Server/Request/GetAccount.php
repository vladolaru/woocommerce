<?php
/**
 * Class file for WCPay\Core\Server\Request\Get_Account.
 *
 * @package WooCommerce Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request;

use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;

/**
 * Request class for getting account data.
 */
class GetAccount extends Request {
	use UseTestModeOnlyWhenTestModeOnboarding;

	/**
	 * Specifies the WordPress hook name that will be triggered upon calling the send() method.
	 *
	 * @var string
	 */
	protected $hook = 'wcpay_get_account';

	/**
	 * Returns the request's API.
	 *
	 * @return string
	 */
	public function get_api(): string {
		return ApiClient::ACCOUNTS_API;
	}

	/**
	 * Returns the request's HTTP method.
	 */
	public function get_method(): string {
		return 'GET';
	}

	/**
	 * Set the WooCommerce store ID to send with the account request.
	 *
	 * @param string $woocommerce_store_id The WooCommerce store ID (UUID).
	 */
	public function set_woocommerce_store_id( string $woocommerce_store_id ): void {
		$this->set_param( 'woocommerce_store_id', $woocommerce_store_id );
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Core\\Server\\Request\\Get_Account', false ) || \class_alias( GetAccount::class, 'WCPay\\Core\\Server\\Request\\Get_Account', false );
