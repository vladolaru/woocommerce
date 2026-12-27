<?php
/**
 * Class UPE_Payment_Method_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\PaymentMethods;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\Constants\CountryCode;
use Automattic\WooCommerce\Internal\WooPayments\Constants\CurrencyCode;
use Automattic\WooCommerce\Tests\Internal\WooPayments\PaymentMethods\Configs\Mocks\MockPaymentMethodDefinition;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use Automattic\WooCommerce\Internal\WooPayments\Account;
use Automattic\WooCommerce\Internal\WooPayments\TokenService;
use Automattic\WooCommerce\Internal\WooPayments\WooPayments;
use Automattic\WooCommerce\Tests\Internal\WooPayments\Helpers\OrderHelper;
use WC_Subscriptions;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\UpePaymentMethod;

/**
 * UPE_Payment_Method unit tests
 */
class UpePaymentMethodTest extends WooPaymentsUnitTestCase {

	/**
	 * Mock site currency string
	 *
	 * @var string
	 */
	public static $mock_site_currency = '';

	/**
	 * Mock WC_Payments_Token_Service.
	 *
	 * @var TokenService|MockObject
	 */
	private $mock_token_service;

	/**
	 * Array of mock UPE payment methods.
	 *
	 * @var array<UpePaymentMethod|MockObject>
	 */
	private $mock_payment_methods;

	/**
	 * WC_Payments_Account mocked instance.
	 *
	 * @var Account|MockObject
	 */
	private $mock_wcpay_account;

	/**
	 * WC_Payments_Account original instance.
	 *
	 * @var Account
	 */
	private $original_account_service;

	/**
	 * Currency filter callback for removal in teardown.
	 *
	 * @var callable|null
	 */
	private $currency_filter_callback = null;

	/**
	 * Pre-test setup
	 */
	public function set_up() {
		parent::set_up();

		$this->mock_wcpay_account       = $this->createMock( Account::class );
		$this->original_account_service = WooPayments::get_account_service();
		WooPayments::set_account_service( $this->mock_wcpay_account );

		// Arrange: Mock WC_Payments_Token_Service so its methods aren't called directly.
		$this->mock_token_service = $this->getMockBuilder( 'Automattic\WooCommerce\Internal\WooPayments\TokenService' )
			->disableOriginalConstructor()
			->onlyMethods( [ 'add_payment_method_to_user' ] )
			->getMock();

		$payment_method_definitions = [
			\Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\AffirmDefinition::class,
			\Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\AfterpayDefinition::class,
			\Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\BancontactDefinition::class,
			\Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\BecsDefinition::class,
			\Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\CardDefinition::class,
			\Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\EpsDefinition::class,
			\Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\IdealDefinition::class,
			\Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\LinkDefinition::class,
			\Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\P24Definition::class,
			\Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\SepaDefinition::class,
			\Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\KlarnaDefinition::class,
		];

		foreach ( $payment_method_definitions as $definition_class ) {
			/** @var UpePaymentMethod|MockObject */
			$mock_payment_method = $this->getMockBuilder( UpePaymentMethod::class )
				->setConstructorArgs( [ $this->mock_token_service, $definition_class ] )
				->onlyMethods( [] )
				->getMock();
			$this->mock_payment_methods[ $mock_payment_method->get_id() ] = $mock_payment_method;
		}
	}

	/**
	 * Cleanup after tests.
	 *
	 * @return void
	 */
	public function tear_down() {
		parent::tear_down();
		wcpay_get_test_container()->reset_all_replacements();
		WooPayments::set_account_service( $this->original_account_service );
		if ( null !== $this->currency_filter_callback ) {
			remove_filter( 'woocommerce_currency', $this->currency_filter_callback, PHP_INT_MAX );
			$this->currency_filter_callback = null;
		}
	}

	/**
	 * @dataProvider provider_test_get_countries
	 */
	public function test_get_countries( string $payment_method_id, array $expected_result, ?string $account_country = null ) {
		$payment_method = $this->mock_payment_methods[ $payment_method_id ];

		if ( $account_country ) {
			$this->mock_wcpay_account->method( 'get_cached_account_data' )->willReturn(
				[
					'country' => $account_country,
				]
			);
		}

		$this->assertEquals( $expected_result, $payment_method->get_countries() );
	}

	public function test_klarna_get_countries_with_eu_country_and_eu_currency() {
		$this->currency_filter_callback = function () {
			return CurrencyCode::EURO;
		};
		add_filter( 'woocommerce_currency', $this->currency_filter_callback, PHP_INT_MAX );

		$payment_method = $this->mock_payment_methods['klarna'];

		$this->mock_wcpay_account->method( 'get_cached_account_data' )->willReturn(
			[
				'country' => 'DE',
			]
		);

		$this->assertEquals(
			[
				'AT',
				'BE',
				'FI',
				'FR',
				'DE',
				'IE',
				'IT',
				'NL',
				'ES',
			],
			$payment_method->get_countries()
		);
	}

