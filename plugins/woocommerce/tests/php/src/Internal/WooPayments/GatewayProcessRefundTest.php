<?php
/**
 * Class WC_Payment_Gateway_WCPay_Process_Refund_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments;

use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\GetIntention;
use Automattic\WooCommerce\Internal\WooPayments\Constants\CurrencyCode;
use Automattic\WooCommerce\Internal\WooPayments\Constants\OrderStatus;
use Automattic\WooCommerce\Internal\WooPayments\Constants\IntentStatus;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\ListChargeRefunds;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\RefundCharge;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Response;
use Automattic\WooCommerce\Internal\WooPayments\DuplicatePaymentPreventionService;
use Automattic\WooCommerce\Internal\WooPayments\DuplicatesDetectionService;
use Automattic\WooCommerce\Internal\WooPayments\Exceptions\ApiException;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\UpePaymentMethod;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\CardDefinition;
use Automattic\WooCommerce\Internal\WooPayments\SessionRateLimiter;
use Automattic\WooCommerce\Internal\WooPayments\Account;
use Automattic\WooCommerce\Internal\WooPayments\ActionSchedulerService;
use Automattic\WooCommerce\Internal\WooPayments\CustomerService;
use Automattic\WooCommerce\Internal\WooPayments\FraudService;
use Automattic\WooCommerce\Internal\WooPayments\Gateway;
use Automattic\WooCommerce\Internal\WooPayments\LocalizationService;
use Automattic\WooCommerce\Internal\WooPayments\OrderService;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\TokenService;
use Automattic\WooCommerce\Internal\WooPayments\Utils;
use Automattic\WooCommerce\Tests\Internal\WooPayments\Helpers\IntentionHelper;
use Automattic\WooCommerce\Tests\Internal\WooPayments\Helpers\OrderHelper;
use Exception;
use PHPUnit_Framework_MockObject_MockObject;
use WP_Error;

// Need to use WC_Mock_Data_Store.
require_once __DIR__ . '/Helpers/MockWcDataStore.php';

/**
 * WC_Payment_Gateway_WCPay::process_refund unit tests.
 */
class GatewayProcessRefundTest extends WooPaymentsUnitTestCase {
	/**
	 * System under test.
	 *
	 * @var Gateway
	 */
	private $wcpay_gateway;

	/**
	 * Mock WC_Payments_API_Client.
	 *
	 * @var ApiClient|PHPUnit_Framework_MockObject_MockObject
	 */
	private $mock_api_client;

	/**
	 * Mock WC_Payments_Account.
	 *
	 * @var Account|PHPUnit_Framework_MockObject_MockObject
	 */
	private $mock_wcpay_account;

	/**
	 * Mock WC_Payments_Customer_Service.
	 *
	 * @var CustomerService|PHPUnit_Framework_MockObject_MockObject
	 */
	private $mock_customer_service;

	/**
	 * Mock WC_Payments_Token_Service.
	 *
	 * @var TokenService|PHPUnit_Framework_MockObject_MockObject
	 */
	private $mock_token_service;

	/**
	 * Mock WC_Payments_Action_Scheduler_Service.
	 *
	 * @var ActionSchedulerService|PHPUnit_Framework_MockObject_MockObject
	 */
	private $mock_action_scheduler_service;

	/**
	 * Mock Session_Rate_Limiter.
	 *
	 * @var SessionRateLimiter|PHPUnit_Framework_MockObject_MockObject
	 */
	private $mock_rate_limiter;

	/**
	 * Mock WC_Payments_Order_Service.
	 *
	 * @var OrderService|PHPUnit_Framework_MockObject_MockObject
	 */
	private $mock_order_service;

	public function set_up() {
		parent::set_up();

		$this->mock_api_client               = $this->createMock( ApiClient::class );
		$this->mock_wcpay_account            = $this->createMock( Account::class );
		$this->mock_customer_service         = $this->createMock( CustomerService::class );
		$this->mock_token_service            = $this->createMock( TokenService::class );
		$this->mock_action_scheduler_service = $this->createMock( ActionSchedulerService::class );
		$this->mock_rate_limiter             = $this->createMock( SessionRateLimiter::class );
		$this->mock_order_service            = $this->getMockBuilder( OrderService::class )->disableOriginalConstructor()->onlyMethods( [ 'get_charge_id_for_order', 'get_payment_method_id_for_order', 'get_intent_id_for_order', 'get_intention_status_for_order', 'get_wcpay_refund_status_for_order', 'get_wcpay_intent_currency_for_order', 'handle_insufficient_balance_for_refund' ] )->getMock();
		$mock_dpps                           = $this->createMock( DuplicatePaymentPreventionService::class );
		$mock_payment_method                 = $this->createMock( UpePaymentMethod::class );

		$this->wcpay_gateway = new Gateway(
			$this->mock_api_client,
			$this->mock_wcpay_account,
			$this->mock_customer_service,
			$this->mock_token_service,
			$this->mock_action_scheduler_service,
			$mock_payment_method,
			[ 'card' => $mock_payment_method ],
			$this->mock_order_service,
			$mock_dpps,
			$this->createMock( LocalizationService::class ),
			$this->createMock( FraudService::class ),
			$this->createMock( DuplicatesDetectionService::class ),
			$this->mock_rate_limiter
		);
	}

