<?php
/**
 * Class file for WCPay\Core\Server\Request\Get_Charge.
 *
 * @package WooCommerce Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request;

use Automattic\WooCommerce\Internal\WooPayments\WooPayments;
use Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\InvalidRequestParameterException;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;

/**
 * Request class for getting intents.
 */
class GetCharge extends Request {

	/**
	 * Specifies the WordPress hook name that will be triggered upon calling the send() method.
	 *
	 * @var string
	 */
	protected $hook = 'wcpay_get_charge_request';
	/**
	 * Sets the intent ID, which will be used in the request URL.
	 *
	 * @param string $id Sets the intent ID, which will be used in the request URL.
	 *
	 * @throws InvalidRequestParameterException
	 */
	protected function set_id( string $id ) {
		/**
		 * `py_XYZ` objects are identical to charges, and sometimes occur
		 * whenever the payment was made in a non-deposit currency.
		 */
		$this->validate_stripe_id( $id, [ 'ch', 'py' ] );
		$this->id = $id;
	}

	/**
	 * Returns the request's API.
	 *
	 * @return string
	 * @throws InvalidRequestParameterException
	 */
	public function get_api(): string {
		return ApiClient::CHARGES_API . '/' . $this->id;
	}

	/**
	 * Returns the request's HTTP method.
	 */
	public function get_method(): string {
		return 'GET';
	}
	/**
	 * Formats the response from the server.
	 *
	 * @param  mixed $response The response from `WC_Payments_API_Client::request`.
	 * @return mixed           Either the same response, or the correct object.
	 */
	public function format_response( $response ) {
		if ( is_wp_error( $response ) ) {
			return $response;
		}

		return $this->api_client->add_additional_info_to_charge( $response );
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Core\\Server\\Request\\Get_Charge', false ) || \class_alias( GetCharge::class, 'WCPay\\Core\\Server\\Request\\Get_Charge', false );
