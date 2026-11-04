<?php
/**
 * Class WC_Payments_Invoice_Service_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Subscriptions;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\Constants\CurrencyCode;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\GetIntention;
use Automattic\WooCommerce\Internal\WooPayments\Exceptions\ApiException;
use Automattic\WooCommerce\Internal\WooPayments\OrderService;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\Subscriptions\InvoiceService;
use Automattic\WooCommerce\Tests\Internal\WooPayments\Helpers\IntentionHelper;
use Automattic\WooCommerce\Tests\Internal\WooPayments\Helpers\OrderHelper;
use Automattic\WooCommerce\Tests\Internal\WooPayments\Helpers\PhpunitUtils;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use WC_Order;
use WC_Subscription;
use WC_Subscriptions;

/**
 * WC_Payments_Invoice_Service_Test unit tests.
 */
class InvoiceServiceTest extends WooPaymentsUnitTestCase {

	const PENDING_INVOICE_ID_KEY             = '_wcpay_pending_invoice_id';
	const ORDER_INVOICE_ID_KEY               = '_wcpay_billing_invoice_id';
	const SUBSCRIPTION_ID_META_KEY           = '_wcpay_subscription_id';
	const SUBSCRIPTION_ITEM_ID_META_KEY      = '_wcpay_subscription_item_id';
	const SUBSCRIPTION_DISCOUNT_IDS_META_KEY = '_wcpay_subscription_discount_ids';

	/**
	 * Mock WC_Payments_API_Client.
	 *
	 * @var ApiClient&MockObject
	 */
	private $mock_api_client;

	/**
	 * Mock WC_Payments_Order_Service.
	 *
	 * @var OrderService&MockObject
	 */
	private $mock_order_service;

	/**
	 * Invoice Service under test.
	 * @var InvoiceService
	 */
	private $invoice_service;

	/**
	 * Pre-test setup
	 */
	public function set_up() {
		parent::set_up();

		$this->mock_api_client    = $this->createMock( ApiClient::class );
		$this->mock_order_service = $this->createMock( OrderService::class );
		$this->invoice_service    = new InvoiceService( $this->mock_api_client, $this->mock_order_service );
	}

	/**
	 * Tests for WC_Payments_Invoice_Service::mark_pending_invoice_for_subscription()
	 */
	public function test_mark_pending_invoice_for_subscription() {
		$mock_subscription = new WC_Subscription();
		$invoice_id        = 'in_123abc';

		$this->invoice_service->mark_pending_invoice_for_subscription( $mock_subscription, $invoice_id );
		$this->assertEquals( $invoice_id, $mock_subscription->get_meta( self::PENDING_INVOICE_ID_KEY, true ) );
	}

	/**
	 * Tests for WC_Payments_Invoice_Service::mark_pending_invoice_paid_for_subscription()
	 */
	public function test_mark_pending_invoice_paid_for_subscription() {
		$mock_subscription = new WC_Subscription();
		$mock_subscription->update_meta_data( self::PENDING_INVOICE_ID_KEY, 'in_123abc' );

		$this->invoice_service->mark_pending_invoice_paid_for_subscription( $mock_subscription );
		$this->assertEquals( '', $mock_subscription->get_meta( self::PENDING_INVOICE_ID_KEY, true ) );
	}

	/**
	 * Tests for WC_Payments_Invoice_Service::get_pending_invoice_id()
	 */
	public function test_get_pending_invoice_id() {
		$mock_subscription = new WC_Subscription();

		$this->assertEquals( '', $this->invoice_service->get_pending_invoice_id( $mock_subscription ) );

		$mock_subscription->update_meta_data( self::PENDING_INVOICE_ID_KEY, 'in_test123' );
		$this->assertEquals( 'in_test123', $this->invoice_service->get_pending_invoice_id( $mock_subscription ) );
	}

	/**
	 * Tests for WC_Payments_Invoice_Service::set_pending_invoice_id()
	 */
	public function test_set_pending_invoice_id() {
		$mock_subscription = new WC_Subscription();

		PhpunitUtils::call_method(
			$this->invoice_service,
			'set_pending_invoice_id',
			[ $mock_subscription, 'in_test_abc' ]
		);
		$this->assertEquals( 'in_test_abc', $mock_subscription->get_meta( self::PENDING_INVOICE_ID_KEY, true ) );
	}