	public function test_process_refund() {
		$intent_id = 'pi_xxxxxxxxxxxxx';
		$charge_id = 'ch_yyyyyyyyyyyyy';

		$order = OrderHelper::create_order();
		$order->update_meta_data( '_intent_id', $intent_id );
		$order->update_meta_data( '_charge_id', $charge_id );
		$order->save();

		wc_create_refund(
			[
				'amount'   => 19.99,
				'order_id' => $order->get_id(),
			]
		);

		$response = new Response(
			[
				'id'                       => 're_123456789',
				'object'                   => 'refund',
				'amount'                   => $amount = 19.99,
				'balance_transaction'      => 'txn_987654321',
				'charge'                   => 'ch_121212121212',
				'created'                  => 1610123467,
				'payment_intent'           => 'pi_1234567890',
				'reason'                   => null,
				'receipt_number'           => null,
				'source_transfer_reversal' => null,
				'status'                   => IntentStatus::SUCCEEDED,
				'transfer_reversal'        => null,
				'currency'                 => 'usd',
			]
		);
		$request  = $this->mock_wcpay_request( RefundCharge::class );

		$request->expects( $this->once() )
			->method( 'set_charge' )
			->with( $charge_id );

		$request->expects( $this->once() )
			->method( 'set_amount' )
			->with( Utils::prepare_amount( $amount ) );

		$request->expects( $this->once() )
			->method( 'format_response' )
			->willReturn( $response );

		$this->mock_order_service
			->method( 'get_charge_id_for_order' )
			->willReturn( $charge_id );

		$result = $this->wcpay_gateway->process_refund( $order->get_id(), $amount );

		$this->assertTrue( $result );
	}

	public function test_process_refund_should_work_without_payment_method_id_meta() {

		$charge_id = 'ch_yyyyyyyyy';
		$order     = OrderHelper::create_order();
		$order->update_meta_data( '_charge_id', 'ch_yyyyyyyyy' );
		$order->save();
		$amount = 5000;

		wc_create_refund(
			[
				'order_id' => $order->get_id(),
				'amount'   => $amount / 100,
			]
		);

		// Arrange: Mock Stripe's call with an empty payment method ID.
		$this->mock_api_client->method( 'get_payment_method' )->with( '' )->willThrowException( new Exception( 'Missing required parameter: type.' ) );
		$response = new Response(
			[
				'id'       => 're_123456789',
				'amount'   => $amount,
				'currency' => 'usd',
				'status'   => 'succeeded',
			]
		);
		$request  = $this->mock_wcpay_request( RefundCharge::class );
		$request->expects( $this->once() )
			->method( 'set_charge' )
			->with( $charge_id );

		$request->expects( $this->once() )
			->method( 'set_amount' )
			->with( $amount );

		$request->expects( $this->once() )
			->method( 'format_response' )
			->willReturn( $response );

		$this->mock_order_service
			->method( 'get_charge_id_for_order' )
			->willReturn( $charge_id );

		$result = $this->wcpay_gateway->process_refund( $order->get_id(), $order->get_total() );

		$this->assertTrue( $result );
	}

	/**
	 * Test saving WCPay refund id to WC Refund meta and WC Order Note.
	 */
	public function test_process_refund_save_wcpay_refund_id_to_refund_meta_and_order_note() {
		$intent_id = 'pi_xxxxxxxxxxxxx';
		$charge_id = 'ch_yyyyyyyyyyyyy';
		$amount    = 19.99;

		$order = OrderHelper::create_order();
		$order->update_meta_data( '_intent_id', $intent_id );
		$order->update_meta_data( '_charge_id', $charge_id );
		$order->save();

		wc_create_refund(
			[
				'order_id' => $order->get_id(),
				'amount'   => $amount,
			]
		);

		$response = new Response(
			[
				'id'                       => 're_123456789',
				'object'                   => 'refund',
				'amount'                   => $amount,
				'balance_transaction'      => 'txn_987654321',
				'charge'                   => 'ch_121212121212',
				'created'                  => 1610123467,
				'payment_intent'           => 'pi_1234567890',
				'reason'                   => null,
				'receipt_number'           => null,
				'source_transfer_reversal' => null,
				'status'                   => IntentStatus::SUCCEEDED,
				'transfer_reversal'        => null,
				'currency'                 => 'usd',
			]
		);
		$request  = $this->mock_wcpay_request( RefundCharge::class );
		$request->expects( $this->once() )
			->method( 'set_charge' )
			->with( $charge_id );

		$request->expects( $this->once() )
			->method( 'set_amount' )
			->with( Utils::prepare_amount( $amount ) );

		$request->expects( $this->once() )
			->method( 'format_response' )
			->willReturn( $response );

		$this->mock_order_service
			->method( 'get_charge_id_for_order' )
			->willReturn( $charge_id );

		$result = $this->wcpay_gateway->process_refund( $order->get_id(), 19.99 );

		$notes             = wc_get_order_notes(
			[
				'order_id' => $order->get_id(),
				'limit'    => 1,
			]
		);
		$latest_wcpay_note = $notes[0];

		$this->assertTrue( $result );
		$this->assertStringContainsString( 'successfully processed', $latest_wcpay_note->content );
		$this->assertStringContainsString( WC_Payments_Multi_Currency()->get_backend_formatted_wc_price( 19.99, [ 'currency' => 'USD' ] ), $latest_wcpay_note->content );
		$this->assertStringContainsString( 're_123456789', $latest_wcpay_note->content );
	}

