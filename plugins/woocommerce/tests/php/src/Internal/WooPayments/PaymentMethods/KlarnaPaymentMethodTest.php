<?php
/**
 * Class Klarna_Payment_Method_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\PaymentMethods;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\Constants\CountryCode;
use Automattic\WooCommerce\Internal\WooPayments\Constants\CurrencyCode;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use Automattic\WooCommerce\Internal\WooPayments\Account;
use Automattic\WooCommerce\Internal\WooPayments\TokenService;
use Automattic\WooCommerce\Internal\WooPayments\WooPayments;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\KlarnaDefinition;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\UpePaymentMethod;

/**
 * Klarna_Payment_Method unit tests
 */
class KlarnaPaymentMethodTest extends WooPaymentsUnitTestCase {

	/**
	 * Mock WC_Payments_Token_Service.
	 *
	 * @var TokenService|MockObject
	 */
	private $mock_token_service;

	/**
	 * Klarna Payment Method Mock
	 *
	 * @var UpePaymentMethod|MockObject
	 */
	private $mock_payment_method;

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

		$this->mock_payment_method = $this->getMockBuilder( UpePaymentMethod::class )
			->setConstructorArgs( [ $this->mock_token_service, KlarnaDefinition::class ] )
			->onlyMethods( [] )
			->getMock();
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
	public function test_get_countries(
		string $account_country,
		?string $site_currency,
		array $expected_result
	) {
		$this->mock_wcpay_account->method( 'get_cached_account_data' )->willReturn(
			[
				'country' => $account_country,
			]
		);

		if ( $site_currency ) {
			$this->currency_filter_callback = function () use ( $site_currency ) {
				return $site_currency;
			};
			add_filter( 'woocommerce_currency', $this->currency_filter_callback, PHP_INT_MAX );
		}

		$this->assertEqualsCanonicalizing( $expected_result, $this->mock_payment_method->get_countries() );
	}

	public function provider_test_get_countries() {
		return [
			'US account'                         => [
				'account_country' => CountryCode::UNITED_STATES,
				'site_currency'   => null,
				'expected_result' => [ CountryCode::UNITED_STATES ],
			],
			'UK account with GBP store currency' => [
				'account_country' => CountryCode::UNITED_KINGDOM,
				'site_currency'   => CurrencyCode::POUND_STERLING,
				'expected_result' => [ CountryCode::UNITED_KINGDOM ],
			],
			'UK account with EUR store currency' => [
				'account_country' => CountryCode::UNITED_KINGDOM,
				'site_currency'   => CurrencyCode::EURO,
				'expected_result' => [
					CountryCode::AUSTRIA,
					CountryCode::BELGIUM,
					CountryCode::FINLAND,
					CountryCode::GERMANY,
					CountryCode::IRELAND,
					CountryCode::ITALY,
					CountryCode::NETHERLANDS,
					CountryCode::SPAIN,
					CountryCode::FRANCE,
				],
			],
			'BE account with EUR store currency' => [
				'account_country' => CountryCode::BELGIUM,
				'site_currency'   => CurrencyCode::EURO,
				'expected_result' => [
					CountryCode::AUSTRIA,
					CountryCode::BELGIUM,
					CountryCode::FINLAND,
					CountryCode::GERMANY,
					CountryCode::IRELAND,
					CountryCode::ITALY,
					CountryCode::NETHERLANDS,
					CountryCode::SPAIN,
					CountryCode::FRANCE,
				],
			],
			'FR account with EUR store currency' => [
				'account_country' => CountryCode::FRANCE,
				'site_currency'   => CurrencyCode::EURO,
				'expected_result' => [
					CountryCode::AUSTRIA,
					CountryCode::BELGIUM,
					CountryCode::FINLAND,
					CountryCode::GERMANY,
					CountryCode::IRELAND,
					CountryCode::ITALY,
					CountryCode::NETHERLANDS,
					CountryCode::SPAIN,
					CountryCode::FRANCE,
				],
			],
		];
	}
}
