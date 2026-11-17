<?php
/**
 * These tests make assertions against class WC_Payments_Express_Checkout_Button_Display_Handler.
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\ExpressCheckout;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\DuplicatePaymentPreventionService;
use Automattic\WooCommerce\Internal\WooPayments\DuplicatesDetectionService;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\UpePaymentMethod;
use Automattic\WooCommerce\Internal\WooPayments\PaymentMethods\Configs\Definitions\CardDefinition;
use Automattic\WooCommerce\Internal\WooPayments\SessionRateLimiter;
use Automattic\WooCommerce\Internal\WooPayments\WooPay\WooPayUtilities;
use Automattic\WooCommerce\Internal\WooPayments\Account;
use Automattic\WooCommerce\Internal\WooPayments\ActionSchedulerService;
use Automattic\WooCommerce\Internal\WooPayments\CustomerService;
use Automattic\WooCommerce\Internal\WooPayments\ExpressCheckout\ExpressCheckoutAjaxHandler;
use Automattic\WooCommerce\Internal\WooPayments\ExpressCheckout\ExpressCheckoutButtonDisplayHandler;
use Automattic\WooCommerce\Internal\WooPayments\ExpressCheckout\ExpressCheckoutButtonHandler;
use Automattic\WooCommerce\Internal\WooPayments\ExpressCheckout\ExpressCheckoutButtonHelper;
use Automattic\WooCommerce\Internal\WooPayments\FraudService;
use Automattic\WooCommerce\Internal\WooPayments\Gateway;
use Automattic\WooCommerce\Internal\WooPayments\LocalizationService;
use Automattic\WooCommerce\Internal\WooPayments\OrderService;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\TokenService;
use Automattic\WooCommerce\Internal\WooPayments\WooPay\WooPayButtonHandler;
use Automattic\WooCommerce\Internal\WooPayments\WooPayments;
use Automattic\WooCommerce\Tests\Internal\WooPayments\Helpers\ProductHelper;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

/**
 * WC_Payments_Express_Checkout_Button_Display_Handler_Test class.
 */
class ExpressCheckoutButtonDisplayHandlerTest extends WooPaymentsUnitTestCase {
	/**
	 * Mock WC_Payments_API_Client.
	 *
	 * @var ApiClient|MockObject
	 */
	private $mock_api_client;

	/**
	 * WooPay Button Handler instance.
	 *
	 * @var ExpressCheckoutButtonDisplayHandler
	 */
	private $express_checkout_button_display_handler;

	/**
	 * WooPay Button Handler mock instance.
	 *
	 * @var WooPayButtonHandler|MockObject
	 */
	private $mock_woopay_button_handler;

	/**
	 * WC_Payments_Account instance.
	 *
	 * @var Account|MockObject
	 */
	private $mock_wcpay_account;

	/**
	 * Used to get the settings.
	 *
	 * @var Gateway|MockObject
	 */
	private $mock_wcpay_gateway;

	/**
	 * WooPay_Utilities instance.
	 *
	 * @var WooPayUtilities|MockObject
	 */
	private $mock_woopay_utilities;

	/**
	 * Express Checkout ECE Button Handler mock instance.
	 *
	 * @var ExpressCheckoutButtonHandler|MockObject
	 */
	private $mock_express_checkout_ece_button_handler;

	/**
	 * Express Checkout Helper instance.
	 *
	 * @var ExpressCheckoutButtonHelper
	 */
	private $mock_express_checkout_helper;

	/**
	 * Express Checkout Ajax Handler instance.
	 *
	 * @var ExpressCheckoutAjaxHandler
	 */
	private $mock_express_checkout_ajax_handler;