	public function test_process_refund_non_usd() {
		$intent_id = 'pi_xxxxxxxxxxxxx';
		$charge_id = 'ch_yyyyyyyyyyyyy';
		$amount    = 19.99;
		$currency  = 'eur';

		$order = OrderHelper::create_order();
		$order->update_meta_data( '_intent_id', $intent_id );
		$order->update_meta_data( '_charge_id', $charge_id );
		$order->save();

		// Update the order currency.
		update_post_meta( $order->get_id(), '_order_currency', strtoupper( $currency ) );

		wc_create_refund(
			[
				'amount'   => 19.99,
				'order_id' => $order->get_id(),
			]
		);

		$response = new Response(
			[
				'id'                       => 're_123456789',
				'object'                   => 'refund',
				'amount'                   => $amount,
				'balance_transaction'      => 'txn_987654321',
				'charge'                   => 'ch_121212121212',
				'created'                  => 1610123467,
				'payment_intent'           => 'pi_1234567890',
				'reason'                   => null,
				'receipt_number'           => null,
				'source_transfer_reversal' => null,
				'status'                   => IntentStatus::SUCCEEDED,
				'transfer_reversal'        => null,
				'currency'                 => $currency,
			]
		);
		$request  = $this->mock_wcpay_request( RefundCharge::class );
		$request->expects( $this->once() )
			->method( 'set_charge' )
			->with( $charge_id );

		$request->expects( $this->once() )
			->method( 'set_amount' )
			->with( Utils::prepare_amount( $amount, $currency ) );

		$request->expects( $this->once() )
			->method( 'format_response' )
			->willReturn( $response );

		$this->mock_order_service
			->method( 'get_charge_id_for_order' )
			->willReturn( $charge_id );

		$result = $this->wcpay_gateway->process_refund( $order->get_id(), 19.99 );

		$notes             = wc_get_order_notes(
			[
				'order_id' => $order->get_id(),
				'limit'    => 1,
			]
		);
		$latest_wcpay_note = $notes[0];

		$this->assertTrue( $result );
		$this->assertStringContainsString( 'successfully processed', $latest_wcpay_note->content );
		$this->assertStringContainsString( WC_Payments_Multi_Currency()->get_backend_formatted_wc_price( 19.99, [ 'currency' => strtoupper( $currency ) ] ), $latest_wcpay_note->content );
	}

	public function test_process_refund_with_reason_non_usd() {
		$intent_id = 'pi_xxxxxxxxxxxxx';
		$charge_id = 'ch_yyyyyyyyyyyyy';
		$amount    = 19.99;
		$currency  = 'eur';
		$reason    = 'some reason';

		$order = OrderHelper::create_order();
		$order->update_meta_data( '_intent_id', $intent_id );
		$order->update_meta_data( '_charge_id', $charge_id );
		$order->save();
		update_post_meta( $order->get_id(), '_order_currency', strtoupper( $currency ) );

		wc_create_refund(
			[
				'amount'   => $amount,
				'order_id' => $order->get_id(),
				'reason'   => $reason,
			]
		);

		$response = new Response(
			[
				'id'                       => 're_123456789',
				'object'                   => 'refund',
				'amount'                   => $amount,
				'balance_transaction'      => 'txn_987654321',
				'charge'                   => 'ch_121212121212',
				'created'                  => 1610123467,
				'payment_intent'           => 'pi_1234567890',
				'reason'                   => null,
				'receipt_number'           => null,
				'source_transfer_reversal' => null,
				'status'                   => IntentStatus::SUCCEEDED,
				'transfer_reversal'        => null,
				'currency'                 => $currency,
			]
		);
		$request  = $this->mock_wcpay_request( RefundCharge::class );
		$request->expects( $this->once() )
			->method( 'set_amount' )
			->with( Utils::prepare_amount( $amount, $currency ) );

		$request->expects( $this->once() )
			->method( 'set_charge' )
			->with( $charge_id );

		$request->expects( $this->once() )
			->method( 'set_full_reason' )
			->with( $reason );

		$request->expects( $this->once() )
			->method( 'format_response' )
			->willReturn( $response );

		$this->mock_order_service
			->method( 'get_charge_id_for_order' )
			->willReturn( $charge_id );

		$result = $this->wcpay_gateway->process_refund( $order->get_id(), $amount, $reason );

		$notes             = wc_get_order_notes(
			[
				'order_id' => $order->get_id(),
				'limit'    => 1,
			]
		);
		$latest_wcpay_note = $notes[0];

		$this->assertStringContainsString( 'successfully processed', $latest_wcpay_note->content );
		$this->assertStringContainsString( 'some reason', $latest_wcpay_note->content );
		$this->assertStringContainsString( WC_Payments_Multi_Currency()->get_backend_formatted_wc_price( 19.99, [ 'currency' => strtoupper( $currency ) ] ), $latest_wcpay_note->content );
		$this->assertTrue( $result );
	}

