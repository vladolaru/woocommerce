<?php
/**
 * Class file for WCPay\Core\Server\Request\Generic.
 *
 * @package WooCommerce Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request;

use Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\InvalidRequestParameterException;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request;

/**
 * Generic GET WCPay Server Request.
 */
class GetRequest extends Request {
	/**
	 * The request's API.
	 *
	 * @var string Check WCPay\Core\Server\APIs.
	 */
	private $api = ''; // Just to be safe in case someone misses to add it. It will be validated by default.

	/**
	 * Set api route.
	 *
	 * @param string $api Api route.
	 *
	 * @throws InvalidRequestParameterException
	 */
	public function set_api( string $api ) {
		$this->validate_api_route( $api );

		$this->api = null === $this->id ? $api : $api . "/$this->id";
	}

	/**
	 * Get API route.
	 *
	 * @return string
	 */
	public function get_api(): string {
		return $this->api;
	}

	/**
	 * Get method.
	 *
	 * @return string
	 */
	public function get_method(): string {
		return 'GET';
	}

	/**
	 * Override from parent class.
	 *
	 * @param mixed $id ID to set.
	 *
	 * @return void
	 */
	public function set_request_route_id_parameter( $id ) {
		$this->set_id( $id ); // We don't need extra validation here.
	}

	/**
	 * Set ID:
	 *
	 * @param mixed $id Set id.
	 *
	 * @return void
	 */
	public function set_id( $id ) {
		$this->id = $id;
	}

	/**
	 * Format response to array to prevent calling to_array() every time.
	 *
	 * @param  mixed $response The response from `WC_Payments_API_Client::request`.
	 * @return mixed           Either the same response, or the correct object.
	 */
	public function format_response( $response ) {
		return $response;
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Core\\Server\\Request\\Get_Request', false ) || \class_alias( GetRequest::class, 'WCPay\\Core\\Server\\Request\\Get_Request', false );
