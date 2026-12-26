<?php
/**
 * Refund request capture for PHPUnit tests.
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Helpers;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\RefundCharge;
use Automattic\WooCommerce\Internal\WooPayments\Db;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\Http;

/**
 * Capture serialized refund requests while exercising the real API client.
 */
trait RefundRequestCaptureTrait {
	/**
	 * Capture the processor request after the real API client serializes it.
	 *
	 * @param array $sent Captured HTTP requests.
	 * @param array $payload Processor response body.
	 * @param int   $status HTTP response status.
	 * @return ApiClient
	 */
	private function capture_refund_requests( array &$sent, array $payload, int $status = 200 ): ApiClient {
		/** @var Http&MockObject $http */
		$http = $this->createMock( Http::class );
		$http->method( 'remote_request' )->willReturnCallback(
			static function ( $request, $body ) use ( &$sent, $status, $payload ): array {
				$sent[] = [ $request, json_decode( $body, true ) ];
				return [
					'response' => [ 'code' => $status ],
					'body'     => wp_json_encode( $payload ),
				];
			}
		);
		$api_client = new ApiClient( 'test', $http, new Db() );
		add_filter(
			'wcpay_create_request',
			static function ( $request, $class_name, $id ) use ( $api_client, $http ) {
				return RefundCharge::class === $class_name ? new RefundCharge( $api_client, $http, $id ) : $request;
			},
			10,
			3
		);
		return $api_client;
	}
}
