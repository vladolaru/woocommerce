<?php
/**
 * Class file for WCPay\Core\Server\Request\Activate_PM_Promotion.
 *
 * @package WooCommerce Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request;

use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request;
use Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\InvalidRequestParameterException;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;

/**
 * Request class for activating a PM promotion.
 */
class ActivatePaymentMethodPromotion extends Request {
	/**
	 * Specifies the WordPress hook name that will be triggered upon calling the send() method.
	 *
	 * @var string
	 */
	protected $hook = 'wcpay_activate_pm_promotion_request';

	/**
	 * Returns the request's API.
	 *
	 * @return string
	 *
	 * @throws \InvalidArgumentException If ID is not set.
	 */
	public function get_api(): string {
		if ( empty( $this->id ) ) {
			throw new \InvalidArgumentException( 'Promotion ID is required for activation' );
		}
		return ApiClient::PROMOTIONS_API . '/' . $this->id . '/activate';
	}

	/**
	 * Returns the request's HTTP method.
	 */
	public function get_method(): string {
		return 'POST';
	}

	/**
	 * Sets the promotion instance ID, which will be used in the request URL.
	 *
	 * @param string $id Sets the promotion instance ID, which will be used in the request URL.
	 */
	protected function set_id( string $id ) {
		$this->id = $id;
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Core\\Server\\Request\\Activate_PM_Promotion', false ) || \class_alias( ActivatePaymentMethodPromotion::class, 'WCPay\\Core\\Server\\Request\\Activate_PM_Promotion', false );
