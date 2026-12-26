<?php
/**
 * WC_Payments_Tasks class
 *
 * @package WooCommerce\Payments\Tasks
 */

namespace Automattic\WooCommerce\Internal\WooPayments;

use Automattic\WooCommerce\Admin\Features\OnboardingTasks\TaskLists;
use Automattic\WooCommerce\Internal\WooPayments\Tasks\TaskDisputes;

if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}

/**
 * Hooks into WC TaskLists to display WCPay tasks.
 */
class Tasks {

	/**
	 * WC_Payments_Admin_Tasks constructor.
	 */
	public static function init() {
		// As WooCommerce Onboarding tasks need to hook into 'init' and requires an API call.
		// We only add this task for users who can manage_woocommerce / view the task.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		add_action( 'init', [ 'WC_Payments_Tasks', 'add_task_disputes_need_response' ] );
	}

	/**
	 * Adds a task to the WC 'Things to do next' task list the if disputes awaiting response.
	 */
	public static function add_task_disputes_need_response() {
		$account_service = WooPayments::get_account_service();
		// The task is not required if the account service is unavailable or the Stripe account is invalid.
		if ( ! $account_service || ! $account_service->is_stripe_account_valid() ) {
			return;
		}

		// 'extended' = 'Things to do next' task list on WooCommerce > Home.
		TaskLists::add_task( 'extended', new TaskDisputes() );
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WC_Payments_Tasks', false ) || \class_alias( Tasks::class, 'WC_Payments_Tasks', false );
