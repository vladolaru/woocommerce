<?php
/**
 * Class Base_Constant_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Constants;

use Automattic\WooCommerce\Internal\WooPayments\Constants\PaymentMethod;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;

/**
 * Base_Constant unit tests.
 */
class BaseConstantTest extends WooPaymentsUnitTestCase {

	public function test_base_constant_retun_single_object_for_multiple_same_static_calls() {
		$instance_1 = PaymentMethod::BASC();
		$instance_2 = PaymentMethod::BASC();
		$this->assertTrue( $instance_1 === $instance_2 );
	}
	public function test_base_constant_will_create_constant() {
		$class = PaymentMethod::BASC();
		$this->assertInstanceOf( PaymentMethod::class, $class );
		$this->assertSame( $class->get_value(), 'BASC' );
		$this->assertSame( (string) $class, 'bacs_debit' );
		$this->assertSame( wp_json_encode( $class ), '"bacs_debit"' );
	}
	public function test_base_constant_equals_function_will_return_true_if_classes_are_same_type_and_value() {
		$class_a = PaymentMethod::BASC();
		$class_b = PaymentMethod::BASC();
		$this->assertTrue( $class_a->equals( $class_b ) );
	}

	public function test_base_constant_equals_function_will_return_false_if_classes_are_not_same_type_or_value() {
		$class_a = PaymentMethod::BASC();
		$class_b = PaymentMethod::SEPA();
		$this->assertFalse( $class_a->equals( $class_b ) );
	}
	public function test_base_constant_equals_function_will_return_false_if_passed_argument_is_not_instance_of_base_class() {
		$class_a = PaymentMethod::BASC();
		$class_b = new class() {

		};
		$this->assertFalse( $class_a->equals( $class_b ) );
	}

	public function test_exception_will_be_thrown_if_constant_not_exist_in_class() {
		$this->expectException( \InvalidArgumentException::class );
		PaymentMethod::FOO();
	}

	public function test_class_will_return_const_name_if_searched_by_correct_const_value() {
		$name = PaymentMethod::search( 'bacs_debit' );
		$this->assertSame( $name, 'BASC' );
	}

	public function test_class_will_throw_exception_if_searched_by_value_that_does_not_exist() {
		$this->expectException( \InvalidArgumentException::class );
		PaymentMethod::search( 'foo' );
	}
}