	/**
	 * Tests for WC_Payments_Invoice_Service::get_order_invoice_id()
	 */
	public function test_get_order_invoice_id() {
		$mock_order = OrderHelper::create_order();

		$this->assertEquals( '', $this->invoice_service->get_order_invoice_id( $mock_order ) );

		$mock_order->update_meta_data( self::ORDER_INVOICE_ID_KEY, 'in_foo' );
		$this->assertEquals( 'in_foo', $this->invoice_service->get_order_invoice_id( $mock_order ) );
	}

	/**
	 * Tests for WC_Payments_Invoice_Service::does_invoice_payment_match_order_total()
	 *
	 * @dataProvider provider_does_invoice_payment_match_order_total
	 *
	 * @param float  $order_total      The order total.
	 * @param string $order_currency   The order currency.
	 * @param mixed  $amount_paid      The invoice's amount_paid.
	 * @param string $invoice_currency The invoice's currency.
	 * @param bool   $expected         Whether the invoice should match the order.
	 */
	public function test_does_invoice_payment_match_order_total( $order_total, $order_currency, $amount_paid, $invoice_currency, $expected ) {
		$order = $this->create_order_with_two_lines( $order_total, $order_currency );

		$this->assertSame( $expected, InvoiceService::does_invoice_payment_match_order_total( $order, $amount_paid, $invoice_currency ) );
	}

	/**
	 * Invoices compared with an order of two lines, in a store priced with two decimals.
	 *
	 * @return array
	 */
	public function provider_does_invoice_payment_match_order_total(): array {
		return [
			'exact match'                     => [ 50, 'USD', 5000, 'usd', true ],
			'a cent per line below'           => [ 50, 'USD', 4998, 'usd', true ],
			'a cent per line above'           => [ 50, 'USD', 5002, 'usd', true ],
			'beyond a cent per line below'    => [ 50, 'USD', 4997, 'usd', false ],
			'beyond a cent per line above'    => [ 50, 'USD', 5003, 'usd', false ],
			'zero-decimal currency'           => [ 50, 'JPY', 50, 'jpy', true ],
			'zero-decimal currency, in cents' => [ 50, 'JPY', 5000, 'jpy', false ],
			'different currency'              => [ 50, 'CAD', 5000, 'usd', false ],
			'missing currency'                => [ 50, 'USD', 5000, '', false ],
			// A free order is within the allowance of 0, so only the guard rejects a missing amount.
			'missing amount'                  => [ 0, 'USD', null, 'usd', false ],
			'non-numeric amount'              => [ 0, 'USD', 'free', 'usd', false ],
		];
	}

	/**
	 * Tests that does_invoice_payment_match_order_total() allows a whole forint per line in a store priced without decimals.
	 *
	 * @dataProvider provider_does_invoice_payment_match_order_total_without_decimals
	 *
	 * @param float $order_total The order total, in HUF.
	 * @param int   $amount_paid The invoice's amount_paid, in fillér.
	 * @param bool  $expected    Whether the invoice should match the order.
	 */
	public function test_does_invoice_payment_match_order_total_without_decimals( $order_total, $amount_paid, $expected ) {
		update_option( 'woocommerce_currency', CurrencyCode::HUNGARIAN_FORINT );
		update_option( 'woocommerce_price_num_decimals', 0 );
		$order = $this->create_order_with_two_lines( $order_total, CurrencyCode::HUNGARIAN_FORINT );

		$this->assertSame( $expected, InvoiceService::does_invoice_payment_match_order_total( $order, $amount_paid, 'huf' ) );
	}

	/**
	 * Stripe rounds each line to a fillér, while WooCommerce rounds the order total to a forint.
	 *
	 * @return array
	 */
	public function provider_does_invoice_payment_match_order_total_without_decimals(): array {
		return [
			'fractional forint above'        => [ 1000, 100040, true ],
			'fractional forint below'        => [ 1269, 126873, true ],
			'a forint per line'              => [ 1000, 100200, true ],
			'beyond a forint per line'       => [ 1000, 100201, false ],
			'beyond a forint per line below' => [ 1000, 99799, false ],
		];
	}

