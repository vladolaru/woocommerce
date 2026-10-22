<?php
/**
 * Class Checkout_Service_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\WooPay\Service;

use Automattic\WooCommerce\Internal\WooPayments\Constants\PaymentType;
use Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\ExtendRequestException;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\CreateAndConfirmIntention;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\CreateAndConfirmSetupIntention;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\Generic;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\WooPayCreateAndConfirmIntention;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\WooPayCreateAndConfirmSetupIntention;
use Automattic\WooCommerce\Internal\WooPayments\PaymentInformation;
use Automattic\WooCommerce\Internal\WooPayments\WooPay\Service\CheckoutService;
use Automattic\WooCommerce\Internal\WooPayments\Gateway;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\HttpInterface;
use Automattic\WooCommerce\Internal\WooPayments\PaymentTokens\SepaToken;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

/**
 * WCPay\Core\Mode unit tests.
 */
class CheckoutServiceTest extends WooPaymentsUnitTestCase {

	/**
	 * @var \Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request $request
	 */
	private $request;

	/**
	 * @var PaymentInformation $payment_information
	 */
	private $payment_information;

	/**
	 * @var CheckoutService $checkout_service
	 */
	private $checkout_service;

	/**
	 * @var array|null $original_gateway_map
	 */
	private $original_gateway_map;

	public function set_up() {
		parent::set_up();

		$this->checkout_service    = new CheckoutService();
		$this->request             = new CreateAndConfirmIntention( $this->createMock( ApiClient::class ), $this->createMock( HttpInterface::class ) );
		$this->payment_information = new PaymentInformation( 'pm_mock', wc_create_order(), PaymentType::SINGLE(), null, null, null, null, '', 'card' );
	}

	public function tear_down() {
		if ( null !== $this->original_gateway_map ) {
			$this->set_payment_gateway_map( $this->original_gateway_map );
		}
		unset( $_POST['express_payment_type'] );

		parent::tear_down();
	}

	public function test_exception_will_throw_if_base_request_parameter_is_invalid() {
		$this->expectException( ExtendRequestException::class );
		$this->checkout_service->create_intention_request( new Generic( 'api', 'POST' ), $this->payment_information );
	}
	public function test_exception_will_throw_if_create_intention_request_is_called_directly() {
		$this->expectException( ExtendRequestException::class );
		$this->checkout_service->create_intention_request( $this->request, $this->payment_information );
	}
	public function test_is_platform_payment_method_will_return_if_saved_payment_method_is_used() {
		$this->set_card_gateway_platform_checkout( true );
		$this->payment_information = new PaymentInformation( 'pm_mock', wc_create_order(), PaymentType::SINGLE(), new SepaToken(), null, null, null, '', 'card' );
		$this->assertFalse( $this->checkout_service->is_platform_payment_method( $this->payment_information ) );
	}
	public function test_is_platform_payment_method_returns_false_when_gateway_does_not_use_platform_checkout() {
		$this->set_card_gateway_platform_checkout( false );
		$this->assertFalse( $this->checkout_service->is_platform_payment_method( $this->payment_information ) );
	}
	public function test_is_platform_payment_method_returns_true_for_new_payment_method_on_platform_checkout() {
		$this->set_card_gateway_platform_checkout( true );
		$this->assertTrue( $this->checkout_service->is_platform_payment_method( $this->payment_information ) );
	}
	public function test_is_platform_payment_method_returns_false_for_express_checkout() {
		$this->set_card_gateway_platform_checkout( true );
		$_POST['express_payment_type'] = 'google_pay';
		$this->assertFalse( $this->checkout_service->is_platform_payment_method( $this->payment_information ) );
	}

