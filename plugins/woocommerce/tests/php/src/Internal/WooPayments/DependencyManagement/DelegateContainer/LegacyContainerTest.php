<?php
/**
 * Class LegacyContainerTest
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\DependencyManagement\DelegateContainer;

use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use Automattic\WooCommerce\Internal\WooPayments\Core\Mode;
use Automattic\WooCommerce\Internal\WooPayments\DatabaseCache;
use Automattic\WooCommerce\Internal\WooPayments\DependencyManagement\DelegateContainer\LegacyContainer;
use Automattic\WooCommerce\Internal\WooPayments\Vendor\League\Container\Exception\ContainerException;
use Automattic\WooCommerce\Internal\WooPayments\Tests\Internal\DependencyManagement\DelegateContainer\Container;

/**
 * Tests for the legacy container.
 */
class LegacyContainerTest extends WooPaymentsUnitTestCase {
	/**
	 * Holds the container, which will be tested.
	 *
	 * @var Container
	 */
	private $sut;

	/**
	 * Sets up the container.
	 */
	public function setUp(): void {
		parent::setUp();
		$this->sut = new LegacyContainer();
	}

	/**
	 * Returns all classes, which should be supported by LegacyContainer.
	 */
	public function available_classes_provider() {
		return [
			[ \Automattic\WooCommerce\Internal\WooPayments\Core\Mode::class ],
			[ \Automattic\WooCommerce\Internal\WooPayments\Gateway::class ],
			[ \Automattic\WooCommerce\Internal\WooPayments\WooPayTracker::class ],
			[ \Automattic\WooCommerce\Internal\WooPayments\Checkout::class ],
			[ \Automattic\WooCommerce\Internal\WooPayments\DatabaseCache::class ],
			[ \Automattic\WooCommerce\Internal\WooPayments\Account::class ],
			[ \Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient::class ],
			[ \Automattic\WooCommerce\Internal\WooPayments\LocalizationService::class ],
			[ \Automattic\WooCommerce\Internal\WooPayments\ActionSchedulerService::class ],
			[ \Automattic\WooCommerce\Internal\WooPayments\FraudService::class ],
			[ \Automattic\WooCommerce\Internal\WooPayments\CustomerService::class ],
			[ \Automattic\WooCommerce\Internal\WooPayments\OrderService::class ],
		];
	}

	/**
	 * Makes sure that the container indicates that it has a certain class,
	 * and that it returns an instance of that very class.
	 *
	 * @param string $class_name The name of the needed class.
	 * @dataProvider available_classes_provider
	 */
	public function test_retrieval( $class_name ) {
		$this->assertTrue( $this->sut->has( $class_name ) );
		$this->assertInstanceOf( $class_name, $this->sut->get( $class_name ) );
	}

	/**
	 * Ensure that an exception is thrown whenever a class has not been found.
	 */
	public function test_container_throws_exception_if_class_not_found() {
		$this->expectException( ContainerException::class );
		$this->sut->get( 'SomeRandomClassName' );
	}
}
