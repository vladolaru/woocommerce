<?php
/**
 * Class WC_REST_Payments_Connection_Tokens_Controller
 *
 * @package WooCommerce\Payments\Admin
 */

namespace Automattic\WooCommerce\Internal\WooPayments\RestApi;

use Automattic\WooCommerce\Internal\WooPayments\WooPayments;
use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST controller for terminal tokens.
 */
class ConnectionTokensRestController extends BaseRestController {

	/**
	 * Endpoint path.
	 *
	 * @var string
	 */
	protected $rest_base = 'payments/connection_tokens';

	/**
	 * Configure REST API routes.
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/payments/connection_tokens',
			[
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => [ $this, 'create_token' ],
				'permission_callback' => [ $this, 'check_permission' ],
			]
		);
	}

	/**
	 * Create a connection token via API.
	 *
	 * @param WP_REST_Request $request Full data about the request.
	 */
	public function create_token( $request ) {
		$response = $this->forward_request( 'create_token', [ $request ] );

		// As an aid to mobile clients, tuck in the test_mode flag in the response returned to the request.
		if ( is_a( $response, 'WP_REST_Response' ) ) {
			if ( property_exists( $response, 'data' ) ) {
				if ( is_array( $response->data ) ) {
					$response->data['test_mode'] = WooPayments::mode()->is_test();
				}
			}
		}

		return $response;
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WC_REST_Payments_Connection_Tokens_Controller', false ) || \class_alias( ConnectionTokensRestController::class, 'WC_REST_Payments_Connection_Tokens_Controller', false );
