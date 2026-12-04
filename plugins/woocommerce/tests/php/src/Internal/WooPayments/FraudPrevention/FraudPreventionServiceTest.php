<?php
/**
 * Class Fraud_Prevention_Service_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\FraudPrevention;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\FraudPrevention\FraudPreventionService;
use Automattic\WooCommerce\Internal\WooPayments\Gateway;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use ReflectionProperty;
use WC_Session;
use WC_Session_Handler;

/**
 * Fraud_Prevention_Service_Test unit tests.
 */
class FraudPreventionServiceTest extends WooPaymentsUnitTestCase {

	/**
	 * WC_Session mock object.
	 *
	 * @var MockObject&WC_Session
	 */
	private $session_mock;

	/**
	 * WC_Payment_Gateway_WCPay mock object.
	 *
	 * @var MockObject&Gateway
	 */
	private $wcpay_gateway_mock;

	/**
	 * The service under test.
	 *
	 * @var FraudPreventionService
	 */
	private $fraud_prevention_service;

	public function set_up() {
		parent::set_up();

		$this->session_mock = $this->getMockBuilder( 'WC_Session' )
			->getMock();

		$this->wcpay_gateway_mock = $this->createMock( Gateway::class );

		// Exercise the factory with both fixtures while preserving the request's cached service.
		$instance = new ReflectionProperty( FraudPreventionService::class, 'instance' );
		$instance->setAccessible( true );
		$previous_instance = $instance->getValue();
		FraudPreventionService::set_instance();

		try {
			$this->fraud_prevention_service = FraudPreventionService::get_instance( $this->session_mock, $this->wcpay_gateway_mock );
		} finally {
			FraudPreventionService::set_instance( $previous_instance );
		}
	}

	public function provide_enabled_options() {
		return [
			[ true, true ],
			[ false, false ],
		];
	}

	/**
	 * @dataProvider provide_enabled_options
	 */
	public function test_it_checks_if_enabled( $option_value, $return_value ) {
		$this->wcpay_gateway_mock
			->expects( $this->once() )
			->method( 'is_card_testing_protection_eligible' )
			->willReturn( $option_value );

		$is_enabled = $this->fraud_prevention_service->is_enabled();

		$this->assertSame( $return_value, $is_enabled );
	}

	public function test_it_gets_token_from_session() {
		$token_stub = 'test-token';
		$this->session_mock
			->expects( $this->once() )
			->method( 'get' )
			->with( FraudPreventionService::TOKEN_NAME )
			->willReturn( $token_stub );

		$token_value = $this->fraud_prevention_service->get_token();

		$this->assertSame( $token_stub, $token_value );
	}

	public function test_it_generates_token_on_first_page_load() {
		$session = new WC_Session_Handler();

		// Pin the session key so a rename cannot silently orphan existing tokens.
		$this->session_mock
			->expects( $this->once() )
			->method( 'get' )
			->with( 'wcpay-fraud-prevention-token' )
			->willReturnCallback( [ $session, 'get' ] );

		$this->session_mock
			->expects( $this->once() )
			->method( 'set' )
			->with( 'wcpay-fraud-prevention-token', $this->isType( 'string' ) )
			->willReturnCallback( [ $session, 'set' ] );

		$token_value = $this->fraud_prevention_service->get_token();

		$this->assertNotSame( '', $token_value );
		$this->assertSame( $token_value, $session->get( 'wcpay-fraud-prevention-token' ) );
	}

	public function test_it_can_regenerate_token() {
		$session       = new WC_Session_Handler();
		$initial_token = 'cached-fixture-token';
		$session->set( FraudPreventionService::TOKEN_NAME, $initial_token );

		$this->session_mock
			->expects( $this->once() )
			->method( 'set' )
			->with( 'wcpay-fraud-prevention-token', $this->isType( 'string' ) )
			->willReturnCallback( [ $session, 'set' ] );

		$token_value = $this->fraud_prevention_service->regenerate_token();

		$this->assertNotSame( '', $token_value );
		$this->assertNotSame( $initial_token, $token_value );
		$this->assertSame( $token_value, $session->get( 'wcpay-fraud-prevention-token' ) );
	}

	public function test_it_can_verify_token_is_not_null() {
		$is_valid = $this->fraud_prevention_service->verify_token( null );

		$this->assertFalse( $is_valid );
	}

	public function test_it_can_verify_token_is_incorrect() {
		$this->session_mock
			->expects( $this->once() )
			->method( 'get' )
			->with( FraudPreventionService::TOKEN_NAME )
			->willReturn( 'actual-token-value' );

		$is_valid = $this->fraud_prevention_service->verify_token( 'incorrect-token-value' );

		$this->assertFalse( $is_valid );
	}

	public function test_it_can_verify_token() {
		$this->session_mock
			->expects( $this->once() )
			->method( 'get' )
			->with( FraudPreventionService::TOKEN_NAME )
			->willReturn( 'actual-token-value' );

		$is_valid = $this->fraud_prevention_service->verify_token( 'actual-token-value' );

		$this->assertTrue( $is_valid );
	}
}