	public function test_process_refund_interac_present() {
		$intent_id         = 'pi_xxxxxxxxxxxxx';
		$charge_id         = 'ch_yyyyyyyyyyyyy';
		$payment_method_id = 'pm_zzzzzzzzzzzzz';
		$amount            = 19.99;
		$currency          = CurrencyCode::EURO;

		$order = OrderHelper::create_order( null, 30 );
		$order->update_meta_data( '_intent_id', $intent_id );
		$order->update_meta_data( '_charge_id', $charge_id );
		$order->update_meta_data( '_payment_method_id', $payment_method_id );
		$order->update_meta_data( Utils::ORDER_INTENT_CURRENCY_META_KEY, $currency );
		$order->save();

		update_post_meta( $order->get_id(), '_order_currency', $currency );

		wc_create_refund(
			[
				'amount'   => $amount,
				'order_id' => $order->get_id(),
			]
		);

		$this->mock_order_service
			->method( 'get_payment_method_id_for_order' )
			->willReturn( $payment_method_id );

		$this->mock_order_service
			->method( 'get_charge_id_for_order' )
			->willReturn( $charge_id );

		$this->mock_api_client
			->expects( $this->once() )
			->method( 'get_payment_method' )
			->with( $payment_method_id )
			->willReturn(
				[
					'id'     => $payment_method_id,
					'object' => 'payment_method',
					'type'   => 'interac_present',
				]
			);

		$list_request = $this->mock_wcpay_request( ListChargeRefunds::class );
		$list_request->expects( $this->once() )
			->method( 'set_charge' )
			->with( $charge_id );

		$list_request->expects( $this->once() )
			->method( 'format_response' )
			->willReturn(
				new Response(
					[
						'data' => [
							[
								'id'                       => 're_123456789',
								'object'                   => 'refund',
								'amount'                   => 1999,
								'balance_transaction'      => 'txn_987654321',
								'charge'                   => 'ch_121212121212',
								'created'                  => 1610123467,
								'payment_intent'           => 'pi_1234567890',
								'reason'                   => null,
								'receipt_number'           => null,
								'source_transfer_reversal' => null,
								'status'                   => IntentStatus::SUCCEEDED,
								'transfer_reversal'        => null,
								'currency'                 => 'eur',
							],
						],
					]
				)
			);

		$this->mock_wcpay_request( RefundCharge::class, 0 );

		$result = $this->wcpay_gateway->process_refund( $order->get_id(), $amount );

		$notes             = wc_get_order_notes(
			[
				'order_id' => $order->get_id(),
				'limit'    => 1,
			]
		);
		$latest_wcpay_note = $notes[0];

		$this->assertTrue( $result );
		$this->assertStringContainsString( 'successfully processed', $latest_wcpay_note->content );
		$this->assertStringContainsString( WC_Payments_Multi_Currency()->get_backend_formatted_wc_price( $amount, [ 'currency' => $currency ] ), $latest_wcpay_note->content );
	}

	public function test_process_refund_interac_present_without_payment_method_id_meta() {
		$intent_id = 'pi_mock';
		$charge_id = 'ch_mock';
		$amount    = 50;

		$order = OrderHelper::create_order();
		$order->update_meta_data( '_intent_id', $intent_id );
		$order->update_meta_data( '_charge_id', $charge_id );
		$order->save();

		wc_create_refund(
			[
				'amount'   => $amount,
				'order_id' => $order->get_id(),
			]
		);

		$this->mock_order_service
			->method( 'get_intent_id_for_order' )
			->willReturn( $intent_id );

		$this->mock_order_service
			->method( 'get_charge_id_for_order' )
			->willReturn( $charge_id );

			// Arrange: Mock Stripe's call with an empty payment method ID.
			$this->mock_api_client->method( 'get_payment_method' )->with( '' )->willThrowException( new Exception( 'Missing required parameter: type.' ) );

			$request = $this->mock_wcpay_request( GetIntention::class, 1, $intent_id );
			$request->expects( $this->once() )
				->method( 'format_response' )
				->willReturn(
					IntentionHelper::create_intention( [ 'charge' => [ 'payment_method_details' => [ 'type' => 'interac_present' ] ] ] )
				);

		$list_request = $this->mock_wcpay_request( ListChargeRefunds::class );
		$list_request->expects( $this->once() )
			->method( 'set_charge' )
			->with( $charge_id );
		$list_request->expects( $this->once() )
			->method( 'format_response' )
			->willReturn(
				[
					'data' => [
						[
							'id'                       => 're_123456789',
							'object'                   => 'refund',
							'amount'                   => $amount * 100,
							'balance_transaction'      => 'txn_987654321',
							'charge'                   => 'ch_121212121212',
							'created'                  => 1610123467,
							'payment_intent'           => 'pi_1234567890',
							'reason'                   => null,
							'receipt_number'           => null,
							'source_transfer_reversal' => null,
							'status'                   => IntentStatus::SUCCEEDED,
							'transfer_reversal'        => null,
							'currency'                 => 'usd',
						],
					],
				]
			);

		$this->mock_wcpay_request( RefundCharge::class, 0 );

		$result = $this->wcpay_gateway->process_refund( $order->get_id(), $order->get_total() );

		$notes             = wc_get_order_notes(
			[
				'order_id' => $order->get_id(),
				'limit'    => 1,
			]
		);
		$latest_wcpay_note = $notes[0];

		$this->assertTrue( $result );
		$this->assertStringContainsString( 'successfully processed', $latest_wcpay_note->content );
		$this->assertStringContainsString( WC_Payments_Multi_Currency()->get_backend_formatted_wc_price( $amount, [ 'currency' => 'USD' ] ), $latest_wcpay_note->content );
	}

