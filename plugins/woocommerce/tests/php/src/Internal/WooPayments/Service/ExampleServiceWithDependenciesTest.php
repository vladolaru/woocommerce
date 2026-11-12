<?php
/**
 * Class ExampleServiceWithDependenciesTest
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Service;

use Automattic\WooCommerce\Utilities\PluginUtil;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use Automattic\WooCommerce\Internal\WooPayments\Core\Mode;
use Automattic\WooCommerce\Internal\WooPayments\Service\ExampleService;
use Automattic\WooCommerce\Internal\WooPayments\Service\ExampleServiceWithDependencies;

/**
 * Tests for the example service, to increase test coverage.
 */
class ExampleServiceWithDependenciesTest extends WooPaymentsUnitTestCase {
	/**
	 * Service under test.
	 *
	 * @var ExampleServiceWithDependencies
	 */
	private $sut;

	public function setUp(): void {
		parent::setUp();

		// Reset the mode.
		\Automattic\WooCommerce\Internal\WooPayments\WooPayments::mode()->live();

		// Loading through the container to increase coverage.
		$this->sut = wcpay_get_container()->get( ExampleServiceWithDependencies::class );
	}

	/**
	 * Tests the mode method of the service.
	 */
	public function test_the_mode_method() {
		$this->assertFalse( $this->sut->is_in_test_mode() );
	}

	/**
	 * Tests the exception method of the service.
	 */
	public function test_the_exception_method() {
		$this->assertFalse( $this->sut->handle_exception() );
	}

	/**
	 * Tests the exception method when nothing throws.
	 */
	public function test_the_exception_method_without_an_exception() {
		$sut = new ExampleServiceWithDependencies(
			$this->createMock( ExampleService::class ),
			$this->createMock( Mode::class ),
			$this->createMock( PluginUtil::class )
		);

		$this->assertNull( $sut->handle_exception() );
	}
}
