<?php
/**
 * Class WooPay_Scheduler_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\WooPay;

use Automattic\WooCommerce\Internal\WooPayments\Constants\CountryCode;
use Automattic\WooCommerce\Internal\WooPayments\WooPay\WooPayScheduler;
use Automattic\WooCommerce\Internal\WooPayments\WooPay\WooPayUtilities;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use WC_Unit_Test_Case;

/**
 * WooPay_Scheduler_Test unit tests.
 */
class WooPaySchedulerTest extends WC_Unit_Test_Case {

	/**
	 * Mocked WC_Payments_API_Client.
	 * @var ApiClient
	 */
	private $mock_api;

	/**
	 * WooPay_Scheduler instance.
	 * @var WooPayScheduler
	 */
	private $scheduler;

	public function set_up() {
		parent::set_up();

		$this->mock_api = $this->createMock( ApiClient::class );

		$this->scheduler = new WooPayScheduler( $this->mock_api );
	}

	/**
	 * Checks if the warning will show up when and incompatible extension is active.
	 */
	public function test_disable_woopay_when_incompatible_extension_active() {

		$incompatible_extensions = [
			'test-extension',
			'test-extension-2',
		];

		$this->mock_api_response( $incompatible_extensions );

		$active_plugins_mock = function () {
			return [ 'test-extension/test-extension.php' ];
		};

		add_filter( 'pre_option_active_plugins', $active_plugins_mock, 10, 3 );

		delete_option( WooPayScheduler::INVALID_EXTENSIONS_FOUND_OPTION_NAME );

		$this->scheduler->update_compatibility_and_maybe_show_incompatibility_warning();

		$this->assertTrue( get_option( WooPayScheduler::INVALID_EXTENSIONS_FOUND_OPTION_NAME, null ) );

		remove_filter( 'pre_option_active_plugins', $active_plugins_mock );
	}

	/**
	 * Checks if the warning will not show up when and no incompatible extension are active.
	 */
	public function test_disable_woopay_when_no_incompatible_extension_active() {

		$incompatible_extensions = [
			'test-extension',
			'test-extension-2',
		];

		$this->mock_api_response( $incompatible_extensions );

		$active_plugins_mock = function () {
			return [ 'test-extension/test-extension-3.php' ];
		};

		update_option( WooPayScheduler::INVALID_EXTENSIONS_FOUND_OPTION_NAME, true );

		add_filter( 'pre_option_active_plugins', $active_plugins_mock, 10, 3 );

		$this->scheduler->update_compatibility_and_maybe_show_incompatibility_warning();

		$this->assertNull( get_option( WooPayScheduler::INVALID_EXTENSIONS_FOUND_OPTION_NAME, null ) );

		remove_filter( 'pre_option_active_plugins', $active_plugins_mock );
	}

	/**
	 * Checks if the warning will show up after activating an incompatible extension.
	 */
	public function test_show_warning_when_incompatible_extension_is_enabled() {
		update_option( WooPayScheduler::INCOMPATIBLE_EXTENSIONS_LIST_OPTION_NAME, [ 'test-extension' ] );
		delete_option( WooPayScheduler::INVALID_EXTENSIONS_FOUND_OPTION_NAME );

		$this->scheduler->show_warning_when_incompatible_extension_is_enabled( 'test-extension/test-extension.php' );

		$this->assertTrue( get_option( WooPayScheduler::INVALID_EXTENSIONS_FOUND_OPTION_NAME, null ) );
	}

	/**
	 * Checks if the warning will not show up after activating a compatible extension.
	 */
	public function test_will_not_show_warning_when_compatible_extension_is_enabled() {
		update_option( WooPayScheduler::INCOMPATIBLE_EXTENSIONS_LIST_OPTION_NAME, [ 'test-extension' ] );
		delete_option( WooPayScheduler::INVALID_EXTENSIONS_FOUND_OPTION_NAME );

		$this->scheduler->show_warning_when_incompatible_extension_is_enabled( 'test-extension/test-extension-2.php' );

		$this->assertNull( get_option( WooPayScheduler::INVALID_EXTENSIONS_FOUND_OPTION_NAME, null ) );
	}

	/**
	 * Checks if the warning will not show up after deactivating the last incompatible extension.
	 */
	public function test_will_stop_showing_warning_when_incompatible_extension_is_removed() {
		update_option( WooPayScheduler::INCOMPATIBLE_EXTENSIONS_LIST_OPTION_NAME, [ 'test-extension' ] );

		$active_plugins_mock = function () {
			return [
				'test-extension/test-extension-3.php',
				'test-extension/test-extension.php',
			];
		};
		add_filter( 'pre_option_active_plugins', $active_plugins_mock, 10, 3 );

		update_option( WooPayScheduler::INVALID_EXTENSIONS_FOUND_OPTION_NAME, true );

		$this->scheduler->hide_warning_when_incompatible_extension_is_disabled( 'test-extension/test-extension.php' );

		$this->assertNull( get_option( WooPayScheduler::INVALID_EXTENSIONS_FOUND_OPTION_NAME, null ) );

		remove_filter( 'pre_option_active_plugins', $active_plugins_mock );
	}