	/**
	 * Sets up things all tests need.
	 */
	public function set_up() {
		parent::set_up();

		$this->mock_api_client = $this->getMockBuilder( 'Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient' )
			->disableOriginalConstructor()
			->setMethods(
				[
					'is_server_connected',
				]
			)
			->getMock();
		$this->mock_api_client->expects( $this->any() )->method( 'is_server_connected' )->willReturn( true );
		$this->mock_wcpay_account = $this->createMock( Account::class );

		$this->mock_wcpay_gateway = $this->make_wcpay_gateway();

		$this->mock_woopay_utilities = $this->getMockBuilder( WooPayUtilities::class )
			->disableOriginalConstructor()
			->setMethods( [ 'is_country_available' ] )
			->getMock();

		$this->mock_express_checkout_helper = $this->getMockBuilder( ExpressCheckoutButtonHelper::class )
			->setConstructorArgs(
				[
					$this->mock_wcpay_gateway,
					$this->mock_wcpay_account,
				]
			)
			->setMethods(
				[
					'is_checkout',
					'should_show_express_checkout_button',
				]
			)
			->getMock();

		$this->mock_express_checkout_ajax_handler = $this->getMockBuilder( ExpressCheckoutAjaxHandler::class )
			->setConstructorArgs(
				[
					$this->mock_express_checkout_helper,
				]
			)
			->getMock();

		$this->mock_woopay_button_handler = $this->getMockBuilder( WooPayButtonHandler::class )
			->setConstructorArgs(
				[
					$this->mock_wcpay_account,
					$this->mock_wcpay_gateway,
					$this->mock_woopay_utilities,
					$this->mock_express_checkout_helper,
				]
			)
			->setMethods(
				[
					'is_woopay_enabled',
					'should_show_woopay_button',
				]
			)
			->getMock();

		$this->mock_express_checkout_ece_button_handler = $this->getMockBuilder( ExpressCheckoutButtonHandler::class )
			->setConstructorArgs(
				[
					$this->mock_wcpay_account,
					$this->mock_wcpay_gateway,
					$this->mock_express_checkout_helper,
					$this->mock_express_checkout_ajax_handler,
				]
			)
			->setMethods(
				[
					'should_show_express_checkout_button',
				]
			)
			->getMock();

		$this->express_checkout_button_display_handler = new ExpressCheckoutButtonDisplayHandler(
			$this->mock_wcpay_gateway,
			$this->mock_woopay_button_handler,
			$this->mock_express_checkout_ece_button_handler,
			$this->mock_express_checkout_ajax_handler,
			$this->mock_express_checkout_helper
		);
		$this->express_checkout_button_display_handler->init();

		add_filter(
			'woocommerce_available_payment_gateways',
			function () {
				return [ 'woocommerce_payments' => $this->mock_wcpay_gateway ];
			}
		);
	}

	/**
	 * Clean up after each test.
	 *
	 * @return void
	 */
	public function tear_down() {
		remove_all_filters( 'woocommerce_available_payment_gateways' );

		parent::tear_down();
	}

	/**
	 * @return Gateway
	 */
	private function make_wcpay_gateway() {
		$mock_customer_service         = $this->createMock( CustomerService::class );
		$mock_token_service            = $this->createMock( TokenService::class );
		$mock_action_scheduler_service = $this->createMock( ActionSchedulerService::class );
		$mock_rate_limiter             = $this->createMock( SessionRateLimiter::class );
		$mock_order_service            = $this->createMock( OrderService::class );
		$mock_dpps                     = $this->createMock( DuplicatePaymentPreventionService::class );
		$mock_payment_method           = $this->createMock( UpePaymentMethod::class );

		return new Gateway(
			$this->mock_api_client,
			$this->mock_wcpay_account,
			$mock_customer_service,
			$mock_token_service,
			$mock_action_scheduler_service,
			$mock_payment_method,
			[ 'card' => $mock_payment_method ],
			$mock_order_service,
			$mock_dpps,
			$this->createMock( LocalizationService::class ),
			$this->createMock( FraudService::class ),
			$this->createMock( DuplicatesDetectionService::class ),
			$mock_rate_limiter
		);
	}

	public function test_display_express_checkout_buttons_all_enabled() {
		$this->mock_woopay_button_handler
			->method( 'should_show_woopay_button' )
			->willReturn( true );

		$this->mock_express_checkout_helper
			->method( 'should_show_express_checkout_button' )
			->willReturn( true );

		$this->mock_express_checkout_helper
			->method( 'is_checkout' )
			->willReturn( false );

		ob_start();
		$this->express_checkout_button_display_handler->display_express_checkout_buttons();

		$this->assertStringContainsString( 'wcpay-woopay-button', ob_get_contents() );
		$this->assertStringContainsString( 'wcpay-express-checkout-element', ob_get_contents() );
		$this->assertStringNotContainsString( 'wcpay-express-checkout-button-separator', ob_get_contents() );
		ob_end_clean();
	}