	public function test_process_refund_interac_present_without_app_refund() {
		$intent_id         = 'pi_xxxxxxxxxxxxx';
		$charge_id         = 'ch_yyyyyyyyyyyyy';
		$payment_method_id = 'pm_zzzzzzzzzzzzz';

		$order = OrderHelper::create_order( null, 30 );
		$order->update_meta_data( '_intent_id', $intent_id );
		$order->update_meta_data( '_charge_id', $charge_id );
		$order->update_meta_data( '_payment_method_id', $payment_method_id );
		$order->update_meta_data( Utils::ORDER_INTENT_CURRENCY_META_KEY, CurrencyCode::EURO );
		$order->save();

		$this->mock_order_service
			->method( 'get_intent_id_for_order' )
			->willReturn( $intent_id );

		$this->mock_order_service
			->method( 'get_payment_method_id_for_order' )
			->willReturn( $payment_method_id );

		$this->mock_order_service
			->method( 'get_charge_id_for_order' )
			->willReturn( $charge_id );

		$this->mock_api_client
			->expects( $this->once() )
			->method( 'get_payment_method' )
			->with( $payment_method_id )
			->willReturn(
				[
					'id'     => $payment_method_id,
					'object' => 'payment_method',
					'type'   => 'interac_present',
				]
			);

		$list_request = $this->mock_wcpay_request( ListChargeRefunds::class );
		$list_request->expects( $this->once() )
			->method( 'set_charge' )
			->with( $charge_id );
		$list_request->expects( $this->once() )
			->method( 'format_response' )
			->willReturn(
				[
					'data' => [],
				]
			);

		$this->mock_wcpay_request( RefundCharge::class, 0 );

		$result = $this->wcpay_gateway->process_refund( $order->get_id(), 19.99 );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wcpay_edit_order_refund_not_possible', $result->get_error_code() );
	}

	public function test_process_refund_interac_present_with_unsuccessful_app_refund() {
		$intent_id         = 'pi_xxxxxxxxxxxxx';
		$charge_id         = 'ch_yyyyyyyyyyyyy';
		$payment_method_id = 'pm_zzzzzzzzzzzzz';

		$order = OrderHelper::create_order( null, 30 );
		$order->update_meta_data( '_intent_id', $intent_id );
		$order->update_meta_data( '_charge_id', $charge_id );
		$order->update_meta_data( '_payment_method_id', $payment_method_id );
		$order->update_meta_data( Utils::ORDER_INTENT_CURRENCY_META_KEY, CurrencyCode::EURO );
		$order->save();

		$this->mock_order_service
			->method( 'get_intent_id_for_order' )
			->willReturn( $intent_id );

		$this->mock_order_service
			->method( 'get_payment_method_id_for_order' )
			->willReturn( $payment_method_id );

		$this->mock_order_service
			->method( 'get_charge_id_for_order' )
			->willReturn( $charge_id );

		$this->mock_api_client
			->expects( $this->once() )
			->method( 'get_payment_method' )
			->with( $payment_method_id )
			->willReturn(
				[
					'id'     => $payment_method_id,
					'object' => 'payment_method',
					'type'   => 'interac_present',
				]
			);

		$list_request = $this->mock_wcpay_request( ListChargeRefunds::class );
		$list_request->expects( $this->once() )
			->method( 'set_charge' )
			->with( $charge_id );
		$list_request->expects( $this->once() )
			->method( 'format_response' )
			->willReturn(
				[
					'data' => [
						[
							'id'                       => 're_123456789',
							'object'                   => 'refund',
							'amount'                   => 1999,
							'balance_transaction'      => 'txn_987654321',
							'charge'                   => 'ch_121212121212',
							'created'                  => 1610123467,
							'payment_intent'           => 'pi_1234567890',
							'reason'                   => null,
							'receipt_number'           => null,
							'source_transfer_reversal' => null,
							'status'                   => 'failed',
							'transfer_reversal'        => null,
							'currency'                 => 'eur',
						],
					],
				]
			);

		$this->mock_wcpay_request( RefundCharge::class, 0 );

		$result = $this->wcpay_gateway->process_refund( $order->get_id(), 19.99 );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wcpay_edit_order_refund_not_possible', $result->get_error_code() );
	}