	/**
	 * Tests that does_invoice_payment_match_order_total() uses the decimals Multi-Currency prices a non-store currency in.
	 */
	public function test_does_invoice_payment_match_order_total_uses_multi_currency_decimals() {
		add_filter(
			'wcpay_huf_format',
			function ( $currency_format ) {
				$currency_format['num_decimals'] = 0;
				return $currency_format;
			}
		);
		$order = $this->create_order_with_two_lines( 1000, CurrencyCode::HUNGARIAN_FORINT );

		$this->assertTrue( InvoiceService::does_invoice_payment_match_order_total( $order, 100040, 'huf' ) );
	}

	/**
	 * Tests for WC_Payments_Invoice_Service::set_order_invoice_id()
	 */
	public function test_set_order_invoice_id() {
		$mock_order = OrderHelper::create_order();

		$this->invoice_service->set_order_invoice_id( $mock_order, 'in_bar' );
		$this->assertEquals( 'in_bar', $mock_order->get_meta( self::ORDER_INVOICE_ID_KEY, true ) );
	}

	/**
	 * Tests for WC_Payments_Invoice_Service::get_order_id_by_invoice_id()
	 */
	public function test_get_order_id_by_invoice_id() {
		$mock_order = OrderHelper::create_order();

		$mock_order->update_meta_data( self::ORDER_INVOICE_ID_KEY, 'in_invoice123' );
		$mock_order->save();

		$this->assertEquals( $mock_order->get_id(), $this->invoice_service->get_order_id_by_invoice_id( 'in_invoice123' ) );
		$this->assertEquals( 0, $this->invoice_service->get_order_id_by_invoice_id( 'invalid_invoice_id' ) );
	}

	/**
	 * Tests for WC_Payments_Invoice_Service::maybe_record_invoice_payment()
	 */
	public function test_maybe_record_invoice_payment() {
		$invoice_id        = 'in_foo123';
		$mock_order        = OrderHelper::create_order();
		$mock_subscription = new WC_Subscription();

		$mock_subscription->payment_tokens = [ uniqid( 'pm_' ) ];
		$mock_subscription->payment_method = 'woocommerce_payments';
		$mock_subscription->update_meta_data( self::SUBSCRIPTION_ID_META_KEY, 'sub_123abc' );
		$mock_subscription->save();

		// With the following calls to `maybe_record_first_invoice_payment()`, we only expect 2 calls (see Positive Cases) to result in an API call.
		$this->mock_api_client->expects( $this->exactly( 2 ) )
			->method( 'charge_invoice' )
			->with( $invoice_id, [ 'paid_out_of_band' => 'true' ] );

		$mock_subscription->update_meta_data( self::ORDER_INVOICE_ID_KEY, $invoice_id );
		$mock_subscription->save();

		// Positive Cases.
		// First Invoice.
		$this->mock_wcs_get_subscriptions_for_order( [ $mock_subscription ] );
		$this->invoice_service->maybe_record_invoice_payment( $mock_order->get_id() );
		// Manual Renewal.
		$mock_subscription->set_requires_manual_renewal( true );
		$this->invoice_service->maybe_record_invoice_payment( $mock_order->get_id() );
		$this->assertNotTrue( $mock_subscription->is_manual() );

		// Negative Cases.
		// Order contains invoice ID meta.
		$mock_order->update_meta_data( self::ORDER_INVOICE_ID_KEY, $invoice_id );
		$mock_order->save();
		$this->invoice_service->maybe_record_invoice_payment( $mock_order->get_id() );
		// Invalid order ID.
		$this->invoice_service->maybe_record_invoice_payment( 0 );
		// Order isn't related to a subscription.
		$this->mock_wcs_get_subscriptions_for_order( [] );
		$this->invoice_service->maybe_record_invoice_payment( $mock_order->get_id() );
	}

