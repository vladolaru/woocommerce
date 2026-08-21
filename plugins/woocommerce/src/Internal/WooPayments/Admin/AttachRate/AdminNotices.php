<?php
/**
 * Coordinator for WooPayments admin notice nudges.
 *
 * Each individual notice is its own subclass of
 * WC_Payments_Abstract_Admin_Notice in includes/admin/attach-rate/. This class
 * instantiates them all and dispatches the lifecycle hooks to each.
 *
 * @package WooCommerce\Payments\Admin
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Admin\AttachRate;

use Automattic\WooCommerce\Internal\WooPayments\Account;
use Automattic\WooCommerce\Internal\WooPayments\Gateway;

defined( 'ABSPATH' ) || exit;

/**
 * Coordinates the admin notice subclasses: holds an instance of each, and
 * forwards init_hooks() / init_global_hooks() to all of them.
 */
class AdminNotices {

	/**
	 * Notices managed by this coordinator.
	 *
	 * @var AbstractAdminNotice[]
	 */
	private $notices;

	/**
	 * Constructor.
	 *
	 * @param Gateway $wcpay_gateway WCPay Gateway instance.
	 * @param Account      $account       Account service instance.
	 */
	public function __construct( Gateway $wcpay_gateway, Account $account ) {
		$this->notices = [
			new OneAndDoneNotice( $wcpay_gateway, $account ),
			new TestToLiveNotice( $wcpay_gateway, $account ),
			new PostKycActivationNotice( $wcpay_gateway, $account ),
		];
	}

	/**
	 * Dispatches init_global_hooks() to every notice. Called on every request
	 * so notices can register non-admin handlers (e.g. order-completion cache
	 * invalidators that fire from storefront checkout and REST webhooks).
	 *
	 * @return void
	 */
	public function init_global_hooks(): void {
		foreach ( $this->notices as $notice ) {
			$notice->init_global_hooks();
		}
	}

	/**
	 * Dispatches init_hooks() to every notice. Gated to admin context by the
	 * caller in WC_Payments::init().
	 *
	 * @return void
	 */
	public function init_hooks(): void {
		foreach ( $this->notices as $notice ) {
			$notice->init_hooks();
		}
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WC_Payments_Admin_Notices', false ) || \class_alias( AdminNotices::class, 'WC_Payments_Admin_Notices', false );
