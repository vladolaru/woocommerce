<?php
/**
 * Proxies service provider file.
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\DependencyManagement\ServiceProvider;

use Automattic\WooCommerce\Internal\WooPayments\DependencyManagement\AbstractServiceProvider;
use Automattic\WooCommerce\Internal\WooPayments\Proxy\HooksProxy;
use Automattic\WooCommerce\Internal\WooPayments\Proxy\LegacyProxy;

/**
 * WCPay proxies service provider.
 */
class ProxiesServiceProvider extends AbstractServiceProvider {
	/**
	 * Contains all provided classes/aliases.
	 *
	 * @var string[]
	 */
	protected $provides = [
		LegacyProxy::class,
		HooksProxy::class,
	];

	/**
	 * Registers all provided classes.
	 */
	public function register(): void {
		$container = $this->getContainer();

		$container->addShared( LegacyProxy::class );
		$container->addShared( HooksProxy::class );
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Internal\\DependencyManagement\\ServiceProvider\\ProxiesServiceProvider', false ) || \class_alias( ProxiesServiceProvider::class, 'WCPay\\Internal\\DependencyManagement\\ServiceProvider\\ProxiesServiceProvider', false );
