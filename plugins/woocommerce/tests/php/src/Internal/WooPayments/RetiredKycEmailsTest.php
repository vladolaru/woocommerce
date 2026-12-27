<?php
/**
 * Regression tests for retired first-sale reminders.
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments;

use Automattic\WooCommerce\Internal\WooPayments\DatabaseCache;
use ActionScheduler;
use ActionScheduler_QueueRunner;
use Automattic\WooCommerce\Internal\WooPayments\Account;
use Automattic\WooCommerce\Internal\WooPayments\WooPayments;
use ReflectionProperty;

/**
 * The retired reminders are neither registered nor scheduled, and residual jobs send nothing.
 */
class RetiredKycEmailsTest extends WooPaymentsUnitTestCase {

	public function test_recording_kyc_no_longer_schedules_emails(): void {
		delete_option( 'wcpay_kyc_completion_date' );
		delete_option( 'wcpay_post_kyc_activation_emails_scheduled' );

		add_option( 'wcpay_kyc_completion_date', time() );

		foreach ( [ 7, 14, 30 ] as $stage ) {
			$this->assertFalse( as_has_scheduled_action( 'wcpay_post_kyc_activation_email_send', [ $stage ], 'woocommerce-payments' ) );
		}
	}

	public function test_email_is_not_registered_in_woocommerce(): void {
		/** This filter is documented in WooCommerce's WC_Emails::init(). */
		$emails = apply_filters( 'woocommerce_email_classes', [] );

		$this->assertArrayNotHasKey( 'WC_Payments_Email_Post_Kyc_Activation', $emails );
		$this->assertArrayHasKey( 'WC_Payments_Email_IPP_Receipt', $emails );
	}

	public function test_residual_action_completes_without_sending(): void {
		delete_option( 'wcpay_post_kyc_activation_email_sent_stages' );
		$action_id = as_schedule_single_action( time() - 60, 'wcpay_post_kyc_activation_email_send', [ 7 ], 'woocommerce-payments' );
		$this->assertGreaterThan( 0, $action_id );

		// The account service retains the cache whose refresh Action Scheduler disables.
		$account_cache = new ReflectionProperty( Account::class, 'database_cache' );
		$account_cache->setAccessible( true );
		$cache = $account_cache->getValue( WooPayments::get_account_service() );

		$refresh_disabled = new ReflectionProperty( DatabaseCache::class, 'refresh_disabled' );
		$refresh_disabled->setAccessible( true );
		$original_refresh_disabled = $refresh_disabled->getValue( $cache );

		$mail_attempts       = 0;
		$record_mail_attempt = static function () use ( &$mail_attempts ): bool {
			++$mail_attempts;
			return true;
		};
		add_filter( 'pre_wp_mail', $record_mail_attempt );

		try {
			ActionScheduler_QueueRunner::instance()->process_action( $action_id, 'test' );
		} finally {
			remove_filter( 'pre_wp_mail', $record_mail_attempt );
			$refresh_disabled->setValue( $cache, $original_refresh_disabled );
		}

		$this->assertSame( 'complete', ActionScheduler::store()->get_status( $action_id ) );
		$this->assertSame( 0, $mail_attempts, 'The retired job attempted to send email.' );
		$this->assertFalse( get_option( 'wcpay_post_kyc_activation_email_sent_stages' ) );
	}
}
