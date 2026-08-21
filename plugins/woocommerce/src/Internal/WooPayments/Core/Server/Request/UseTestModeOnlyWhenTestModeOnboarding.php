<?php
/**
 * Trait file for WCPay\Core\Server\Request\Use_Test_Mode_Only_When_Test_Mode_Onboarding.
 *
 * @package WooCommerce Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request;

/**
 * Trait for requests that we send the test_mode flag only when the site is onboarding in test mode.
 */
trait UseTestModeOnlyWhenTestModeOnboarding {
	/**
	 * Set the test_mode parameter to true only if in dev mode.
	 *
	 * @return array
	 */
	public static function get_default_params() {
		$params              = parent::get_default_params();
		$params['test_mode'] = \Automattic\WooCommerce\Internal\WooPayments\WooPayments::mode()->is_test_mode_onboarding();

		return $params;
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \trait_exists( 'WCPay\\Core\\Server\\Request\\Use_Test_Mode_Only_When_Test_Mode_Onboarding', false ) || \class_alias( UseTestModeOnlyWhenTestModeOnboarding::class, 'WCPay\\Core\\Server\\Request\\Use_Test_Mode_Only_When_Test_Mode_Onboarding', false );
