<?php
/**
 * These tests make assertions against class WC_Payments_Dependency_Service_Test.
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments;

use Automattic\WooCommerce\Internal\WooPayments\DependencyService;

/**
 * WC_Payments_Dependency_Service_Test class.
 */
class DependencyServiceTest extends WooPaymentsUnitTestCase {

	/**
	 * Sets up things all tests need.
	 */
	public function set_up() {
		parent::set_up();

		$this->dependency_service = new DependencyService();
	}

	public function test_get_invalid_dependencies() {

		// Create a partial mock, leaving out the method under test.
		$dependency_service = $this->getMockBuilder( DependencyService::class )
			->setConstructorArgs( [] )
			->setMethodsExcept( [ 'get_invalid_dependencies' ] )
			->getMock();

		// Mock the is_ functions.
		$dependency_service
			->expects( $this->once() )
			->method( 'is_woo_core_active' )
			->willReturn( false );
		$dependency_service
			->expects( $this->once() )
			->method( 'is_woo_core_version_compatible' )
			->willReturn( true );
		$dependency_service
			->expects( $this->once() )
			->method( 'is_wc_admin_enabled' )
			->willReturn( false );
		$dependency_service
			->expects( $this->once() )
			->method( 'is_wc_admin_version_compatible' )
			->willReturn( true );
		$dependency_service
			->expects( $this->once() )
			->method( 'is_wp_version_compatible' )
			->willReturn( false );

		// Call the unmocked method.
		$invalid_deps = $dependency_service->get_invalid_dependencies();

		// Perform assertions...
		$this->assertIsArray( $invalid_deps );
		$this->assertEquals( 3, count( $invalid_deps ) );
		$this->assertContains( DependencyService::WOOCORE_NOT_FOUND, $invalid_deps );
		$this->assertNotContains( DependencyService::WOOCORE_INCOMPATIBLE, $invalid_deps );
		$this->assertContains( DependencyService::WOOADMIN_NOT_FOUND, $invalid_deps );
		$this->assertNotContains( DependencyService::WOOADMIN_INCOMPATIBLE, $invalid_deps );
		$this->assertContains( DependencyService::WP_INCOMPATIBLE, $invalid_deps );
	}

	public function test_display_admin_notices() {

		// Create a partial mock, leaving out the method under test.
		$dependency_service = $this->getMockBuilder( DependencyService::class )
			->setConstructorArgs( [] )
			->setMethodsExcept( [ 'display_admin_notices' ] )
			->getMock();

		$dependency_service
			->expects( $this->once() )
			->method( 'get_invalid_dependencies' )
			->willReturn( [ DependencyService::WOOADMIN_NOT_FOUND, DependencyService::WP_INCOMPATIBLE ] );

		// Call the unmocked method.
		ob_start();
		$dependency_service->display_admin_notices();
		$result = ob_get_clean();

		// Perform assertions...
		$this->assertIsString( $result );
		$this->assertStringContainsStringIgnoringCase( 'WooPayments requires WooCommerce Admin to be enabled', $result );
	}

	public function test_display_admin_notices_assets_not_built() {
		// Create a partial mock, leaving out the method under test.
		$dependency_service = $this->getMockBuilder( DependencyService::class )
			->setConstructorArgs( [] )
			->setMethodsExcept( [ 'display_admin_notices' ] )
			->getMock();

		$dependency_service
			->expects( $this->once() )
			->method( 'are_assets_built' )
			->willReturn( false );

		// Call the unmocked method.
		ob_start();
		$dependency_service->display_admin_notices();
		$result = ob_get_clean();

		// Perform assertions...
		$this->assertIsString( $result );
		$this->assertStringContainsStringIgnoringCase( 'You have installed a development version of WooPayments which requires files to be built', $result );
	}
}
