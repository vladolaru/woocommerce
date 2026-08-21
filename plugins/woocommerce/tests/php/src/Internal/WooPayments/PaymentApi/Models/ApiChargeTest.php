<?php
/**
 * Class WC_Payments_API_Charge_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\PaymentApi\Models;

use Automattic\WooCommerce\Internal\WooPayments\Constants\CountryCode;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\Models\ApiCharge;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use DateTime;

/**
 * WC_Payments_API_Charge unit tests.
 */
class ApiChargeTest extends WooPaymentsUnitTestCase {
	public function test_payments_api_charge_model_serializes_correctly() {
		$created  = new DateTime();
		$expected = [
			'id'                     => 'ch_mock',
			'amount'                 => 1500,
			'created'                => $created->getTimestamp(),
			'payment_method_details' => [
				'type' => 'card',
				'card' => [
					'brand'       => 'visa',
					'checks'      => [
						'address_line1_check'       => null,
						'address_postal_code_check' => null,
						'cvc_check'                 => null,
					],
					'country'     => CountryCode::UNITED_STATES,
					'exp_month'   => 1,
					'exp_year'    => 2022,
					'fingerprint' => 'mock',
					'funding'     => 'credit',
					'last4'       => '4242',
					'networks'    => [
						'available' => [],
						'preferred' => null,
					],
					'wallet'      => null,
				],
			],
			'payment_method'         => 'pm_mock',
			'amount_captured'        => 1500,
			'amount_refunded'        => 0,
			'application_fee_amount' => 113,
			'balance_transaction'    => [
				'amount'   => 1500,
				'currency' => 'usd',
				'fee'      => 113,
			],
			'billing_details'        => [],
			'currency'               => 'usd',
			'dispute'                => [],
			'disputed'               => null,
			'disputes'               => null,
			'order'                  => [
				'number' => 123,
				'url'    => 'https://example.com/order/123',
			],
			'outcome'                => [
				'risk_level' => 'normal',
			],
			'paid'                   => true,
			'paydown'                => [],
			'payment_intent'         => 'pi_mock',
			'captured'               => true,
			'refunded'               => false,
			'refunds'                => [
				'data' => [],
			],
			'status'                 => 'succeeded',
			'fee_breakdown_v1'       => null,
		];

		$charge = new ApiCharge(
			$expected['id'],
			$expected['amount'],
			$created,
			$expected['payment_method_details'],
			$expected['payment_method'],
			$expected['amount_captured'],
			$expected['amount_refunded'],
			$expected['application_fee_amount'],
			$expected['balance_transaction'],
			$expected['billing_details'],
			$expected['currency'],
			$expected['dispute'],
			$expected['disputed'],
			$expected['order'],
			$expected['outcome'],
			$expected['paid'],
			$expected['paydown'],
			$expected['payment_intent'],
			$expected['refunded'],
			$expected['refunds'],
			$expected['status']
		);

		$charge->set_captured( $expected['captured'] );

		$this->assertEquals( $expected, $charge->jsonSerialize() );
	}

	public function test_payments_api_charge_model_carries_multiple_disputes() {
		$created  = new DateTime();
		$disputes = [
			[
				'id'     => 'dp_mock_1',
				'amount' => 1500,
				'status' => 'needs_response',
			],
			[
				'id'     => 'dp_mock_2',
				'amount' => 500,
				'status' => 'under_review',
			],
		];

		$charge = new ApiCharge(
			'ch_mock',
			1500,
			$created,
			[],
			'pm_mock',
			1500,
			0,
			113,
			[],
			[],
			'usd',
			[ 'id' => 'dp_mock_1' ],
			true,
			[],
			[],
			true,
			[],
			'pi_mock',
			false,
			[ 'data' => [] ],
			'succeeded',
			$disputes
		);

		$expected_disputes = [
			[
				'id'     => 'dp_mock_1',
				'amount' => 1500,
				'status' => 'needs_response',
			],
			[
				'id'     => 'dp_mock_2',
				'amount' => 500,
				'status' => 'under_review',
			],
		];

		$this->assertSame( $expected_disputes, $charge->get_disputes() );

		$serialized = $charge->jsonSerialize();

		$this->assertSame( $expected_disputes, $serialized['disputes'] );

		$this->assertSame( [ 'id' => 'dp_mock_1' ], $serialized['dispute'] );

		$this->assertTrue( $serialized['disputed'] );
	}
}
