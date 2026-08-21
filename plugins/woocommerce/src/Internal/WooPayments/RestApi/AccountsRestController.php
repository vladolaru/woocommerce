<?php
/**
 * Class WC_REST_Payments_Accounts_Controller
 *
 * @package WooCommerce\Payments\Admin
 */

namespace Automattic\WooCommerce\Internal\WooPayments\RestApi;

use Automattic\WooCommerce\Internal\WooPayments\Account;
use Automattic\WooCommerce\Internal\WooPayments\WooPayments;
use WP_Error;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST controller for account details and status.
 */
class AccountsRestController extends BaseRestController {

	/**
	 * Endpoint path.
	 *
	 * @var string
	 */
	protected $rest_base = 'payments/accounts';

	/**
	 * Configure REST API routes.
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/payments/accounts',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_account_data' ],
				'permission_callback' => [ $this, 'check_permission' ],
			]
		);

		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/session',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'create_embedded_account_session' ],
				'permission_callback' => [ $this, 'check_permission' ],
			]
		);
	}

	/**
	 * Get account details via API.
	 *
	 * @see \Automattic\WooCommerce\Internal\WooPayments\Abilities\Domain\GetAccount
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public function get_account_data() {
		$account = WooPayments::get_account_service()->get_cached_account_data();
		if ( [] === $account ) {
			$default_currency = get_woocommerce_currency();
			$status           = Account::is_on_boarding_disabled() ? 'ONBOARDING_DISABLED' : 'NOACCOUNT';
			$account          = [
				'card_present_eligible'    => false,
				'country'                  => WC()->countries->get_base_country(),
				'current_deadline'         => null,
				'has_overdue_requirements' => false,
				'has_pending_requirements' => false,
				'statement_descriptor'     => '',
				'status'                   => $status,
				'store_currencies'         => [
					'default'   => $default_currency,
					'supported' => [
						$default_currency,
					],
				],
				'customer_currencies'      => [
					'supported' => [
						$default_currency,
					],
				],
			];
		}

		if ( false !== $account ) {
			// Add extra properties to account if necessary.
			$account['card_present_eligible'] = false;
			$account['test_mode']             = WooPayments::mode()->is_test();
			$account['test_mode_onboarding']  = WooPayments::mode()->is_test_mode_onboarding();
		}

		return rest_ensure_response( $account );
	}

	/**
	 * Create an account embedded session via the API.
	 *
	 * @return WP_Error|WP_REST_Response
	 */
	public function create_embedded_account_session() {
		$account_session = WooPayments::get_account_service()->create_embedded_account_session();

		if ( $account_session ) {
			$account_session['locale'] = get_user_locale();
		}

		return rest_ensure_response( $account_session );
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WC_REST_Payments_Accounts_Controller', false ) || \class_alias( AccountsRestController::class, 'WC_REST_Payments_Accounts_Controller', false );