	public function test_process_refund_card_present() {
		$intent_id         = 'pi_xxxxxxxxxxxxx';
		$charge_id         = 'ch_yyyyyyyyyyyyy';
		$payment_method_id = 'pm_zzzzzzzzzzzzz';
		$amount            = 19.99;
		$currency          = 'eur';

		$order = OrderHelper::create_order();
		$order->update_meta_data( '_intent_id', $intent_id );
		$order->update_meta_data( '_charge_id', $charge_id );
		$order->update_meta_data( '_payment_method_id', $payment_method_id );
		$order->save();

		update_post_meta( $order->get_id(), '_order_currency', strtoupper( $currency ) );

		wc_create_refund(
			[
				'amount'   => $amount,
				'order_id' => $order->get_id(),
			]
		);

		$this->mock_order_service
			->method( 'get_intent_id_for_order' )
			->willReturn( $intent_id );

		$this->mock_order_service
			->method( 'get_charge_id_for_order' )
			->willReturn( $charge_id );

		$this->mock_order_service
			->method( 'get_payment_method_id_for_order' )
			->willReturn( $payment_method_id );

		$this->mock_api_client
			->expects( $this->once() )
			->method( 'get_payment_method' )
			->with( $payment_method_id )
			->willReturn(
				[
					'id'     => $payment_method_id,
					'object' => 'payment_method',
					'type'   => 'card_present',
				]
			);

		$response = new Response(
			[
				'id'                       => 're_123456789',
				'object'                   => 'refund',
				'amount'                   => $amount,
				'balance_transaction'      => 'txn_987654321',
				'charge'                   => 'ch_121212121212',
				'created'                  => 1610123467,
				'payment_intent'           => 'pi_1234567890',
				'reason'                   => null,
				'receipt_number'           => null,
				'source_transfer_reversal' => null,
				'status'                   => IntentStatus::SUCCEEDED,
				'transfer_reversal'        => null,
				'currency'                 => $currency,
			]
		);
		$request  = $this->mock_wcpay_request( RefundCharge::class );
		$request->expects( $this->once() )
			->method( 'set_charge' )
			->with( $charge_id );
		$request->expects( $this->once() )
			->method( 'set_amount' )
			->with( Utils::prepare_amount( $amount, $currency ) );

		$request->expects( $this->once() )
			->method( 'format_response' )
			->willReturn( $response );

		$result = $this->wcpay_gateway->process_refund( $order->get_id(), $amount );

		$notes             = wc_get_order_notes(
			[
				'order_id' => $order->get_id(),
				'limit'    => 1,
			]
		);
		$latest_wcpay_note = $notes[0];

		$this->assertTrue( $result );
		$this->assertStringContainsString( 'successfully processed', $latest_wcpay_note->content );
		$this->assertStringContainsString( WC_Payments_Multi_Currency()->get_backend_formatted_wc_price( $amount, [ 'currency' => strtoupper( $currency ) ] ), $latest_wcpay_note->content );
	}

	public function test_process_refund_on_uncaptured_payment() {
		$intent_id = 'pi_xxxxxxxxxxxxx';
		$charge_id = 'ch_yyyyyyyyyyyyy';

		$order = OrderHelper::create_order();
		$order->update_meta_data( '_intent_id', $intent_id );
		$order->update_meta_data( '_charge_id', $charge_id );
		$order->update_meta_data( '_intention_status', IntentStatus::REQUIRES_CAPTURE );
		$order->update_status( OrderStatus::ON_HOLD );
		$order->save();

		$this->mock_order_service
			->method( 'get_intent_id_for_order' )
			->willReturn( $intent_id );

		$this->mock_order_service
			->method( 'get_intention_status_for_order' )
			->willReturn( 'requires_capture' );

		$this->mock_order_service
			->method( 'get_charge_id_for_order' )
			->willReturn( $charge_id );

		$order_id = $order->get_id();

		$result = $this->wcpay_gateway->process_refund( $order_id, 19.99 );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertEquals( 'uncaptured-payment', $result->get_error_code() );
	}

	public function test_process_refund_on_zero_amount() {
		$intent_id = 'pi_xxxxxxxxxxxxx';
		$charge_id = 'ch_yyyyyyyyyyyyy';

		$order = OrderHelper::create_order();
		$order->update_meta_data( '_intent_id', $intent_id );
		$order->update_meta_data( '_charge_id', $charge_id );
		$order->save();

		$order_id = $order->get_id();

		$result = $this->wcpay_gateway->process_refund( $order_id, 0 );
		$this->assertSame( true, $result );
	}

	public function test_process_refund_on_invalid_amount() {
		$intent_id = 'pi_xxxxxxxxxxxxx';
		$charge_id = 'ch_yyyyyyyyyyyyy';

		$order = OrderHelper::create_order();
		$order->update_meta_data( '_intent_id', $intent_id );
		$order->update_meta_data( '_charge_id', $charge_id );
		$order->save();

		$order_id = $order->get_id();

		$result = $this->wcpay_gateway->process_refund( $order_id, - 5 );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertEquals( 'invalid-amount', $result->get_error_code() );

		$result = $this->wcpay_gateway->process_refund( $order_id, $order->get_total() + 1 );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertEquals( 'invalid-amount', $result->get_error_code() );
	}

