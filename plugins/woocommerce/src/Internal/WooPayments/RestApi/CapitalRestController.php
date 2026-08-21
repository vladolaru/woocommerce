<?php
/**
 * Class WC_REST_Payments_Capital_Controller
 *
 * @package WooCommerce\Payments\Admin
 */

namespace Automattic\WooCommerce\Internal\WooPayments\RestApi;

use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST controller for Capital loans functionality.
 */
class CapitalRestController extends BaseRestController {

	/**
	 * Endpoint path.
	 *
	 * @var string
	 */
	protected $rest_base = 'payments/capital';

	/**
	 * Configure REST API routes.
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/active_loan_summary',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_active_loan_summary' ],
				'permission_callback' => [ $this, 'check_permission' ],
			]
		);
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/loans',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_loans' ],
				'permission_callback' => [ $this, 'check_permission' ],
			]
		);
	}

	/**
	 * Retrieve the summary of the active Capital loan.
	 *
	 * @see \Automattic\WooCommerce\Internal\WooPayments\Abilities\Domain\GetActiveLoanSummary
	 */
	public function get_active_loan_summary() {
		$request = Request::get( ApiClient::CAPITAL_API . '/active_loan_summary' );
		$request->assign_hook( 'wcpay_get_active_loan_summary_request' );
		return $request->handle_rest_request();
	}

	/**
	 * Retrieve all the past and present Capital loans.
	 */
	public function get_loans() {
		$request = Request::get( ApiClient::CAPITAL_API . '/loans' );
		$request->assign_hook( 'wcpay_get_loans_request' );
		return $request->handle_rest_request();
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WC_REST_Payments_Capital_Controller', false ) || \class_alias( CapitalRestController::class, 'WC_REST_Payments_Capital_Controller', false );
