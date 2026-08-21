<?php
/**
 * Class LoggerContextTest
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Logging;

use PHPUnit\Framework\MockObject\MockObject;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use Automattic\WooCommerce\Internal\WooPayments\Logging\LoggerContext;
use Automattic\WooCommerce\Internal\WooPayments\Logging\Logger;
use WC_Log_Levels;
use Automattic\WooCommerce\Internal\WooPayments\LoggerContext as Logger_Context;
use Automattic\WooCommerce\Internal\WooPayments\WooPayments;

/**
 * Internal Logger Context tests.
 *
 */
class LoggerContextTest extends WooPaymentsUnitTestCase {
	/**
	 * Holds the service under test, i.e. LoggerContext.
	 *
	 * @var LoggerContext&MockObject
	 */
	private $sut;

	public function setUp(): void {
		parent::setUp();

		$this->sut = new LoggerContext();
	}

	/**
	 * Test that the logger context is initialized correctly.
	 *
	 * @dataProvider provider_logger_context_applied
	 * @return void
	 */
	public function test_logger_context_applied( $setup_callback ) {
		$setup_callback( $this->sut );

		$entry_time = '2021-01-01 00:00:00 UTC';
		$timestamp  = strtotime( $entry_time );
		$message    = "Test log entry...\non two lines";
		$level      = WC_Log_Levels::INFO;

		$filtered_entry = apply_filters( // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
			'woocommerce_format_log_entry',
			$message,
			[
				'timestamp' => $timestamp,
				'level'     => $level,
				'message'   => $message,
				'context'   => [ 'source' => Logger::LOG_FILENAME ],
			]
		);

		$this->assertTrue( strpos( $filtered_entry, '2021-01-01T00:00:00+00:00 INFO' ) === 0, 'Each line starts with the timestamp and log level' );
		$this->assertTrue( preg_match( '/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}\+\d{2}:\d{2} [A-Z]+ [a-f0-9]+-(\d{4}) /', $filtered_entry, $matches ) === 1, 'Each line contains timestamp, log level, request identifier and entry number' );
		$entry_number = (int) ltrim( $matches[1], '0' );
		$this->assertTrue( $entry_number > 0, 'Entry number is a positive integer' );
	}

	/**
	 * Data provider for test_logger_context_applied.
	 *
	 * @return array
	 */
	public function provider_logger_context_applied() {
		return [
			[
				function ( $instance ) {
						$instance->init_hooks();
						$instance->set_value( 'foo', 'bar' );
				},
			],
			[
				function ( $_unused_instance ) {
					wcpay_get_container()->get( LoggerContext::class )->init_hooks();
					Logger_Context::set_value( 'foo', 'bar' );
				},
			],
			[
				function ( $instance ) {
						$instance->init_hooks();
						$instance->set_value( 'foo', 'bar' );
						// Set a value to be removed.
						$instance->set_value( 'baz', 'qux' );
						$instance->set_value( 'baz', null );
				},
			],
			[
				function ( $instance ) {
						$instance->init_hooks();
						$instance->init_hooks();
						$instance->set_value( 'foo', 'bar' );
				},
			],
		];
	}

	/**
	 * Test that logger filters are not active for other log sources.
	 *
	 * @return void
	 */
	public function test_logger_context_not_applied() {
		$this->sut->init_hooks();

		$entry_time = '2021-01-01 00:00:00 UTC';
		$timestamp  = strtotime( $entry_time );
		$message    = "Test log entry...\non two lines";
		$level      = WC_Log_Levels::INFO;

		$this->sut->set_value( 'foo', 'bar' );

		$filtered_entry = apply_filters( // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
			'woocommerce_format_log_entry',
			$message,
			[
				'timestamp' => $timestamp,
				'level'     => $level,
				'message'   => $message,
				'context'   => [],
			]
		);

		$this->assertSame( $message, $filtered_entry, 'Filtered entry is the same as the original message' );

		$filtered_entry = apply_filters( // phpcs:ignore WooCommerce.Commenting.CommentHooks.MissingHookComment
			'woocommerce_format_log_entry',
			$message,
			[
				'timestamp' => $timestamp,
				'level'     => $level,
				'message'   => $message,
			]
		);

		$this->assertSame( $message, $filtered_entry, 'Filtered entry is the same as the original message' );
	}

	/**
	 * Test that the logger context is initialized correctly.
	 *
	 * @return void
	 */
	public function test_logger_context_init() {
		WooPayments::mode()->test();

		$context = $this->sut->get_context();

		$this->assertSame( 'test', $context['WOOPAYMENTS_MODE'] );
		$this->assertTrue( isset( $context['WP_USER'] ) );
		$this->assertTrue( isset( $context['HTTP_REFERER'] ) );
		$this->assertTrue( isset( $context['HTTP_USER_AGENT'] ) );
		$this->assertTrue( isset( $context['REQUEST_URI'] ) );
		$this->assertTrue( isset( $context['DOING_AJAX'] ) );
		$this->assertTrue( isset( $context['DOING_CRON'] ) );
		$this->assertTrue( isset( $context['WP_CLI'] ) );
	}
}
