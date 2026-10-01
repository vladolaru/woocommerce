<?php
/**
 * Class WC_REST_Payments_Early_Fraud_Warnings_Controller
 *
 * @package WooCommerce\Payments\Admin
 */

namespace Automattic\WooCommerce\Internal\WooPayments\RestApi;

use Automattic\WooCommerce\Internal\WooPayments\DatabaseCache;
use Automattic\WooCommerce\Internal\WooPayments\OrderService;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\WooPayments;
use WP_REST_Request;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST controller for the payments carrying an actionable early fraud warning.
 *
 * The Overview task reads this on mount rather than from the localized settings blob, so a
 * warning resolved during the session stops being reported without a full page reload, and
 * so the bounded order query behind it does not run on every wc-admin screen.
 */
class EarlyFraudWarningsRestController extends BaseRestController {

	/**
	 * Endpoint path.
	 *
	 * @var string
	 */
	protected $rest_base = 'payments/early_fraud_warnings';

	/**
	 * Order service.
	 *
	 * @var OrderService
	 */
	private $order_service;

	/**
	 * Database cache.
	 *
	 * @var DatabaseCache
	 */
	private $database_cache;

	/**
	 * Constructor.
	 *
	 * @param ApiClient    $api_client     WooCommerce Payments API client.
	 * @param OrderService $order_service  Order service.
	 * @param DatabaseCache            $database_cache Database cache.
	 */
	public function __construct(
		ApiClient $api_client,
		OrderService $order_service,
		DatabaseCache $database_cache
	) {
		parent::__construct( $api_client );
		$this->order_service  = $order_service;
		$this->database_cache = $database_cache;
	}

	/**
	 * Configure REST API routes.
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/active',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_active_early_fraud_warnings' ],
				'permission_callback' => [ $this, 'check_permission' ],
			]
		);
	}

	/**
	 * Retrieve the orders whose latest early fraud warning is still actionable.
	 *
	 * @param WP_REST_Request $_unused_request Full data about the request.
	 *
	 * @return WP_REST_Response
	 */
	public function get_active_early_fraud_warnings( $_unused_request ) {
		$cache_key = WooPayments::mode()->is_test()
			? DatabaseCache::EARLY_FRAUD_WARNING_ORDERS_KEY_TEST_MODE
			: DatabaseCache::EARLY_FRAUD_WARNING_ORDERS_KEY;

		$early_fraud_warnings = $this->database_cache->get_or_add(
			$cache_key,
			function () {
				return $this->order_service->get_actionable_early_fraud_warning_orders();
			},
			'is_array'
		);

		return rest_ensure_response( is_array( $early_fraud_warnings ) ? $early_fraud_warnings : [] );
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WC_REST_Payments_Early_Fraud_Warnings_Controller', false ) || \class_alias( EarlyFraudWarningsRestController::class, 'WC_REST_Payments_Early_Fraud_Warnings_Controller', false );
