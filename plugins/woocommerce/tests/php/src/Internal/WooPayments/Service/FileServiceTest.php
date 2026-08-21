<?php
/**
 * Class FileServiceTest
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Service;

use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\Exceptions\ApiException;
use Automattic\WooCommerce\Internal\WooPayments\Service\FileService;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * @covers \Automattic\WooCommerce\Internal\WooPayments\Service\FileService
 */
class FileServiceTest extends WooPaymentsUnitTestCase {

	/**
	 * @var FileService
	 */
	private $sut;

	/**
	 * @var ApiClient|MockObject
	 */
	private $mock_api_client;

	public function setUp(): void {
		parent::setUp();
		$this->mock_api_client = $this->createMock( ApiClient::class );
		$this->sut             = new FileService( $this->mock_api_client );
	}

	public function test_upload_evidence_file_forwards_to_api_client(): void {
		$this->mock_api_client
			->expects( $this->once() )
			->method( 'upload_evidence_file_contents' )
			->with( 'YmFzZTY0', 'receipt.pdf', 'application/pdf', 'dispute_evidence', false )
			->willReturn( [ 'id' => 'file_1' ] );

		$result = $this->sut->upload_evidence_file( 'YmFzZTY0', 'receipt.pdf', 'application/pdf' );

		$this->assertSame( [ 'id' => 'file_1' ], $result );
	}

	public function test_upload_evidence_file_returns_wp_error_when_api_client_throws(): void {
		$this->mock_api_client
			->expects( $this->once() )
			->method( 'upload_evidence_file_contents' )
			->willThrowException( new ApiException( 'boom', 'test_err', 500 ) );

		$result = $this->sut->upload_evidence_file( 'YmFzZTY0', 'receipt.pdf', 'application/pdf' );

		$this->assertInstanceOf( \WP_Error::class, $result );
		$this->assertSame( 'wcpay_file_upload_failed', $result->get_error_code() );
	}
}
