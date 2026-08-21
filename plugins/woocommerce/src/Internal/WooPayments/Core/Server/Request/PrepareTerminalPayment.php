<?php
/**
 * Class file for WCPay\Core\Server\Request\Prepare_Terminal_Payment.
 *
 * @package WooCommerce Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request;

use Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\InvalidRequestParameterException;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;

/**
 * Request class for preparing a terminal payment before confirmation.
 */
class PrepareTerminalPayment extends Request {
	use Intention;

	/**
	 * Order ID required for server-side intent metadata validation.
	 *
	 * @var string[]
	 */
	const REQUIRED_PARAMS = [ 'order_id' ];

	/**
	 * Specifies the WordPress hook name that will be triggered upon calling the send() method.
	 *
	 * @var string
	 */
	protected $hook = 'wcpay_prepare_terminal_payment_request';

	/**
	 * Sets the intent ID, which will be used in the request URL.
	 *
	 * @param string $id Sets the intent ID, which will be used in the request URL.
	 *
	 * @throws InvalidRequestParameterException
	 */
	protected function set_id( string $id ) {
		$this->validate_stripe_id( $id );
		$this->id = $id;
	}

	/**
	 * Sets the order ID used to validate the PaymentIntent belongs to the order before preparation.
	 *
	 * @param int $order_id Order ID.
	 */
	public function set_order_id( int $order_id ): void {
		$this->set_param( 'order_id', $order_id );
	}

	/**
	 * Returns the request's API.
	 *
	 * @return string
	 */
	public function get_api(): string {
		return ApiClient::INTENTIONS_API . '/' . $this->id . '/prepare_terminal_payment';
	}

	/**
	 * Returns the request's HTTP method.
	 */
	public function get_method(): string {
		return 'POST';
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Core\\Server\\Request\\Prepare_Terminal_Payment', false ) || \class_alias( PrepareTerminalPayment::class, 'WCPay\\Core\\Server\\Request\\Prepare_Terminal_Payment', false );
