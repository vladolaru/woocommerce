<?php
/**
 * Class Onboarding_Experiment_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments;

use Automattic\WooCommerce\Internal\WooPayments\ExperimentalAbtest;
use Automattic\WooCommerce\Internal\WooPayments\OnboardingExperiment;

/**
 * WCPay\Onboarding_Experiment unit tests.
 */
class WooPaymentsOnboardingExperimentTest extends WooPaymentsUnitTestCase {

	/**
	 * @var int
	 */
	private $user_id;

	public function set_up() {
		parent::set_up();

		$this->user_id = self::factory()->user->create( [ 'role' => 'administrator' ] );
		wp_set_current_user( $this->user_id );
	}

	public function tear_down() {
		delete_user_meta( $this->user_id, OnboardingExperiment::USER_META_VARIATION_KEY );
		delete_user_meta( $this->user_id, OnboardingExperiment::USER_META_ANON_ID_KEY );
		parent::tear_down();
	}

	public function test_get_variation_returns_cached_user_meta_without_hitting_abtest() {
		update_user_meta( $this->user_id, OnboardingExperiment::USER_META_VARIATION_KEY, 'treatment' );

		$abtest = $this->createMock( ExperimentalAbtest::class );
		$abtest->expects( $this->never() )->method( 'get_variation' );

		$experiment = new OnboardingExperiment( $abtest );

		$this->assertSame( 'treatment', $experiment->get_variation() );
	}

	public function test_get_variation_fetches_from_abtest_and_persists_to_user_meta() {
		$abtest = $this->createMock( ExperimentalAbtest::class );
		$abtest->expects( $this->once() )
			->method( 'get_variation' )
			->with( OnboardingExperiment::EXPERIMENT_NAME )
			->willReturn( 'treatment' );

		$experiment = new OnboardingExperiment( $abtest );

		$this->assertSame( 'treatment', $experiment->get_variation() );
		$this->assertSame( 'treatment', get_user_meta( $this->user_id, OnboardingExperiment::USER_META_VARIATION_KEY, true ) );
	}

	public function test_get_variation_returns_transient_control_without_persisting_when_abtest_returns_null() {
		$abtest = $this->createMock( ExperimentalAbtest::class );
		$abtest->method( 'get_variation' )->willReturn( null );

		$experiment = new OnboardingExperiment( $abtest );

		$this->assertSame( 'control', $experiment->get_variation() );
		$this->assertSame( '', get_user_meta( $this->user_id, OnboardingExperiment::USER_META_VARIATION_KEY, true ) );
	}

	public function test_get_variation_returns_transient_control_without_persisting_when_abtest_returns_empty_string() {
		$abtest = $this->createMock( ExperimentalAbtest::class );
		$abtest->method( 'get_variation' )->willReturn( '' );

		$experiment = new OnboardingExperiment( $abtest );

		$this->assertSame( 'control', $experiment->get_variation() );
		$this->assertSame( '', get_user_meta( $this->user_id, OnboardingExperiment::USER_META_VARIATION_KEY, true ) );
	}

	public function test_get_variation_returns_transient_control_without_persisting_when_abtest_returns_unknown_arm() {
		$abtest = $this->createMock( ExperimentalAbtest::class );
		$abtest->method( 'get_variation' )->willReturn( 'experimental_arm_v2' );

		$experiment = new OnboardingExperiment( $abtest );

		$this->assertSame( 'control', $experiment->get_variation() );
		$this->assertSame( '', get_user_meta( $this->user_id, OnboardingExperiment::USER_META_VARIATION_KEY, true ) );
	}

	public function test_get_variation_retries_abtest_after_transient_failure() {
		$abtest = $this->createMock( ExperimentalAbtest::class );
		$abtest->expects( $this->exactly( 2 ) )
			->method( 'get_variation' )
			->willReturnOnConsecutiveCalls( null, 'treatment' );

		$experiment = new OnboardingExperiment( $abtest );

		$this->assertSame( 'control', $experiment->get_variation() );
		$this->assertSame( 'treatment', $experiment->get_variation() );
		$this->assertSame( 'treatment', get_user_meta( $this->user_id, OnboardingExperiment::USER_META_VARIATION_KEY, true ) );
	}

	public function test_get_variation_without_logged_in_user_falls_back_to_control_without_persisting() {
		wp_set_current_user( 0 );

		$abtest = $this->createMock( ExperimentalAbtest::class );
		$abtest->method( 'get_variation' )->willReturn( null );

		$experiment = new OnboardingExperiment( $abtest );

		$this->assertSame( 'control', $experiment->get_variation() );
		$this->assertSame( '', get_user_meta( $this->user_id, OnboardingExperiment::USER_META_VARIATION_KEY, true ) );
	}
}