	public function test_klarna_get_countries_with_eu_country_and_non_eu_currency() {
		$this->currency_filter_callback = function () {
			return CurrencyCode::AUSTRALIAN_DOLLAR;
		};
		add_filter( 'woocommerce_currency', $this->currency_filter_callback, PHP_INT_MAX );

		$payment_method = $this->mock_payment_methods['klarna'];

		$this->mock_wcpay_account->method( 'get_cached_account_data' )->willReturn(
			[
				'country' => 'IT',
			]
		);

		$this->assertEquals(
			[
				'NONE_SUPPORTED',
			],
			$payment_method->get_countries()
		);
	}

	public function provider_test_get_countries() {
		return [
			'Payment method without countries'             => [
				'payment_method_id' => 'card',
				'expected_result'   => [],
			],
			'Payment method supported in a single country' => [
				'payment_method_id' => 'bancontact',
				'expected_result'   => [ CountryCode::BELGIUM ],
			],
			'Payment method with domestic restrictions (US)' => [
				'payment_method_id' => 'affirm',
				'expected_result'   => [ CountryCode::UNITED_STATES ],
				'account_country'   => CountryCode::UNITED_STATES,
			],
			'Payment method with domestic restrictions (CA)' => [
				'payment_method_id' => 'affirm',
				'expected_result'   => [ CountryCode::CANADA ],
				'account_country'   => CountryCode::CANADA,
			],
		];
	}

	/**
	 * Test that non-reusable payment methods are enabled when manual renewals are accepted.
	 */
	public function test_is_enabled_at_checkout_allows_non_reusable_when_manual_renewals_accepted() {
		// Arrange: Mock a non-reusable payment method (iDEAL).
		$ideal_method = $this->getMockBuilder( UpePaymentMethod::class )
			->onlyMethods( [ 'is_reusable', 'is_subscription_item_in_cart' ] )
			->disableOriginalConstructor()
			->getMock();
		$ideal_method->method( 'is_reusable' )->willReturn( false );
		$ideal_method->method( 'is_subscription_item_in_cart' )->willReturn( true );

		// Enable manual renewals.
		WC_Subscriptions::set_wcs_is_manual_renewal_enabled(
			function () {
				return true;
			}
		);

		// Act.
		$result = $ideal_method->is_enabled_at_checkout( CountryCode::NETHERLANDS, true );

		// Assert.
		$this->assertTrue( $result, 'Non-reusable payment methods should be enabled when manual renewals are accepted' );

		// Cleanup.
		WC_Subscriptions::set_wcs_is_manual_renewal_enabled( null );
	}

	/**
	 * Test that non-reusable payment methods are disabled for subscription checkout when manual renewals are not accepted.
	 */
	public function test_is_enabled_at_checkout_disables_non_reusable_without_manual_renewals() {
		// Arrange: Mock a non-reusable payment method.
		$ideal_method = $this->getMockBuilder( UpePaymentMethod::class )
			->onlyMethods( [ 'is_reusable', 'is_subscription_item_in_cart' ] )
			->disableOriginalConstructor()
			->getMock();
		$ideal_method->method( 'is_reusable' )->willReturn( false );
		$ideal_method->method( 'is_subscription_item_in_cart' )->willReturn( true );

		// Disable manual renewals.
		WC_Subscriptions::set_wcs_is_manual_renewal_enabled(
			function () {
				return false;
			}
		);

		// Act.
		$result = $ideal_method->is_enabled_at_checkout( CountryCode::NETHERLANDS, true );

		// Assert.
		$this->assertFalse( $result, 'Non-reusable payment methods should be disabled for subscriptions when manual renewals are not accepted' );

		// Cleanup.
		WC_Subscriptions::set_wcs_is_manual_renewal_enabled( null );
	}

	public function test_is_enabled_at_checkout_does_not_ask_about_manual_renewals_outside_a_subscription_context() {
		$ideal_method = $this->getMockBuilder( UpePaymentMethod::class )
			->onlyMethods( [ 'is_reusable', 'is_subscription_item_in_cart' ] )
			->disableOriginalConstructor()
			->getMock();
		$ideal_method->method( 'is_subscription_item_in_cart' )->willReturn( false );
		$ideal_method->expects( $this->never() )->method( 'is_reusable' );

		$manual_renewal_checks = 0;
		WC_Subscriptions::set_wcs_is_manual_renewal_enabled(
			function () use ( &$manual_renewal_checks ) {
				++$manual_renewal_checks;
				return false;
			}
		);

		try {
			$result = $ideal_method->is_enabled_at_checkout( CountryCode::NETHERLANDS, true );
		} finally {
			WC_Subscriptions::set_wcs_is_manual_renewal_enabled( null );
		}

		$this->assertTrue( $result );
		$this->assertSame( 0, $manual_renewal_checks );
	}

