<?php
/**
 * Class WC_Payments_Admin_Notices_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Admin\AttachRate;

use Automattic\WooCommerce\Internal\WooPayments\Account;
use Automattic\WooCommerce\Internal\WooPayments\Admin\AttachRate\AbstractAdminNotice;
use Automattic\WooCommerce\Internal\WooPayments\Admin\AttachRate\AdminNotices;
use Automattic\WooCommerce\Internal\WooPayments\Admin\AttachRate\OneAndDoneNotice;
use Automattic\WooCommerce\Internal\WooPayments\Admin\AttachRate\PostKycActivationNotice;
use Automattic\WooCommerce\Internal\WooPayments\Gateway;
use Automattic\WooCommerce\Internal\WooPayments\OrderService;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use ReflectionClass;

/**
 * WC_Payments_Admin_Notices coordinator unit tests.
 *
 * The class itself owns no notice-specific logic; per-notice behaviour is
 * tested against each WC_Payments_Abstract_Admin_Notice subclass directly.
 * This file just locks in the coordinator contract: it dispatches
 * init_hooks() / init_global_hooks() to every registered notice.
 */
class AdminNoticesTest extends WooPaymentsUnitTestCase {

	/**
	 * Coordinators built during the test. tear_down() iterates each one and
	 * removes every callback init_hooks() / init_global_hooks() can register
	 * for its notices — not just the ones the test happened to assert on —
	 * so untracked hooks (handle_cta, register_script, snooze_notice, etc.)
	 * don't leak into the next test and cause order-dependent failures.
	 *
	 * @var AdminNotices[]
	 */
	private $coordinators = [];

	public function tear_down(): void {
		foreach ( $this->coordinators as $coordinator ) {
			foreach ( $this->get_coordinator_notices( $coordinator ) as $notice ) {
				$this->remove_notice_hooks( $notice );
			}
		}
		$this->coordinators = [];
		parent::tear_down();
	}

	public function test_init_global_hooks_dispatches_to_each_notice(): void {
		$coordinator = $this->make_coordinator();
		$notices     = $this->get_coordinator_notices( $coordinator );

		$coordinator->init_global_hooks();

		// One-and-done registers three order-completion invalidators.
		$one_and_done = $this->find_notice( $notices, OneAndDoneNotice::class );
		foreach ( [ 'woocommerce_payment_complete', 'woocommerce_order_status_completed', 'woocommerce_order_status_processing' ] as $tag ) {
			$this->assert_action_registered( $tag, [ $one_and_done, 'invalidate_cache_on_order' ] );
		}

		// Post-KYC registers the first-live-sale invalidator.
		$post_kyc = $this->find_notice( $notices, PostKycActivationNotice::class );
		$this->assert_action_registered(
			'add_option_' . OrderService::HAS_LIVE_SALE_OPTION,
			[ $post_kyc, 'invalidate_cache' ]
		);
	}

	public function test_init_hooks_dispatches_to_each_notice(): void {
		$coordinator = $this->make_coordinator();
		$notices     = $this->get_coordinator_notices( $coordinator );

		$coordinator->init_hooks();

		// Every notice registers hide_notice on admin_init via the base class.
		foreach ( $notices as $notice ) {
			$this->assert_action_registered( 'admin_init', [ $notice, 'hide_notice' ] );
		}

		// Post-KYC additionally registers the account_refreshed invalidator.
		$post_kyc = $this->find_notice( $notices, PostKycActivationNotice::class );
		$this->assert_action_registered( 'woocommerce_payments_account_refreshed', [ $post_kyc, 'invalidate_cache' ] );
	}

	/**
	 * Asserts a specific callback is registered on a hook. Uses the specific
	 * `[$object, 'method']` callable form rather than `has_action( $tag )`,
	 * which would return any callback registered on the tag (false positives
	 * when WC core or other plugins share the hook).
	 *
	 * @param string   $tag      Hook tag.
	 * @param callable $callback Specific callback to assert is registered.
	 * @return void
	 */
	private function assert_action_registered( string $tag, callable $callback ): void {
		$this->assertNotFalse(
			has_action( $tag, $callback ),
			"Expected callback to be registered on hook '$tag'."
		);
	}

	/**
	 * Removes every callback init_hooks() / init_global_hooks() can register
	 * for a notice. `remove_action()` is idempotent for unregistered callbacks,
	 * so this is safe to call regardless of which init_* the test exercised.
	 *
	 * Kept in sync by hand with the production hook registrations in
	 * WC_Payments_Abstract_Admin_Notice::init_hooks() and the per-subclass
	 * overrides.
	 *
	 * @param AbstractAdminNotice $notice Notice instance.
	 * @return void
	 */
	private function remove_notice_hooks( AbstractAdminNotice $notice ): void {
		// Base init_hooks() registrations.
		remove_action( 'admin_init', [ $notice, 'hide_notice' ] );
		remove_action( 'admin_init', [ $notice, 'snooze_notice' ] );
		remove_action( 'admin_init', [ $notice, 'handle_cta' ] );
		remove_action( 'admin_enqueue_scripts', [ $notice, 'register_script' ], 9 );
		remove_action( 'admin_enqueue_scripts', [ $notice, 'enqueue_script' ] );

		// Subclass-specific registrations.
		if ( $notice instanceof OneAndDoneNotice ) {
			remove_action( 'woocommerce_payment_complete', [ $notice, 'invalidate_cache_on_order' ] );
			remove_action( 'woocommerce_order_status_completed', [ $notice, 'invalidate_cache_on_order' ] );
			remove_action( 'woocommerce_order_status_processing', [ $notice, 'invalidate_cache_on_order' ] );
		}
		if ( $notice instanceof PostKycActivationNotice ) {
			remove_action( 'woocommerce_payments_account_refreshed', [ $notice, 'invalidate_cache' ] );
			remove_action(
				'add_option_' . OrderService::HAS_LIVE_SALE_OPTION,
				[ $notice, 'invalidate_cache' ]
			);
		}
	}

	/**
	 * Reflects into the coordinator's private $notices array so the tests can
	 * bind their assertions to the actual instances the coordinator created
	 * (and tear_down() can remove the same callbacks afterwards).
	 *
	 * @param AdminNotices $coordinator Coordinator instance.
	 * @return AbstractAdminNotice[]
	 */
	private function get_coordinator_notices( AdminNotices $coordinator ): array {
		$reflection = new ReflectionClass( $coordinator );
		$property   = $reflection->getProperty( 'notices' );
		$property->setAccessible( true );
		return $property->getValue( $coordinator );
	}

	/**
	 * Returns the first notice in the array that's an instance of the given
	 * class. Fails the test if none is found — that itself indicates the
	 * coordinator isn't registering the expected notice.
	 *
	 * @param AbstractAdminNotice[] $notices    Notices from the coordinator.
	 * @param string                              $class_name Expected concrete class name.
	 * @return AbstractAdminNotice
	 */
	private function find_notice( array $notices, string $class_name ): AbstractAdminNotice {
		foreach ( $notices as $notice ) {
			if ( $notice instanceof $class_name ) {
				return $notice;
			}
		}
		$this->fail( "Coordinator does not contain a $class_name instance." );
	}

	private function make_coordinator(): AdminNotices {
		$mock_gateway         = $this->getMockBuilder( Gateway::class )
			->disableOriginalConstructor()
			->getMock();
		$mock_account         = $this->getMockBuilder( Account::class )
			->disableOriginalConstructor()
			->getMock();
		$coordinator          = new AdminNotices( $mock_gateway, $mock_account );
		$this->coordinators[] = $coordinator;
		return $coordinator;
	}
}