	public function test_create_intention_request_will_create_request() {
		$this->request->set_amount( 1 );
		$this->request->set_currency_code( 'usd' );
		$this->request->set_payment_method( 'pm_1' );
		$this->request->set_customer( 'cus_1' );
		$this->request->set_metadata( [ 'order_number' => 1 ] );
		$request = $this->request->apply_filters( 'wcpay_create_and_confirm_intent_request', $this->payment_information ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
		$this->assertInstanceOf( WooPayCreateAndConfirmIntention::class, $request );
	}

	public function test_create_intention_request_will_use_stripe_platform_on_checkout_page() {
		// Simulate behavior that current request is platform payment.
		$class = new class() extends CheckoutService
		{
			public function is_platform_payment_method( PaymentInformation $_unused_payment_information ) {
				return true;
			}
		};
		add_filter( 'test_create_intention_request_will_use_stripe_platform_on_checkout_page', [ $class, 'create_intention_request' ], 1, 3 );
		$this->request->set_amount( 1 );
		$this->request->set_currency_code( 'usd' );
		$this->request->set_payment_method( 'pm_1' );
		$this->request->set_customer( 'cus_1' );
		$this->request->set_metadata( [ 'order_number' => 1 ] );
		$request = $this->request->apply_filters( 'test_create_intention_request_will_use_stripe_platform_on_checkout_page', $this->payment_information ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
		$this->assertInstanceOf( WooPayCreateAndConfirmIntention::class, $request );
		$this->assertTrue( $request->get_param( 'is_platform_payment_method' ) );
		remove_filter( 'test_create_intention_request_will_use_stripe_platform_on_checkout_page', [ $class, 'create_intention_request' ], 1 );
	}

	public function test_create_and_confirm_setup_intention_request_will_create_request() {
		$request = new CreateAndConfirmSetupIntention( $this->createMock( ApiClient::class ), $this->createMock( HttpInterface::class ) );
		$request->set_customer( 'cus_1' );
		$request->set_metadata( [ 'order_number' => 1 ] );
		$request->set_payment_method( $this->payment_information->get_payment_method() );
		$request = $request->apply_filters( 'wcpay_create_and_confirm_setup_intention_request', $this->payment_information, false, false ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
		$this->assertInstanceOf( WooPayCreateAndConfirmSetupIntention::class, $request );
	}
	public function test_create_and_confirm_setup_intention_request_will_create_request_for_woopay() {
		$request = new CreateAndConfirmSetupIntention( $this->createMock( ApiClient::class ), $this->createMock( HttpInterface::class ) );

		$class = new class() extends CheckoutService
		{
			public function is_platform_payment_method( PaymentInformation $_unused_payment_information ) {
				return true;
			}
		};
		add_filter( 'test_create_and_confirm_setup_intention_request_will_create_request_for_woopay', [ $class, 'create_and_confirm_setup_intention_request' ], 1, 4 );
		$request->set_customer( 'cus_1' );
		$request->set_metadata( [ 'order_number' => 1 ] );
		$request->set_payment_method( $this->payment_information->get_payment_method() );
		$request = $request->apply_filters( 'test_create_and_confirm_setup_intention_request_will_create_request_for_woopay', $this->payment_information, true, true ); // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
		$this->assertInstanceOf( WooPayCreateAndConfirmSetupIntention::class, $request );
		$this->assertTrue( $request->get_param( 'is_platform_payment_method' ) );
		$this->assertTrue( $request->get_param( 'save_payment_method_to_platform' ) );
		$this->assertTrue( $request->get_param( 'save_in_platform_account' ) );
		remove_filter( 'test_create_and_confirm_setup_intention_request_will_create_request_for_woopay', [ $class, 'create_and_confirm_setup_intention_request' ], 1 );
	}

	/**
	 * Replaces the card gateway with one that reports whether checkout uses the Stripe platform.
	 *
	 * @param bool $should_use_platform What should_use_stripe_platform_on_checkout_page() returns.
	 */
	private function set_card_gateway_platform_checkout( bool $should_use_platform ): void {
		$gateway = $this->createMock( Gateway::class );
		$gateway->method( 'should_use_stripe_platform_on_checkout_page' )->willReturn( $should_use_platform );

		$this->original_gateway_map = $this->get_payment_gateway_map();
		$this->set_payment_gateway_map( array_merge( $this->original_gateway_map, [ 'card' => $gateway ] ) );
	}
}
