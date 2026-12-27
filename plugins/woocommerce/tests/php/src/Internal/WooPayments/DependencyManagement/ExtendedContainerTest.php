<?php
/**
 * Class ExtendedContainerTest
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\DependencyManagement;

use stdClass;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use Automattic\WooCommerce\Internal\WooPayments\DependencyManagement\ExtendedContainer;

/**
 * Internal extended container tests.
 *
 * The tests here make sure to cover all methods, which are
 * not used in order unit tests already.
 */
class ExtendedContainerTest extends WooPaymentsUnitTestCase {
	/**
	 * Holds the extended container, which will be tested.
	 *
	 * @var ExtendedContainer
	 */
	private $sut;

	/**
	 * Sets up the container.
	 */
	public function setUp(): void {
		parent::setUp();

		$this->sut = new ExtendedContainer();
	}

	/**
	 * Tests that there is nothing done whenever a replacement to reset has been not found.
	 */
	public function test_reset_replacement_does_nothing_if_replacement_not_found() {
		$replacement = new stdClass();
		$this->sut->add( 'SomeKnownClass', new stdClass() );
		$this->sut->replace( 'SomeKnownClass', $replacement );

		$this->sut->reset_replacement( 'SomeUnknownClass' );

		$this->assertSame( $replacement, $this->sut->get( 'SomeKnownClass' ) );
	}
}
