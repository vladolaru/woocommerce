<?php
/**
 * Class LoggerTest
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Logging;

use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use WC_Logger;
use Exception;
use Automattic\WooCommerce\Internal\WooPayments\Core\Mode;
use Automattic\WooCommerce\Internal\WooPayments\Logging\Logger;
use PHPUnit\Framework\MockObject\MockObject;

use Automattic\WooCommerce\Internal\WooPayments\LoggerContext;

/**
 * Internal Logger tests.
 *
 */
class LoggerTest extends WooPaymentsUnitTestCase {
	/**
	 * Holds the logger, which will be tested.
	 *
	 * @var Logger
	 */
	private $sut;

	/**
	 * Holds the underlying WC_Logger
	 *
	 * @var WC_Logger&MockObject
	 */
	private $mock_wc_logger;

	/**
	 * Holds the Mode class
	 *
	 * @var Mode&MockObject
	 */
	private $mode;

	/**
	 * Sets up the logger.
	 */
	public function setUp(): void {
		$this->capture_option_cache( 'woocommerce_woocommerce_payments_settings' );
		parent::setUp();

		/** @var WC_Logger&MockObject $wc_logger */
		$wc_logger = $this->createMock( WC_Logger::class );
		/** @var Mode&MockObject $mode */
		$mode = $this->createMock( Mode::class );

		$this->mock_wc_logger = $wc_logger;
		$this->mode           = $mode;
		$this->sut            = new Logger( $wc_logger, $mode );
	}

	/**
	 * Test log method of the Logger class.
	 */
	public function test_log_success() {
		$this->mode->method( 'is_dev' )->willReturn( false );
		$this->restore_captured_option_cache_on_tear_down();
		update_option( 'woocommerce_woocommerce_payments_settings', [ 'enable_logging' => 'yes' ] );

		$previous_context = LoggerContext::get_context();
		LoggerContext::set_value( 'request_area', 'checkout' );
		LoggerContext::set_value( 'operation', 'payment' );

		try {
			$this->mock_wc_logger
				->expects( $this->once() )
				->method( 'log' )
				->with(
					'info',
					'Test Log 1',
					$this->callback(
						static function ( array $context ): bool {
							return 'woopayments' === ( $context['source'] ?? null )
								&& 'checkout' === ( $context['request_area'] ?? null )
								&& 'capture' === ( $context['operation'] ?? null )
								&& 'ch_123' === ( $context['charge_id'] ?? null );
						}
					)
				);
			$this->sut->log(
				'Test Log 1',
				'info',
				[
					'source'    => 'caller-source',
					'operation' => 'capture',
					'charge_id' => 'ch_123',
				]
			);
		} finally {
			LoggerContext::set_value( 'request_area', $previous_context['request_area'] ?? null );
			LoggerContext::set_value( 'operation', $previous_context['operation'] ?? null );
		}
	}

	/**
	 * Logging stays disabled outside development mode when the merchant opts out.
	 */
	public function test_log_failure() {
		$this->mode->method( 'is_dev' )->willReturn( false );
		$this->restore_captured_option_cache_on_tear_down();
		update_option( 'woocommerce_woocommerce_payments_settings', [ 'enable_logging' => 'no' ] );

		$this->mock_wc_logger
			->expects( $this->never() )
			->method( 'log' );

		$this->sut->log( 'Test Log 1' );
	}

	/**
	 * Test logging at different log levels using the Logger.
	 *
	 * @dataProvider provider_log_levels
	 */
	public function test_log_levels( $method_name, $log_level ) {
		$this->mode->method( 'is_dev' )->willReturn( true );
		$this->mock_wc_logger
			->expects( $this->once() )
			->method( 'log' )
			->with( $log_level, 'Test Log 1' );
		$this->sut->{$method_name}( 'Test Log 1' );
	}

	/**
	 * Data provider for test_log_levels.
	 */
	public function provider_log_levels() {
		return [
			// The second column is the severity WooCommerce receives for each logger method.
			[ 'emergency', 'emergency' ],
			[ 'alert', 'alert' ],
			[ 'critical', 'critical' ],
			[ 'error', 'error' ],
			[ 'warning', 'warning' ],
			[ 'notice', 'notice' ],
			[ 'info', 'info' ],
			[ 'debug', 'debug' ],
		];
	}

	/**
	 * Test that the can_log method of the Logger class returns true when the mode is dev.
	 */
	public function test_can_log_dev_mode() {
		$this->mode->expects( $this->once() )
			->method( 'is_dev' )
			->willReturn( true );
		$this->assertTrue( $this->sut->can_log() );
	}

	/**
	 * Test that the can_log method of the Logger class returns false when the mode throws an exception.
	 */
	public function test_can_log_exception() {
		$this->mode->expects( $this->once() )
			->method( 'is_dev' )
			->willThrowException( new Exception() );
		$this->assertFalse( $this->sut->can_log() );
	}

	/**
	 * Test that the can_log method of the Logger class returns false when the gateway option is not set.
	 */
	public function test_can_log_no_option() {
		$this->mode->expects( $this->once() )
			->method( 'is_dev' )
			->willReturn( false );
		$this->restore_captured_option_cache_on_tear_down();
		update_option( 'woocommerce_woocommerce_payments_settings', [] );
		$this->assertFalse( $this->sut->can_log() );
	}

	/**
	 * Test that the can_log method of the Logger class returns false when the gateway option is set to 'no'.
	 */
	public function test_can_log_disabled() {
		$this->mode->expects( $this->once() )
			->method( 'is_dev' )
			->willReturn( false );
		$this->restore_captured_option_cache_on_tear_down();
		update_option( 'woocommerce_woocommerce_payments_settings', [ 'enable_logging' => 'no' ] );
		$this->assertFalse( $this->sut->can_log() );
	}

	/**
	 * Logging is enabled at the default level after the merchant opts in.
	 */
	public function test_log_uses_info_by_default_when_enabled() {
		$this->mode->expects( $this->once() )
			->method( 'is_dev' )
			->willReturn( false );
		$this->restore_captured_option_cache_on_tear_down();
		update_option( 'woocommerce_woocommerce_payments_settings', [ 'enable_logging' => 'yes' ] );
		$this->mock_wc_logger
			->expects( $this->once() )
			->method( 'log' )
			->with( 'info', 'Default level' );

		$this->sut->log( 'Default level' );
	}
}
