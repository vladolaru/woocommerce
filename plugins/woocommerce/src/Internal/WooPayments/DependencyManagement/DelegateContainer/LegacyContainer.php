<?php
/**
 * Class LegacyContainer
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\DependencyManagement\DelegateContainer;

use Automattic\WooCommerce\Internal\WooPayments\WooPayments;
use Automattic\WooCommerce\Internal\WooPayments\Vendor\Psr\Container\ContainerInterface;
use Automattic\WooCommerce\Internal\WooPayments\Vendor\League\Container\Exception\ContainerException;

/**
 * WooPayments Legacy Container Delegate.
 *
 * This class is a proxy between `src` and `includes`, allowing
 * `includes` classes to be used as dependencies.
 */
class LegacyContainer implements ContainerInterface {
	/**
	 * Finds an entry of the container by its identifier and returns it.
	 *
	 * @template ID
	 * @param class-string<ID> $id Identifier of the entry to look for.
	 * @return ID
	 * @throws ContainerException In case the container cannot resolve the identifier.
	 */
	public function get( $id ) {
		$method = $this->transform_class_to_method( $id );

		if ( ! $this->has( $id ) ) {
			throw new ContainerException( esc_html( sprintf( 'Class (%s) is not being managed by the legacy container', $id ) ) );
		}

		return $this->$method();
	}

	/**
	 * Returns true if the container can return an entry for the given identifier.
	 * Returns false otherwise.
	 *
	 * @param string $id Identifier of the entry to look for.
	 * @return bool
	 */
	public function has( $id ) {
		$method = $this->transform_class_to_method( $id );
		return method_exists( $this, $method );
	}

	/**
	 * Transforms the name of an existing class to a method name.
	 *
	 * @param string $class_name The name of a class from `includes`.
	 * @return string            Possibly the name of a private method of this class.
	 */
	private function transform_class_to_method( string $class_name ) {
		return 'get_' . str_replace( '\\', '_', strtolower( $class_name ) ) . '_instance';
	}

	/**
	 * Returns an instance of the mode class.
	 *
	 * @return \Automattic\WooCommerce\Internal\WooPayments\Core\Mode
	 */
	private function get_wcpay_core_mode_instance() {
		return WooPayments::mode();
	}

	/**
	 * Returns main CC gateway registered for WCPay.
	 *
	 * @return \Automattic\WooCommerce\Internal\WooPayments\Gateway
	 */
	private function get_wc_payment_gateway_wcpay_instance() {
		return WooPayments::get_gateway();
	}

	/**
	 * Returns the WooPay_Tracker instance.
	 *
	 * @return \Automattic\WooCommerce\Internal\WooPayments\WooPayTracker
	 */
	private function get_wcpay_woopay_tracker_instance() {
		return WooPayments::woopay_tracker();
	}

	/**
	 * Returns the WC_Payments_Checkout instance.
	 *
	 * @return \Automattic\WooCommerce\Internal\WooPayments\Checkout
	 */
	private function get_wcpay_wc_payments_checkout_instance() {
		return WooPayments::get_wc_payments_checkout();
	}

	/**
	 * Returns the Database_Cache instance.
	 *
	 * @return \Automattic\WooCommerce\Internal\WooPayments\DatabaseCache
	 */
	private function get_wcpay_database_cache_instance() {
		return WooPayments::get_database_cache();
	}

	/**
	 * Returns the WC_Payments_Account instance.
	 *
	 * @return \Automattic\WooCommerce\Internal\WooPayments\Account
	 */
	private function get_wc_payments_account_instance() {
		return WooPayments::get_account_service();
	}

	/**
	 * Returns the WC_Payments_API_Client.
	 *
	 * @return \Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient
	 */
	private function get_wc_payments_api_client_instance() {
		return WooPayments::get_payments_api_client();
	}

	/**
	 * Returns the WC_Payments_Localization_Service.
	 *
	 * @return \Automattic\WooCommerce\Internal\WooPayments\LocalizationService
	 */
	private function get_wc_payments_localization_service_instance() {
		return WooPayments::get_localization_service();
	}

	/**
	 * Returns the WC_Payments_Action_Scheduler_Service.
	 *
	 * @return \Automattic\WooCommerce\Internal\WooPayments\ActionSchedulerService
	 */
	private function get_wc_payments_action_scheduler_service_instance() {
		return WooPayments::get_action_scheduler_service();
	}

	/**
	 * Returns the WC_Payments_Fraud_Service instance.
	 *
	 * @return \Automattic\WooCommerce\Internal\WooPayments\FraudService
	 */
	private function get_wc_payments_fraud_service_instance() {
		return WooPayments::get_fraud_service();
	}

	/**
	 * Returns the WC_Payments_Customer_Service instance.
	 *
	 * @return \Automattic\WooCommerce\Internal\WooPayments\CustomerService
	 */
	private function get_wc_payments_customer_service_instance() {
		return WooPayments::get_customer_service();
	}

	/**
	 * Returns the WC_Payments_Order_Service instance.
	 *
	 * @return \Automattic\WooCommerce\Internal\WooPayments\OrderService
	 */
	private function get_wc_payments_order_service_instance() {
		return WooPayments::get_order_service();
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Internal\\DependencyManagement\\DelegateContainer\\LegacyContainer', false ) || \class_alias( LegacyContainer::class, 'WCPay\\Internal\\DependencyManagement\\DelegateContainer\\LegacyContainer', false );
