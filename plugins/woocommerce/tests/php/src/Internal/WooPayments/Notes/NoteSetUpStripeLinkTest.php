<?php
/**
 * Class WC_Payments_Notes_Set_Up_StripeLink_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Notes;

use Automattic\WooCommerce\Internal\WooPayments\Gateway;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

/**
 * Class WC_Payments_Notes_Set_Up_StripeLink tests.
 */
class NoteSetUpStripeLinkTest extends WooPaymentsUnitTestCase {
	/**
	 * System under test.
	 *
	 * @var Gateway
	 */
	private $mock_wcpay_gateway;

	public function set_up() {
		parent::set_up();

		require_once WCPAY_ABSPATH . '../src/Internal/WooPayments/Notes/NoteSetUpStripeLink.php';

		$this->mock_wcpay_gateway = $this->getMockBuilder( '\Automattic\WooCommerce\Internal\WooPayments\Gateway' )
			->disableOriginalConstructor()
			->setMethods(
				[
					'get_upe_available_payment_methods',
					'get_payment_method_ids_enabled_at_checkout_filtered_by_fees',
					'get_account_country',
				]
			)
			->getMock();
		$this->mock_wcpay_gateway
			->method( 'get_account_country' )
			->willReturn( \Automattic\WooCommerce\Internal\WooPayments\Constants\CountryCode::UNITED_STATES );
	}

	public function test_stripelink_setup_get_note() {
		$this->mock_gateway_data( '1', [ 'card', 'link' ], [ 'card' ] );

		$note = \Automattic\WooCommerce\Internal\WooPayments\Notes\NoteSetUpStripeLink::get_note();

		$this->assertSame( 'Increase conversion at checkout', $note->get_title() );
		$this->assertSame( 'Reduce cart abandonment and create a frictionless checkout experience with Stripe Link. Stripe Link autofills your customer’s payment and shipping details, so they can check out in just six seconds with the Stripe Link optimized experience.', $note->get_content() );
		$this->assertSame( 'info', $note->get_type() );
		$this->assertSame( 'wc-payments-notes-set-up-stripe-link', $note->get_name() );
		$this->assertSame( 'woocommerce-payments', $note->get_source() );

		list( $set_up_action ) = $note->get_actions();
		$this->assertSame( 'wc-payments-notes-set-up-stripe-link', $set_up_action->name );
		$this->assertSame( 'Set up now', $set_up_action->label );
		$this->assertStringStartsWith( 'https://woocommerce.com/document/woopayments/payment-methods/link-by-stripe/', $set_up_action->query );
	}

	public function test_stripelink_setup_note_uses_onelink_content_for_gb_account() {
		$this->mock_wcpay_gateway = $this->getMockBuilder( '\Automattic\WooCommerce\Internal\WooPayments\Gateway' )
			->disableOriginalConstructor()
			->setMethods(
				[
					'get_upe_available_payment_methods',
					'get_payment_method_ids_enabled_at_checkout_filtered_by_fees',
					'get_account_country',
				]
			)
			->getMock();
		$this->mock_wcpay_gateway
			->method( 'get_account_country' )
			->willReturn( \Automattic\WooCommerce\Internal\WooPayments\Constants\CountryCode::UNITED_KINGDOM );

		$this->mock_gateway_data( '1', [ 'card', 'link' ], [ 'card' ] );

		$note = \Automattic\WooCommerce\Internal\WooPayments\Notes\NoteSetUpStripeLink::get_note();

		$this->assertStringContainsString( 'Onelink', $note->get_content() );
		$this->assertStringNotContainsString( 'Link by Stripe', $note->get_content() );
	}

	public function test_stripelink_setup_note_null_when_link_not_available() {
		$this->mock_gateway_data( '1', [ 'card' ], [ 'card' ] );

		$note = \Automattic\WooCommerce\Internal\WooPayments\Notes\NoteSetUpStripeLink::get_note();

		$this->assertNull( $note );
	}

	public function test_stripelink_setup_note_null_when_link_enabled() {
		$this->mock_gateway_data( '1', [ 'card', 'link' ], [ 'card', 'link' ] );

		$note = \Automattic\WooCommerce\Internal\WooPayments\Notes\NoteSetUpStripeLink::get_note();

		$this->assertNull( $note );
	}

	public function mock_gateway_data( $upe_enabled = '0', $available_methods, $enabled_methods ) {
		$this->mock_wcpay_gateway
			->expects( $this->any() )
			->method( 'get_upe_available_payment_methods' )
			->willReturn( $available_methods );

		$this->mock_wcpay_gateway
			->expects( $this->any() )
			->method( 'get_payment_method_ids_enabled_at_checkout_filtered_by_fees' )
			->willReturn( $enabled_methods );

		\Automattic\WooCommerce\Internal\WooPayments\Notes\NoteSetUpStripeLink::set_gateway( $this->mock_wcpay_gateway );

		\Automattic\WooCommerce\Internal\WooPayments\Notes\NoteSetUpStripeLink::possibly_add_note();
	}
}
