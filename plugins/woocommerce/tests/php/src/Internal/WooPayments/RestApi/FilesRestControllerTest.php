<?php
/**
 * Class WC_REST_Payments_Reader_Controller_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\RestApi;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\Exceptions\ApiException;
use Automattic\WooCommerce\Internal\WooPayments\FileService;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\RestApi\FilesRestController;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use WP_REST_Request;

/**
 * WC_REST_Payments_Files_Controller_Test unit tests.
 */
class FilesRestControllerTest extends WooPaymentsUnitTestCase {
	/**
	 * Controller under test.
	 *
	 * @var FilesRestController
	 */
	private $controller;

	/**
	 * @var ApiClient|MockObject
	 */
	private $mock_api_client;

	public function set_up() {
		parent::set_up();
		$this->mock_api_client = $this->createMock( ApiClient::class );
		$this->controller      = new FilesRestController( $this->mock_api_client );
	}

	public function test_get_file() {
		$file_response = [
			'file_content' => base64_encode( 'test_file_content' ), // @codingStandardsIgnoreLine
			'content_type' => 'image/png',
		];

		$this->mock_api_client
			->expects( $this->once() )
			->method( 'get_file' )
			->with( 'file_mock_ID' )
			->willReturn( [ 'purpose' => 'business_logo' ] );

		$this->mock_api_client
			->expects( $this->once() )
			->method( 'get_file_contents' )
			->with( 'file_mock_ID' )
			->willReturn( $file_response );

		$request = new WP_REST_Request( 'GET' );
		$request->set_param( 'file_id', 'file_mock_ID' );

		$response = $this->controller->get_file( $request );

		$this->assertSame( 'test_file_content', $response->get_data() );
		$this->assertSame( 200, $response->status );

		delete_transient( FileService::CACHE_KEY_PREFIX_PURPOSE . 'file_mock_ID_0' );
	}

	public function test_get_file_caches_purpose_between_requests() {
		$file_response = [
			'file_content' => base64_encode( 'test_file_content' ), // @codingStandardsIgnoreLine
			'content_type' => 'image/png',
		];

		// The purpose lookup must round-trip to the server only on the first request; the second
		// request has to read the purpose the first one wrote to the transient cache. The cache
		// read and write keys must agree for this to hold.
		$this->mock_api_client
			->expects( $this->once() )
			->method( 'get_file' )
			->with( 'file_mock_ID' )
			->willReturn( [ 'purpose' => 'business_logo' ] );

		$this->mock_api_client
			->expects( $this->exactly( 2 ) )
			->method( 'get_file_contents' )
			->with( 'file_mock_ID' )
			->willReturn( $file_response );

		$request = new WP_REST_Request( 'GET' );
		$request->set_param( 'file_id', 'file_mock_ID' );

		$this->controller->get_file( $request );
		$second_response = $this->controller->get_file( $request );

		$this->assertSame( 'test_file_content', $second_response->get_data() );
		$this->assertSame( 200, $second_response->status );

		delete_transient( FileService::CACHE_KEY_PREFIX_PURPOSE . 'file_mock_ID_0' );
	}

	public function test_get_file_no_file() {
		$this->mock_api_client
			->expects( $this->once() )
			->method( 'get_file' )
			->with( 'file_mock_ID' )
			->willReturn( [ 'purpose' => 'business_logo' ] );

		$this->mock_api_client
			->expects( $this->once() )
			->method( 'get_file_contents' )
			->with( 'file_mock_ID' )
			->willThrowException( new ApiException( "Error: No such file upload: 'file_mock_ID'", 'resource_missing', 500 ) );

		$request = new WP_REST_Request( 'GET' );
		$request->set_param( 'file_id', 'file_mock_ID' );
		$response = $this->controller->get_file( $request );

		$this->assertInstanceOf( 'WP_Error', $response );
		$data = $response->get_error_data();
		$this->assertArrayHasKey( 'status', $data );
		$this->assertSame( 404, $data['status'] );

		delete_transient( FileService::CACHE_KEY_PREFIX_PURPOSE . 'file_mock_ID_0' );
	}

	public function test_get_file_content_exception() {
		$this->mock_api_client
			->expects( $this->once() )
			->method( 'get_file' )
			->with( 'file_mock_ID' )
			->willReturn( [ 'purpose' => 'business_logo' ] );

		$this->mock_api_client
			->expects( $this->once() )
			->method( 'get_file_contents' )
			->with( 'file_mock_ID' )
			->willThrowException( new ApiException( 'Error: test', 'wcpay_bad_request', 400 ) );

		$request = new WP_REST_Request( 'GET' );
		$request->set_param( 'file_id', 'file_mock_ID' );
		$response = $this->controller->get_file( $request );

		$this->assertInstanceOf( 'WP_Error', $response );
		$data = $response->get_error_data();
		$this->assertArrayHasKey( 'status', $data );
		$this->assertSame( 500, $data['status'] );

		delete_transient( FileService::CACHE_KEY_PREFIX_PURPOSE . 'file_mock_ID_0' );
	}

	public function test_get_file_no_permission() {
		$this->mock_api_client
			->expects( $this->once() )
			->method( 'get_file' )
			->with( 'file_mock_ID' )
			->willReturn( [ 'purpose' => 'check_permission_purpose' ] );

		$request = new WP_REST_Request( 'GET' );
		$request->set_param( 'file_id', 'file_mock_ID' );
		$response = $this->controller->get_file( $request );
		$this->assertInstanceOf( 'WP_Error', $response );
		$data = $response->get_error_data();
		$this->assertSame( $data['status'], 401 );

		delete_transient( FileService::CACHE_KEY_PREFIX_PURPOSE . 'file_mock_ID_0' );
	}

	public function test_get_file_exception() {
		$this->mock_api_client
			->expects( $this->once() )
			->method( 'get_file' )
			->with( 'file_mock_ID' )
			->willThrowException( new ApiException( 'Error: test', 'wcpay_bad_request', 400 ) );

		$request = new WP_REST_Request( 'GET' );
		$request->set_param( 'file_id', 'file_mock_ID' );
		$response = $this->controller->get_file( $request );

		$this->assertInstanceOf( 'WP_Error', $response );
		$data = $response->get_error_data();
		$this->assertArrayHasKey( 'status', $data );
		$this->assertSame( 500, $data['status'] );
	}
}
