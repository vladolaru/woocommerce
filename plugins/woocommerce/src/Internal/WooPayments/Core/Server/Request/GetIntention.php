<?php
/**
 * Class file for WCPay\Core\Server\Request\Create_Intent.
 *
 * @package WooCommerce Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request;

use Automattic\WooCommerce\Internal\WooPayments\WooPayments;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\HttpInterface;
use Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\InvalidRequestParameterException;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;

/**
 * Request class for getting intents.
 */
class GetIntention extends Request {
	/**
	 * Intent id.
	 *
	 * @var string $intent_id
	 */
	private $intent_id;

	/**
	 * Specifies the WordPress hook name that will be triggered upon calling the send() method.
	 *
	 * @var string
	 */
	protected $hook = 'wcpay_get_intent_request';

	/**
	 * Class constructor.
	 *
	 * @param ApiClient     $api_client Api client.
	 * @param HttpInterface $http_interface Http interface.
	 * @param string                     $intent_id Intent id.
	 *
	 * @throws InvalidRequestParameterException
	 */
	public function __construct( ApiClient $api_client, HttpInterface $http_interface, string $intent_id ) {
		$this->validate_stripe_id( $intent_id );
		parent::__construct( $api_client, $http_interface );
		$this->intent_id = $intent_id;
	}

	/**
	 * Returns the request's API.
	 *
	 * @return string
	 * @throws InvalidRequestParameterException
	 */
	public function get_api(): string {
		return ApiClient::INTENTIONS_API . '/' . $this->intent_id;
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
		return $this->api_client->deserialize_payment_intention_object_from_array( $response );
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Core\\Server\\Request\\Get_Intention', false ) || \class_alias( GetIntention::class, 'WCPay\\Core\\Server\\Request\\Get_Intention', false );