	/**
	 * Tests for WC_Payments_Invoice_Service::validate_invoice() with valid data.
	 */
	public function test_validate_invoice_with_valid_data() {
		$mock_order        = OrderHelper::create_order();
		$mock_subscription = new WC_Subscription();
		$mock_subscription->set_parent( $mock_order );
		$mock_subscription->update_meta_data( self::SUBSCRIPTION_ID_META_KEY, [ 'sub_test123' ] );
		$mock_subscription->update_meta_data( self::SUBSCRIPTION_DISCOUNT_IDS_META_KEY, [ 'di_test123' ] );

		foreach ( $mock_order->get_items( [ 'line_item', 'fee', 'shipping' ] ) as $item ) {
			$item->update_meta_data( self::SUBSCRIPTION_ITEM_ID_META_KEY, 'si_test123_' . $item->get_type() );
		}

		$mock_item_data = [
			[
				'subscription_item' => 'si_test123_line_item',
				'quantity'          => 4,
				'price'             =>
					[
						'unit_amount_decimal' => 1000,
						'currency'            => 'usd',
						'recurring'           =>
							[
								'interval'       => 'month',
								'interval_count' => 1,
							],
					],
			],
			[
				'subscription_item' => 'si_test123_shipping',
				'quantity'          => 1,
				'price'             =>
					[
						'unit_amount_decimal' => 1000,
						'currency'            => 'usd',
						'recurring'           =>
							[
								'interval'       => 'month',
								'interval_count' => 1,
							],
					],
			],
		];

		$mock_discount_data = [ 'di_test123' ];

		$this->mock_api_client
			->expects( $this->never() )
			->method( 'update_subscription_item' );

		$this->mock_api_client
			->expects( $this->never() )
			->method( 'update_subscription' );

		$invoice_service = $this->getMockBuilder( InvoiceService::class )
			->setConstructorArgs( [ $this->mock_api_client, $this->mock_order_service ] )
			->onlyMethods( [ 'get_recurring_items', 'get_wcpay_item_id' ] )
			->getMock();

		$subscription_items = [];
		foreach ( $mock_order->get_items( [ 'line_item', 'fee', 'shipping' ] ) as $item ) {
			$subscription_items[ $item->get_id() ] = $item;
		}

		$invoice_service
			->expects( $this->once() )
			->method( 'get_recurring_items' )
			->willReturn(
				[
					[
						'quantity'   => 4,
						'price_data' => [
							'unit_amount_decimal' => 1000,
							'currency'            => 'usd',
						],
						'metadata'   => [
							'wc_item_id' => key( $subscription_items ),
						],
					],
					[
						'quantity'   => 1,
						'price_data' => [
							'unit_amount_decimal' => 1000,
							'currency'            => 'usd',
						],
						'metadata'   => [
							'wc_item_id' => array_keys( $subscription_items )[1],
						],
					],
				]
			);

		$invoice_service
			->method( 'get_wcpay_item_id' )
			->willReturnCallback(
				function ( $item ) {
					return 'si_test123_' . $item->get_type();
				}
			);

		$invoice_service->validate_invoice( $mock_item_data, $mock_discount_data, $mock_subscription );
	}

	/**
	 * Tests for WC_Payments_Invoice_Service::validate_invoice() with invalid data.
	 */
	public function test_validate_invoice_with_invalid_data() {
		$mock_order        = OrderHelper::create_order();
		$mock_subscription = new WC_Subscription();
		$mock_subscription->set_parent( $mock_order );
		$mock_subscription->update_meta_data( self::SUBSCRIPTION_ID_META_KEY, 'sub_test123' );
		$mock_subscription->update_meta_data( self::SUBSCRIPTION_DISCOUNT_IDS_META_KEY, [ 'di_test123' ] );

		foreach ( $mock_order->get_items( [ 'line_item', 'fee', 'shipping' ] ) as $item ) {
			$item->update_meta_data( self::SUBSCRIPTION_ITEM_ID_META_KEY, 'si_test123_' . $item->get_type() );
		}

		$mock_item_data = [
			[
				'subscription_item' => 'si_test123_line_item',
				'quantity'          => 1,
				'price'             =>
					[
						'unit_amount_decimal' => 1000,
						'currency'            => 'usd',
						'recurring'           =>
							[
								'interval'       => 'month',
								'interval_count' => 1,
							],
					],
			],
			[
				'subscription_item' => 'si_test123_shipping',
				'quantity'          => 1,
				'price'             =>
					[
						'unit_amount_decimal' => 1000,
						'currency'            => 'usd',
						'recurring'           =>
							[
								'interval'       => 'month',
								'interval_count' => 1,
							],
					],
			],
		];

		$mock_discount_data = [ 'di_test456' ];

		$this->mock_api_client
			->expects( $this->once() )
			->method( 'update_subscription_item' )
			->with(
				'si_test123_line_item',
				[
					'quantity' => 4,
				]
			);

		$this->mock_api_client
			->expects( $this->once() )
			->method( 'update_subscription' )
			->with(
				'sub_test123',
				[
					'discounts' => [],
				]
			)
			->willReturn(
				[ 'discounts' => [] ]
			);

		// Create a partial mock of the invoice service.
		$invoice_service = $this->getMockBuilder( InvoiceService::class )
			->setConstructorArgs( [ $this->mock_api_client, $this->mock_order_service ] )
			->onlyMethods( [ 'get_recurring_items', 'get_wcpay_item_id' ] )
			->getMock();

		// Create a map of subscription items.
		$subscription_items = [];
		foreach ( $mock_order->get_items( [ 'line_item', 'fee', 'shipping' ] ) as $item ) {
			$subscription_items[ $item->get_id() ] = $item;
		}

		// Mock get_recurring_items to return data that will trigger a quantity mismatch (4 instead of 1).
		$invoice_service
			->expects( $this->once() )
			->method( 'get_recurring_items' )
			->willReturn(
				[
					[
						'quantity'   => 4, // Different quantity than in mock_item_data (1).
						'price_data' => [
							'unit_amount_decimal' => 1000,
							'currency'            => 'usd',
						],
						'metadata'   => [
							'wc_item_id' => key( $subscription_items ), // First item ID (line_item).
						],
					],
					[
						'quantity'   => 1,
						'price_data' => [
							'unit_amount_decimal' => 1000,
							'currency'            => 'usd',
						],
						'metadata'   => [
							'wc_item_id' => array_keys( $subscription_items )[1], // Second item ID.
						],
					],
				]
			);

		// Mock get_wcpay_item_id to return the correct ID based on item type.
		$invoice_service
			->expects( $this->exactly( 2 ) )
			->method( 'get_wcpay_item_id' )
			->willReturnCallback(
				function ( $item ) {
					return 'si_test123_' . $item->get_type();
				}
			);

		$invoice_service->validate_invoice( $mock_item_data, $mock_discount_data, $mock_subscription );
		$this->assertSame( [], $mock_subscription->get_meta( self::SUBSCRIPTION_DISCOUNT_IDS_META_KEY, true ) );
	}

