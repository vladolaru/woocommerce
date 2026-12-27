<?php
/**
 * GenericServiceProvider class.
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\DependencyManagement\ServiceProvider;

use Automattic\WooCommerce\Internal\WooPayments\Gateway;
use Automattic\WooCommerce\Internal\WooPayments\Account;
use Automattic\WooCommerce\Internal\WooPayments\ActionSchedulerService;
use Automattic\WooCommerce\Internal\WooPayments\Core\Mode;
use Automattic\WooCommerce\Internal\WooPayments\DependencyManagement\AbstractServiceProvider;
use Automattic\WooCommerce\Internal\WooPayments\Logging\Logger;
use Automattic\WooCommerce\Internal\WooPayments\Logging\LoggerContext;
use Automattic\WooCommerce\Internal\WooPayments\Proxy\HooksProxy;
use Automattic\WooCommerce\Internal\WooPayments\Proxy\LegacyProxy;
use Automattic\WooCommerce\Internal\WooPayments\Service\AdminRedirectService;
use Automattic\WooCommerce\Internal\WooPayments\Service\DisputeReadinessService;
use Automattic\WooCommerce\Internal\WooPayments\Service\KlarnaAutoEnablementService;
use Automattic\WooCommerce\Internal\WooPayments\Service\Level3Service;
use Automattic\WooCommerce\Internal\WooPayments\Service\OrderService;
use Automattic\WooCommerce\Internal\WooPayments\Service\PaymentMethodCapabilityRequestService;
use Automattic\WooCommerce\Internal\WooPayments\Service\SessionService;
use Automattic\WooCommerce\Internal\WooPayments\Service\SettingsScreenService;
use Automattic\WooCommerce\Internal\WooPayments\Service\StripeBillingOrderPaymentGuardService;
use Automattic\WooCommerce\Internal\WooPayments\Service\SubscriptionProductGuardService;
use Automattic\WooCommerce\Internal\WooPayments\PluginManagement\TranslationsLoader;

/**
 * WCPay payments generic service provider.
 */
class GenericServiceProvider extends AbstractServiceProvider {
	/**
	 * Contains all provided classes/aliases.
	 *
	 * @var string[]
	 */
	protected $provides = [
		Logger::class,
		LoggerContext::class,
		OrderService::class,
		Level3Service::class,
		DisputeReadinessService::class,
		PaymentMethodCapabilityRequestService::class,
		AdminRedirectService::class,
		SessionService::class,
		TranslationsLoader::class,
		KlarnaAutoEnablementService::class,
		SettingsScreenService::class,
		StripeBillingOrderPaymentGuardService::class,
		SubscriptionProductGuardService::class,
	];

	/**
	 * Registers all provided classes.
	 */
	public function register(): void {

		$container = $this->getContainer();

		$container->add( 'wc_get_logger', 'wc_get_logger' );
		$container->addShared( Logger::class )
			->addArgument( 'wc_get_logger' )
			->addArgument( Mode::class );

		$container->addShared( LoggerContext::class );

		$container->addShared( SettingsScreenService::class );

		$container->addShared( OrderService::class )
			->addArgument( LegacyProxy::class )
			->addArgument( HooksProxy::class );

		$container->addShared( Level3Service::class )
			->addArgument( OrderService::class )
			->addArgument( Account::class )
			->addArgument( LegacyProxy::class );

		$container->addShared( DisputeReadinessService::class )
			->addArgument( Account::class );

		$container->addShared( PaymentMethodCapabilityRequestService::class )
			->addArgument( Gateway::class )
			->addArgument( Account::class )
			->addArgument( ActionSchedulerService::class )
			->addArgument( Logger::class );

		$container->addShared( AdminRedirectService::class )
			->addArgument( LegacyProxy::class )
			->addArgument( HooksProxy::class );

		$container->addShared( SessionService::class )
			->addArgument( LegacyProxy::class );

		$container->addShared( TranslationsLoader::class )
			->addArgument( Logger::class )
			->addArgument( HooksProxy::class );

		$container->addShared( KlarnaAutoEnablementService::class )
			->addArgument( PaymentMethodCapabilityRequestService::class )
			->addArgument( Gateway::class )
			->addArgument( Account::class )
			->addArgument( Mode::class )
			->addArgument( LegacyProxy::class )
			->addArgument( Logger::class );

		$container->addShared( StripeBillingOrderPaymentGuardService::class )
			->addArgument( LegacyProxy::class );

		$container->addShared( SubscriptionProductGuardService::class )
			->addArgument( LegacyProxy::class );
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Internal\\DependencyManagement\\ServiceProvider\\GenericServiceProvider', false ) || \class_alias( GenericServiceProvider::class, 'WCPay\\Internal\\DependencyManagement\\ServiceProvider\\GenericServiceProvider', false );
