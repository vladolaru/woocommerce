<?php
/**
 * Class Get_Request_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Core\Server\Request;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\InvalidRequestParameterException;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\GetRequest;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\HttpInterface;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

/**
 * WCPay\Core\Server\Get_Request_Test unit tests.
 */
class GetRequestTest extends WooPaymentsUnitTestCase {

	/**
	 * Mock WC_Payments_API_Client.
	 *
	 * @var ApiClient|MockObject
	 */
	private $mock_api_client;
	/**
	 * Mock WC_Payments_API_Client.
	 *
	 * @var HttpInterface|MockObject
	 */
	private $mock_wc_payments_http_client;

	/**
	 * Set up the unit tests objects.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->mock_api_client              = $this->createMock( ApiClient::class );
		$this->mock_wc_payments_http_client = $this->createMock( HttpInterface::class );
	}

	public function test_exception_will_throw_if_api_route_not_set() {
		$request = new GetRequest( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->assign_hook( 'wcpay_test_get_request_missing_route' );
		$this->mock_api_client->expects( $this->never() )->method( 'send_request' );

		$this->expectException( InvalidRequestParameterException::class );
		$this->expectExceptionMessage( 'Invalid request api route' );
		$request->send();
	}
	public function test_exception_will_throw_if_api_route_is_invalid() {
		$request = new GetRequest( $this->mock_api_client, $this->mock_wc_payments_http_client, '1' );
		$this->expectException( InvalidRequestParameterException::class );
		$this->expectExceptionMessage( 'Invalid request api route' );
		$request->set_api( 'foo' );
	}

	public function test_send_stops_before_transport_when_a_filter_sets_an_invalid_route() {
		$this->mock_api_client->expects( $this->never() )->method( 'send_request' );

		$hook    = 'wcpay_test_get_request_invalid_filtered_route';
		$request = new GetRequest( $this->mock_api_client, $this->mock_wc_payments_http_client );
		$request->set_api( ApiClient::DEPOSITS_API );
		$request->assign_hook( $hook );

		$invalid_route = static function ( GetRequest $request ) {
			$replacement = clone $request;
			$replacement->set_api( 'foo' );
			return $replacement;
		};
		add_filter( $hook, $invalid_route );

		try {
			$this->expectException( InvalidRequestParameterException::class );
			$this->expectExceptionMessage( 'Invalid request api route' );
			$request->send();
		} finally {
			remove_filter( $hook, $invalid_route );
		}
	}

	/**
	 * @dataProvider valid_api_routes_provider
	 */
	public function test_request_will_be_created( $route, $id ) {
		$request = new GetRequest( $this->mock_api_client, $this->mock_wc_payments_http_client, $id );
		$request->set_api( ApiClient::DEPOSITS_API );
		$this->assertSame( 'GET', $request->get_method() );
		$this->assertSame( $id ? $route . '/' . $id : $route, $request->get_api() );
	}

	/**
	 * @dataProvider valid_api_routes_provider
	 */
	public function test_get_method_from_parent_request_class_will_create_get_request( $route, $id ) {
		$request = Request::get( $route, $id );
		$this->assertInstanceOf( GetRequest::class, $request );
		$this->assertSame( $id ? $route . '/' . $id : $route, $request->get_api() );
	}

	public function valid_api_routes_provider(): array {
		return [
			'valid_api_route_without_id_param' => [ ApiClient::DEPOSITS_API, null ],
			'valid_api_route_with_id_param'    => [ ApiClient::DEPOSITS_API, '1' ],
		];
	}
}