	/**
	 * Checks if the warning will still show up after deactivating only one incompatible extension.
	 */
	public function test_will_keep_showing_warning_when_only_one_incompatible_extension_is_removed() {
		update_option(
			WooPayScheduler::INCOMPATIBLE_EXTENSIONS_LIST_OPTION_NAME,
			[
				'test-extension',
				'test-extension-3',
			]
		);

		$active_plugins_mock = function () {
			return [
				'test-extension/test-extension-3.php',
				'test-extension/test-extension.php',
			];
		};
		add_filter( 'pre_option_active_plugins', $active_plugins_mock, 10, 3 );

		update_option( WooPayScheduler::INVALID_EXTENSIONS_FOUND_OPTION_NAME, true );

		$this->scheduler->hide_warning_when_incompatible_extension_is_disabled( 'test-extension/test-extension.php' );

		$this->assertTrue( get_option( WooPayScheduler::INVALID_EXTENSIONS_FOUND_OPTION_NAME, null ) );

		remove_filter( 'pre_option_active_plugins', $active_plugins_mock );
	}

	/**
	 * Will check if the incompatible extension is found.
	 */
	public function test_contains_invalid_extension() {
		$active_plugins_mock = [
			'test-extension/test-extension-3.php',
			'test-extension/test-extension.php',
		];

		$incompatible_extensions = [
			'test-extension-3',
			'test-extension-2',
		];

		$extensions_in_list = $this->scheduler->get_extensions_in_list( $active_plugins_mock, $incompatible_extensions );

		$this->assertEquals( $extensions_in_list, [ 'test-extension-3' ] );
	}

	/**
	 * Will check if no incompatible extension is found.
	 */
	public function test_does_not_contains_invalid_extension() {
		$active_plugins_mock = [
			'test-extension/test-extension-3.php',
			'test-extension/test-extension.php',
		];

		$incompatible_extensions = [ 'test-extension-2' ];

		$extensions_in_list = $this->scheduler->get_extensions_in_list( $active_plugins_mock, $incompatible_extensions );
		$this->assertEquals( $extensions_in_list, [] );
	}

	/**
	 * Checks if the adapted extensions and available countries options are updating.
	 */
	public function test_update_adapted_extensions_and_available_countries_list() {

		$adapted_extensions  = [
			'test-extension',
			'test-extension-2',
		];
		$available_countries = [ CountryCode::UNITED_STATES, CountryCode::BRAZIL ];

		$this->mock_api_response( [], $adapted_extensions, $available_countries );

		$active_plugins_mock = function () {
			return [ 'test-extension/test-extension.php' ];
		};

		add_filter( 'pre_option_active_plugins', $active_plugins_mock, 10, 3 );

		delete_option( WooPayScheduler::ADAPTED_EXTENSIONS_LIST_OPTION_NAME );
		delete_option( WooPayUtilities::AVAILABLE_COUNTRIES_OPTION_NAME );
		delete_option( WooPayScheduler::ENABLED_ADAPTED_EXTENSIONS_OPTION_NAME );

		$this->scheduler->update_compatibility_and_maybe_show_incompatibility_warning();

		$this->assertEquals( get_option( WooPayScheduler::ADAPTED_EXTENSIONS_LIST_OPTION_NAME ), $adapted_extensions );
		$this->assertEquals( get_option( WooPayUtilities::AVAILABLE_COUNTRIES_OPTION_NAME ), '["US","BR"]' );
		$this->assertEquals( get_option( WooPayScheduler::ENABLED_ADAPTED_EXTENSIONS_OPTION_NAME, [] ), [ 'test-extension' ] );

		remove_filter( 'pre_option_active_plugins', $active_plugins_mock );
	}

	/**
	 * Mocks the return of WC_Payments_API_Client::get_woopay_compatibility.
	 *
	 * @param array $incompatible_extensions
	 */
	private function mock_api_response( $incompatible_extensions, $adapted_extensions = [], $available_countries = [] ) {
		$this->mock_api->method( 'get_woopay_compatibility' )->willReturn(
			[
				'incompatible_extensions' => $incompatible_extensions,
				'adapted_extensions'      => $adapted_extensions,
				'available_countries'     => $available_countries,
			]
		);
	}
}
