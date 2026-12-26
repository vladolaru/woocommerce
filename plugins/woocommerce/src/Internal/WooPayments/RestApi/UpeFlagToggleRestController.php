<?php
/**
 * Class WC_REST_UPE_Flag_Toggle_Controller
 *
 * @package WooCommerce\Payments\Admin
 */

namespace Automattic\WooCommerce\Internal\WooPayments\RestApi;

use WP_REST_Controller;

/**
 * REST controller for UPE feature flag. Needs to stay in the codebase to avoid error on plugin update for versions 6.9.2 or earlier.
 */
class UpeFlagToggleRestController extends WP_REST_Controller {
	/**
	 * Register routes.
	 */
	public function register_routes() {}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WC_REST_UPE_Flag_Toggle_Controller', false ) || \class_alias( UpeFlagToggleRestController::class, 'WC_REST_UPE_Flag_Toggle_Controller', false );
