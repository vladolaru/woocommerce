<?php
/**
 * Class file for WCPay\Core\Server\Request\Get_Setup_Intention.
 *
 * @package WooCommerce Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request;

use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\Models\ApiSetupIntention;
use Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\InvalidRequestParameterException;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;

/**
 * Request class for getting setup intents.
 */
class GetSetupIntention extends Request {

	/**
	 * Specifies the WordPress hook name that will be triggered upon calling the send() method.
	 *
	 * @var string
	 */
	protected $hook = 'wcpay_get_setup_intent_request';

	/**
	 * Sets the intent ID, which will be used in the request URL.
	 *
	 * @param string $setup_intent_id Sets the setup intent ID, which will be used in the request URL.
	 *
	 * @throws InvalidRequestParameterException
	 */
	protected function set_id( string $setup_intent_id ) {
		$this->validate_stripe_id( $setup_intent_id );
		$this->id = $setup_intent_id;
	}

	/**
	 * Returns the request's API.
	 *
	 * @return string
	 * @throws InvalidRequestParameterException
	 */
	public function get_api(): string {
		return ApiClient::SETUP_INTENTS_API . '/' . $this->id;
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
	 * @return ApiSetupIntention Either the same response, or the correct object.
	 */
	public function format_response( $response ) {
		return $this->api_client->deserialize_setup_intention_object_from_array( $response );
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Core\\Server\\Request\\Get_Setup_Intention', false ) || \class_alias( GetSetupIntention::class, 'WCPay\\Core\\Server\\Request\\Get_Setup_Intention', false );
