<?php
/**
 * Class Core_Request_Generic_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Core\Server\Request;

use Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\InvalidRequestParameterException;
use Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\ServerRequestException;
use Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Response\ServerResponseException;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\Generic;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Response;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

/**
 * WCPay\Core\Server\Core_Request_Generic_Test unit tests.
 */
class CoreRequestGenericTest extends WooPaymentsUnitTestCase {


	public function test_constructor_will_throw_exception_if_method_is_not_defined() {
		$this->expectException( InvalidRequestParameterException::class );
		$this->expectExceptionMessage( 'Invalid generic request method' );
		new Generic( ApiClient::DEPOSITS_API, 'foo' );
	}

	public function test_static_create_function_will_throw_exception_if_its_called_directly() {
		$this->expectException( ServerRequestException::class );
		Generic::create();
	}

	public function test_class_creation_using_constructor_will_create_instance_of_class() {
		$params  = [
			'foo' => 'bar',
		];
		$request = new Generic( ApiClient::DEPOSITS_API, 'POST', $params );
		$this->assertSame( 'deposits', $request->get_api() );
		$this->assertSame( 'POST', $request->get_method() );
		$this->assertSame( 'bar', $request->get_param( 'foo' ) );
		$this->assertFalse( $request->should_use_user_token() );
	}

	public function test_set_function_will_set_parameter() {
		$key     = 'foo';
		$value   = 'bar';
		$request = new Generic( 'api', 'POST' );
		$request->set( $key, $value );
		$this->assertSame( $value, $request->get_param( $key ) );
	}

	public function test_should_use_user_token_function_will_return_wanted_result() {
		$request = new Generic( 'api', 'POST' );
		$this->assertFalse( $request->should_use_user_token() );
		$request->use_user_token();

		$this->assertTrue( $request->should_use_user_token() );
	}

	public function test_get_params_function_will_return_all_params_with_correct_formatting() {
		$params  = [
			$key      = 'foo'      => $value = 'bar',
			$bool_key = 'bool_key' => true,
		];
		$request = new Generic( 'API', 'POST', $params );
		$params  = $request->get_params();

		$this->assertIsArray( $params );
		$this->assertArrayHasKey( $key, $params );
		$this->assertSame( $value, $params[ $key ] );
		$this->assertArrayHasKey( $bool_key, $params );
		$this->assertSame( 'true', $params[ $bool_key ] );
	}

	public function test_format_response_function_will_return_response_class() {
		$data     = [
			$key = 'foo' => $value = 'bar',
		];
		$request  = new Generic( 'API', 'POST' );
		$response = $request->format_response( $data );
		$this->assertInstanceOf( Response::class, $response );
		$this->assertTrue( $response->offsetExists( $key ) );
		$this->assertFalse( $response->offsetExists( 'random_key' ) );
		$this->assertSame( $value, $response->offsetGet( $key ) );
		$this->expectException( ServerResponseException::class );
		$response->offsetSet( 'key', 'value' );
	}

	public function test_format_response_returns_response_that_cannot_unset_keys() {
		$data     = [
			$key = 'foo' => 'bar',
		];
		$request  = new Generic( 'API', 'POST' );
		$response = $request->format_response( $data );
		$this->expectException( ServerResponseException::class );
		$response->offsetUnset( $key );
	}
}