	public function test_process_refund_success_does_not_set_refund_failed_meta() {
		$intent_id = 'pi_xxxxxxxxxxxxx';
		$charge_id = 'ch_yyyyyyyyyyyyy';

		$order = OrderHelper::create_order();
		$order->update_meta_data( '_intent_id', $intent_id );
		$order->update_meta_data( '_charge_id', $charge_id );
		$order->save();

		wc_create_refund(
			[
				'amount'   => 19.99,
				'order_id' => $order->get_id(),
			]
		);

		$response = new Response(
			[
				'id'                       => 're_123456789',
				'object'                   => 'refund',
				'amount'                   => $amount = 19.99,
				'balance_transaction'      => 'txn_987654321',
				'charge'                   => 'ch_121212121212',
				'created'                  => 1610123467,
				'payment_intent'           => 'pi_1234567890',
				'reason'                   => null,
				'receipt_number'           => null,
				'source_transfer_reversal' => null,
				'status'                   => IntentStatus::SUCCEEDED,
				'transfer_reversal'        => null,
				'currency'                 => 'usd',
			]
		);
		$request  = $this->mock_wcpay_request( RefundCharge::class );
		$request->expects( $this->once() )
			->method( 'set_charge' )
			->with( $charge_id );
		$request->expects( $this->once() )
			->method( 'set_amount' )
			->with( Utils::prepare_amount( $amount ) );

		$request->expects( $this->once() )
			->method( 'format_response' )
			->willReturn( $response );

		$this->mock_order_service
			->method( 'get_charge_id_for_order' )
			->willReturn( $charge_id );

		$this->wcpay_gateway->process_refund( $order->get_id(), $amount );

		// Reload the order information to get the new meta.
		$order = wc_get_order( $order->get_id() );
		$this->assertFalse( $this->wcpay_gateway->has_refund_failed( $order ) );
	}

	public function test_process_refund_failure_sets_refund_failed_meta() {
		$intent_id = 'pi_xxxxxxxxxxxxx';
		$charge_id = 'ch_yyyyyyyyyyyyy';

		$order = OrderHelper::create_order();
		$order->update_meta_data( '_intent_id', $intent_id );
		$order->update_meta_data( '_charge_id', $charge_id );
		$order->update_status( OrderStatus::PROCESSING );
		$order->save();

		$order_id = $order->get_id();

		$request = $this->mock_wcpay_request( RefundCharge::class );

		$request->expects( $this->once() )
			->method( 'set_charge' )
			->with( $charge_id );

		$request->expects( $this->once() )
			->method( 'format_response' )
			->willThrowException( new \Exception( 'Test message' ) );

		$this->mock_order_service
			->method( 'get_charge_id_for_order' )
			->willReturn( $charge_id );

		$this->mock_order_service
			->method( 'get_wcpay_refund_status_for_order' )
			->willReturn( 'failed' );

		$this->wcpay_gateway->process_refund( $order_id, 19.99 );

		// Reload the order information to get the new meta.
		$order = wc_get_order( $order_id );
		$this->assertTrue( $this->wcpay_gateway->has_refund_failed( $order ) );
	}

	public function test_process_refund_on_api_error() {
		$intent_id = 'pi_xxxxxxxxxxxxx';
		$charge_id = 'ch_yyyyyyyyyyyyy';

		$order = OrderHelper::create_order();
		$order->update_meta_data( '_intent_id', $intent_id );
		$order->update_meta_data( '_charge_id', $charge_id );
		$order->update_status( OrderStatus::PROCESSING );
		$order->save();

		$request = $this->mock_wcpay_request( GetIntention::class, 1, $intent_id );

		$request->expects( $this->once() )
			->method( 'format_response' )
			->willReturn( IntentionHelper::create_intention() );

		$this->mock_order_service
			->method( 'get_intent_id_for_order' )
			->willReturn( $intent_id );

		$this->mock_order_service
			->method( 'get_charge_id_for_order' )
			->willReturn( $charge_id );

		$order_id = $order->get_id();

		$request = $this->mock_wcpay_request( RefundCharge::class );

		$request->expects( $this->once() )
			->method( 'set_charge' )
			->with( $charge_id );

		$request->expects( $this->once() )
			->method( 'format_response' )
			->willThrowException( new \Exception( 'Test message' ) );

		$result = $this->wcpay_gateway->process_refund( $order_id, 19.99 );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertEquals( 'wcpay_edit_order_refund_failure', $result->get_error_code() );
		$this->assertEquals( 'Test message', $result->get_error_message() );
	}