	public function test_display_express_checkout_buttons_all_disabled() {
		$this->mock_woopay_button_handler
			->method( 'should_show_woopay_button' )
			->willReturn( false );

		$this->mock_express_checkout_helper
			->method( 'is_checkout' )
			->willReturn( false );

		ob_start();
		$this->express_checkout_button_display_handler->display_express_checkout_buttons();

		$this->assertStringNotContainsString( 'wcpay-express-checkout-wrapper', ob_get_contents() );
		ob_end_clean();
	}

	public function test_display_express_checkout_buttons_on_cart_block_page_with_cart() {
		WC()->cart->add_to_cart( ProductHelper::create_simple_product()->get_id() );

		try {
			$output = $this->render_express_checkout_buttons_on_cart_block_page();
		} finally {
			WC()->cart->empty_cart();
		}

		$this->assertStringContainsString( 'wcpay-woopay-button', $output );
	}

	public function test_display_express_checkout_buttons_on_cart_block_page_without_cart() {
		// The Add to Cart with Options block fires the display hook when the REST API renders a page with a Cart block, and REST requests have no cart.
		$cart      = WC()->cart;
		WC()->cart = null;

		try {
			$output = $this->render_express_checkout_buttons_on_cart_block_page();
		} finally {
			WC()->cart = $cart;
		}

		$this->assertSame( '', $output );
	}

	/**
	 * Renders the express checkout buttons on a Cart block page through the real WooPay handler and helper,
	 * with WooPay and Apple Pay / Google Pay enabled on the cart page.
	 *
	 * @return string The rendered markup.
	 */
	private function render_express_checkout_buttons_on_cart_block_page(): string {
		$this->mock_wcpay_account->method( 'is_stripe_connected' )->willReturn( true );
		$this->mock_woopay_utilities->method( 'is_country_available' )->willReturn( true );
		$this->mock_wcpay_gateway->update_option( 'express_checkout_cart_methods', [ 'payment_request', 'woopay' ] );
		$helper = $this->getMockBuilder( ExpressCheckoutButtonHelper::class )
			->setConstructorArgs( [ $this->mock_wcpay_gateway, $this->mock_wcpay_account ] )
			->onlyMethods( [ 'get_enabled_express_checkout_methods_for_context' ] )
			->getMock();
		$helper->method( 'get_enabled_express_checkout_methods_for_context' )->willReturn( [ 'payment_request' ] );
		$woopay_button_handler = $this->getMockBuilder( WooPayButtonHandler::class )
			->setConstructorArgs( [ $this->mock_wcpay_account, $this->mock_wcpay_gateway, $this->mock_woopay_utilities, $helper ] )
			->onlyMethods( [ 'is_woopay_enabled' ] )
			->getMock();
		$woopay_button_handler->method( 'is_woopay_enabled' )->willReturn( true );
		$display_handler = new ExpressCheckoutButtonDisplayHandler(
			$this->mock_wcpay_gateway,
			$woopay_button_handler,
			$this->mock_express_checkout_ece_button_handler,
			$this->mock_express_checkout_ajax_handler,
			$helper
		);
		WooPayments::mode()->dev();
		$GLOBALS['post'] = $this->factory->post->create_and_get( [ 'post_content' => '<!-- wp:woocommerce/cart /-->' ] ); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

		ob_start();
		try {
			$display_handler->display_express_checkout_buttons();
			return (string) ob_get_contents();
		} finally {
			ob_end_clean();
			unset( $GLOBALS['post'] );
			WooPayments::mode()->live();
		}
	}

	public function test_display_express_checkout_buttons_only_woopay() {
		$this->mock_woopay_button_handler
			->method( 'should_show_woopay_button' )
			->willReturn( true );

		$this->mock_express_checkout_helper
			->method( 'is_checkout' )
			->willReturn( false );

		ob_start();
		$this->express_checkout_button_display_handler->display_express_checkout_buttons();

		$this->assertStringContainsString( 'wcpay-woopay-button', ob_get_contents() );
		$this->assertStringNotContainsString( 'wcpay-express-checkout-button-separator', ob_get_contents() );
		ob_end_clean();
	}
}
