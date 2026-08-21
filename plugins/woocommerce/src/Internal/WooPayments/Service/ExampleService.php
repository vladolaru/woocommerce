<?php
/**
 * Class ExampleService
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Service;

use Exception;
use Automattic\WooCommerce\Internal\WooPayments\Core\Mode;

/**
 * This is a service, which will be used for developing
 * DI-related functionality until there are better services
 * to test with.
 */
class ExampleService {
	/**
	 * Does something.
	 *
	 * @throws Exception Whenever Huell is not happy.
	 */
	public function do_something_with_exception() {
		throw new Exception( 'Huell is not happy.' );
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Internal\\Service\\ExampleService', false ) || \class_alias( ExampleService::class, 'WCPay\\Internal\\Service\\ExampleService', false );