	/**
	 * Tests WC_Payments_Invoice_Service::get_and_attach_intent_info_to_order() with a valid Intention object.
	 */
	public function test_get_and_attach_intent_info_to_order() {
		$mock_order = OrderHelper::create_order();
		$intent_id  = 'pi_paymentIntentID';

		$intent = IntentionHelper::create_intention();

		$request = $this->mock_wcpay_request( GetIntention::class, 1, $intent_id );

		$request->expects( $this->once() )
			->method( 'format_response' )
			->willReturn( $intent );

		$this->mock_order_service
			->expects( $this->once() )
			->method( 'attach_intent_info_to_order' )
			->willReturn( null );

		$this->invoice_service->get_and_attach_intent_info_to_order( $mock_order, $intent_id );
	}

	/**
	 * Tests WC_Payments_Invoice_Service::get_and_attach_intent_info_to_order() with a thrown exception when retrieving the PaymentIntent.
	 */
	public function test_get_and_attach_intent_info_to_order_with_exception() {
		$mock_order = OrderHelper::create_order();
		$intent_id  = 'pi_paymentIntentID';

		$request = $this->mock_wcpay_request( GetIntention::class, 1, $intent_id );

		$request->expects( $this->once() )
			->method( 'format_response' )
			->will( $this->throwException( new ApiException( 'whoops', 'mock_error', 403 ) ) );

		$this->mock_order_service
			->expects( $this->never() )
			->method( 'attach_intent_info_to_order' )
			->willReturn( null );

		$this->invoice_service->get_and_attach_intent_info_to_order( $mock_order, $intent_id );
	}

	/**
	 * Mocks the wcs_order_contains_subscription function return.
	 *
	 * @param bool $value The value to return to wcs_order_contains_subscription() calls.
	 */
	private function mock_wcs_get_subscriptions_for_order( $value ) {
		WC_Subscriptions::set_wcs_get_subscriptions_for_order(
			function ( $_unused_order ) use ( $value ) {
				return $value;
			}
		);
	}

	/**
	 * Creates an order with a product line and a shipping line.
	 *
	 * @param float  $total    The order total.
	 * @param string $currency The order currency.
	 *
	 * @return WC_Order
	 */
	private function create_order_with_two_lines( $total, string $currency ): WC_Order {
		$order = OrderHelper::create_order( 1, $total );
		$order->set_currency( $currency );
		$order->save();

		return $order;
	}
}