	public function test_process_refund_on_api_error_non_usd() {
		$intent_id = 'pi_xxxxxxxxxxxxx';
		$charge_id = 'ch_yyyyyyyyyyyyy';

		$order = OrderHelper::create_order();
		$order->update_meta_data( '_intent_id', $intent_id );
		$order->update_meta_data( '_charge_id', $charge_id );
		Utils::set_order_intent_currency( $order, CurrencyCode::EURO );
		$order->update_status( OrderStatus::PROCESSING );
		$order->save();

		$request = $this->mock_wcpay_request( GetIntention::class, 1, $intent_id );

		$request->expects( $this->once() )
			->method( 'format_response' )
			->willReturn( IntentionHelper::create_intention() );

		$this->mock_order_service
			->method( 'get_intent_id_for_order' )
			->willReturn( $intent_id );

		$this->mock_order_service
			->method( 'get_wcpay_intent_currency_for_order' )
			->willReturn( CurrencyCode::EURO );

		$this->mock_order_service
			->method( 'get_charge_id_for_order' )
			->willReturn( $charge_id );

		$order_id = $order->get_id();

		$request = $this->mock_wcpay_request( RefundCharge::class );

		$request->expects( $this->once() )
			->method( 'set_charge' )
			->with( $charge_id );

		$request
			->expects( $this->once() )
			->method( 'format_response' )
			->willThrowException( new ApiException( 'Test message', 'server_error', 500 ) );

		$result = $this->wcpay_gateway->process_refund( $order_id, 19.99 );

		$notes             = wc_get_order_notes(
			[
				'order_id' => $order->get_id(),
				'limit'    => 1,
			]
		);
		$latest_wcpay_note = $notes[0];

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertEquals( 'wcpay_edit_order_refund_failure', $result->get_error_code() );
		$this->assertEquals( 'Test message', $result->get_error_message() );
		$this->assertStringContainsString( 'failed to complete', $latest_wcpay_note->content );
		$this->assertStringContainsString( 'Test message', $latest_wcpay_note->content );
		$this->assertStringContainsString( wc_price( 19.99, [ 'currency' => 'EUR' ] ), $latest_wcpay_note->content );
	}

	public function test_process_refund_insufficient_balance_reaches_failure_tracking() {
		$intent_id = 'pi_xxxxxxxxxxxxx';
		$charge_id = 'ch_yyyyyyyyyyyyy';

		$order = OrderHelper::create_order();
		$order->update_meta_data( '_intent_id', $intent_id );
		$order->update_meta_data( '_charge_id', $charge_id );
		$order->update_status( OrderStatus::PROCESSING );
		$order->save();

		$order_id = $order->get_id();

		$request = $this->mock_wcpay_request( RefundCharge::class );

		$request->expects( $this->once() )
			->method( 'set_charge' )
			->with( $charge_id );

		$request->expects( $this->once() )
			->method( 'format_response' )
			->willThrowException( new ApiException( 'Balance too low', 'insufficient_balance_for_refund', 400 ) );

		$this->mock_order_service
			->method( 'get_charge_id_for_order' )
			->willReturn( $charge_id );

		$this->mock_order_service
			->expects( $this->once() )
			->method( 'handle_insufficient_balance_for_refund' );

		// This branch skips the note-building code, so the shared failure-tracking call must still find a defined $note.
		$result = $this->wcpay_gateway->process_refund( $order_id, 19.99 );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertEquals( 'wcpay_edit_order_refund_failure', $result->get_error_code() );
		$this->assertEquals( 'Balance too low', $result->get_error_message() );
	}

	public function test_process_refund_returns_error_when_refund_not_found() {
		$intent_id = 'pi_xxxxxxxxxxxxx';
		$charge_id = 'ch_yyyyyyyyyyyyy';

		$order = OrderHelper::create_order();
		$order->update_meta_data( '_intent_id', $intent_id );
		$order->update_meta_data( '_charge_id', $charge_id );
		$order->save();

		$response = new Response(
			[
				'id'                       => 're_123456789',
				'object'                   => 'refund',
				'amount'                   => $amount = 19.99,
				'balance_transaction'      => 'txn_987654321',
				'charge'                   => 'ch_121212121212',
				'created'                  => 1610123467,
				'payment_intent'           => 'pi_1234567890',
				'reason'                   => null,
				'receipt_number'           => null,
				'source_transfer_reversal' => null,
				'status'                   => IntentStatus::SUCCEEDED,
				'transfer_reversal'        => null,
				'currency'                 => 'usd',
			]
		);
		$request  = $this->mock_wcpay_request( RefundCharge::class );

		$request->expects( $this->once() )
			->method( 'set_charge' )
			->with( $charge_id );

		$request->expects( $this->once() )
			->method( 'set_amount' )
			->with( Utils::prepare_amount( $amount ) );

		$request->expects( $this->once() )
			->method( 'format_response' )
			->willReturn( $response );

		$this->mock_order_service
			->method( 'get_charge_id_for_order' )
			->willReturn( $charge_id );

		$result = $this->wcpay_gateway->process_refund( $order->get_id(), $amount );

		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'wcpay_edit_order_refund_not_found', $result->get_error_code() );
		$this->assertSame( sprintf( 'A refund cannot be found for order: %1$s', $order->get_id() ), $result->get_error_message() );
	}
}