	/**
	 * @dataProvider provider_is_enabled_at_checkout_on_renewal_order_pay
	 *
	 * @param string $order_key_mode Whether the request carries the order's 'valid' key or a 'wrong' one.
	 * @param bool   $expected       Whether the non-reusable method should be enabled.
	 */
	public function test_is_enabled_at_checkout_on_renewal_order_pay( string $order_key_mode, bool $expected ) {
		global $wp;

		$ideal_method = $this->getMockBuilder( UpePaymentMethod::class )
			->onlyMethods( [ 'is_reusable', 'is_subscription_item_in_cart' ] )
			->disableOriginalConstructor()
			->getMock();
		$ideal_method->method( 'is_reusable' )->willReturn( false );
		$ideal_method->method( 'is_subscription_item_in_cart' )->willReturn( false );

		WC_Subscriptions::set_wcs_is_manual_renewal_enabled(
			function () {
				return false;
			}
		);
		WC_Subscriptions::wcs_order_contains_renewal(
			function () {
				return true;
			}
		);

		$order = OrderHelper::create_order();
		set_query_var( 'order-pay', $order->get_id() );
		$wp->set_query_var( 'order-pay', $order->get_id() );
		$_GET['key'] = 'valid' === $order_key_mode ? $order->get_order_key() : 'wc_order_wrongkey';
		wp_set_current_user( $order->get_user_id() );

		$result = $ideal_method->is_enabled_at_checkout( CountryCode::NETHERLANDS, true );

		$this->assertSame( $expected, $result );
	}

	public function provider_is_enabled_at_checkout_on_renewal_order_pay(): array {
		return [
			'renewal order from its payment link' => [ 'valid', false ],
			'renewal order with a wrong key'      => [ 'wrong', true ],
		];
	}

	public function test_get_title_returns_dynamic_title_from_charge_details() {
		$payment_method = new UpePaymentMethod( $this->mock_token_service, MockPaymentMethodDefinition::class );

		$payment_details = [ 'dynamic_title' => 'Dynamic Mock Title' ];

		$this->assertSame( 'Dynamic Mock Title', $payment_method->get_title( 'US', $payment_details ) );
	}

	public function test_get_title_falls_back_to_default_when_charge_details_return_null() {
		$payment_method = new UpePaymentMethod( $this->mock_token_service, MockPaymentMethodDefinition::class );

		$payment_details = [ 'some_key' => 'some_value' ];

		$this->assertSame( 'Mock Method', $payment_method->get_title( 'US', $payment_details ) );
	}

	public function test_link_supports_usd_and_gbp() {
		$payment_method = $this->mock_payment_methods['link'];

		$this->assertSame(
			[ CurrencyCode::UNITED_STATES_DOLLAR, CurrencyCode::POUND_STERLING ],
			$payment_method->get_currencies()
		);
		$this->assertFalse( $payment_method->has_domestic_transactions_restrictions() );
	}

	/**
	 * @dataProvider provider_test_link_is_currency_valid
	 */
	public function test_link_is_currency_valid( string $order_currency, string $account_currency, bool $expected ) {
		$order = OrderHelper::create_order();
		$order->set_currency( $order_currency );
		$order->save();

		$this->assertSame( $expected, $this->mock_payment_methods['link']->is_currency_valid( $account_currency, $order->get_id() ) );
	}

	public function provider_test_link_is_currency_valid(): array {
		return [
			'USD in a US store' => [ CurrencyCode::UNITED_STATES_DOLLAR, CurrencyCode::UNITED_STATES_DOLLAR, true ],
			'GBP in a US store' => [ CurrencyCode::POUND_STERLING, CurrencyCode::UNITED_STATES_DOLLAR, true ],
			'GBP in a GB store' => [ CurrencyCode::POUND_STERLING, CurrencyCode::POUND_STERLING, true ],
			'USD in a GB store' => [ CurrencyCode::UNITED_STATES_DOLLAR, CurrencyCode::POUND_STERLING, true ],
			'EUR in a US store' => [ CurrencyCode::EURO, CurrencyCode::UNITED_STATES_DOLLAR, false ],
			'EUR in a GB store' => [ CurrencyCode::EURO, CurrencyCode::POUND_STERLING, false ],
		];
	}

	public function test_get_title_uses_default_when_no_payment_details() {
		$payment_method = new UpePaymentMethod( $this->mock_token_service, MockPaymentMethodDefinition::class );

		$this->assertSame( 'Mock Method', $payment_method->get_title( 'US' ) );
	}
}
