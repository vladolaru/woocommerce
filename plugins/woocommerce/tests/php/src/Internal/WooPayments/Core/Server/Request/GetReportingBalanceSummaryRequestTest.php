<?php
/**
 * Class Get_Reporting_Balance_Summary_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Core\Server\Request;

use Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\InvalidRequestParameterException;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\GetReportingBalanceSummary;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\HttpInterface;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

/**
 * WCPay\Core\Server\Get_Reporting_Balance_Summary_Test unit tests.
 */
class GetReportingBalanceSummaryRequestTest extends WooPaymentsUnitTestCase {
	/**
	 * Mock WC_Payments_API_Client.
	 *
	 * @var ApiClient|\PHPUnit\Framework\MockObject\MockObject
	 */
	private $mock_api_client;

	/**
	 * Mock WC_Payments_Http_Interface.
	 *
	 * @var HttpInterface|\PHPUnit\Framework\MockObject\MockObject
	 */
	private $mock_wc_payments_http_client;

	/**
	 * Sets up the test case.
	 *
	 * @return void
	 */
	public function set_up() {
		parent::set_up();

		$this->mock_api_client              = $this->createMock( ApiClient::class );
		$this->mock_wc_payments_http_client = $this->createMock( HttpInterface::class );
	}

	public function test_get_reporting_balance_summary_request_uses_balance_summary_endpoint() {
		$request = new GetReportingBalanceSummary( $this->mock_api_client, $this->mock_wc_payments_http_client );

		$this->assertSame( 'GET', $request->get_method() );
		$this->assertSame( ApiClient::REPORTING_API . '/balance_summary', $request->get_api() );
		$this->assertSame( 'wcpay_get_reporting_balance_summary_request', $request->get_hook() );
	}

	public function test_get_reporting_balance_summary_request_sets_query_params() {
		$request = new GetReportingBalanceSummary( $this->mock_api_client, $this->mock_wc_payments_http_client );

		$request->set_date_start( '2024-03-01T00:00:00.000Z' );
		$request->set_date_end( '2024-03-31T23:59:59.999Z' );
		$request->set_currency( 'USD' );

		$this->assertSame(
			[
				'date_start' => '2024-03-01T00:00:00.000Z',
				'date_end'   => '2024-03-31T23:59:59.999Z',
				'currency'   => 'usd',
			],
			$request->get_params()
		);
	}

	public function test_get_reporting_balance_summary_request_rejects_invalid_currency() {
		$request = new GetReportingBalanceSummary( $this->mock_api_client, $this->mock_wc_payments_http_client );

		$this->expectException( InvalidRequestParameterException::class );

		$request->set_currency( 'usd1' );
	}

	public function test_get_reporting_balance_summary_request_throws_when_currency_is_missing() {
		$request = new GetReportingBalanceSummary( $this->mock_api_client, $this->mock_wc_payments_http_client );

		$request->set_date_start( '2024-03-01T00:00:00.000Z' );
		$request->set_date_end( '2024-03-31T23:59:59.999Z' );
		// Intentionally omit set_currency() — the REQUIRED_PARAMS guard in the
		// base class should refuse to dispatch this request.

		$this->expectException( InvalidRequestParameterException::class );
		$this->expectExceptionMessageMatches( '/Missing parameter\(s\).*currency/' );

		$request->get_params();
	}

	/**
	 * @dataProvider invalid_date_setter_provider
	 *
	 * @param string $setter Setter method.
	 */
	public function test_get_reporting_balance_summary_request_rejects_invalid_dates( string $setter ) {
		$request = new GetReportingBalanceSummary( $this->mock_api_client, $this->mock_wc_payments_http_client );

		$this->expectException( InvalidRequestParameterException::class );

		$request->{$setter}( 'March 1, 2024' );
	}

	public function invalid_date_setter_provider(): array {
		return [
			'date_start' => [ 'set_date_start' ],
			'date_end'   => [ 'set_date_end' ],
		];
	}
}
