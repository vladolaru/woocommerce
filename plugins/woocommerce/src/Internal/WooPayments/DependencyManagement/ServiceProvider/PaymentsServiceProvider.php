<?php
/**
 * Payments service provider file.
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\DependencyManagement\ServiceProvider;

use Automattic\WooCommerce\Utilities\PluginUtil;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\Core\Mode;
use Automattic\WooCommerce\Internal\WooPayments\DependencyManagement\AbstractServiceProvider;
use Automattic\WooCommerce\Internal\WooPayments\Proxy\HooksProxy;
use Automattic\WooCommerce\Internal\WooPayments\Proxy\LegacyProxy;
use Automattic\WooCommerce\Internal\WooPayments\Service\DisputeService;
use Automattic\WooCommerce\Internal\WooPayments\Service\DuplicatePaymentPreventionService;
use Automattic\WooCommerce\Internal\WooPayments\Service\ExampleService;
use Automattic\WooCommerce\Internal\WooPayments\Service\ExampleServiceWithDependencies;
use Automattic\WooCommerce\Internal\WooPayments\Service\FileService;
use Automattic\WooCommerce\Internal\WooPayments\Service\RefundService;
use Automattic\WooCommerce\Internal\WooPayments\Service\SessionService;

/**
 * WCPay payments service provider.
 */
class PaymentsServiceProvider extends AbstractServiceProvider {
	/**
	 * Contains all provided classes/aliases.
	 *
	 * @var string[]
	 */
	protected $provides = [
		ExampleService::class,
		ExampleServiceWithDependencies::class,
		DuplicatePaymentPreventionService::class,
		DisputeService::class,
		RefundService::class,
		FileService::class,
	];

	/**
	 * Registers all provided classes.
	 */
	public function register(): void {
		$container = $this->getContainer();

		$container->addShared( DuplicatePaymentPreventionService::class )
			->addArgument( SessionService::class )
			->addArgument( HooksProxy::class )
			->addArgument( LegacyProxy::class );

		$container->addShared( ExampleService::class );
		$container->addShared( ExampleServiceWithDependencies::class )
			->addArgument( ExampleService::class )
			->addArgument( Mode::class )
			->addArgument( PluginUtil::class );

		$container->addShared( RefundService::class );

		$container->addShared( DisputeService::class )
			->addArgument( ApiClient::class );

		$container->addShared( FileService::class )
			->addArgument( ApiClient::class );
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Internal\\DependencyManagement\\ServiceProvider\\PaymentsServiceProvider', false ) || \class_alias( PaymentsServiceProvider::class, 'WCPay\\Internal\\DependencyManagement\\ServiceProvider\\PaymentsServiceProvider', false );
