<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rules;

use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Context;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Edit;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\FileReferences;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\SourceFile;
use PhpParser\Node\Stmt;

/**
 * Makes test classes fit core's test base class, which is stricter than the one of WordPress.
 */
final class TestClasses implements Rule {

	/** The methods that core's test base declares as public. */
	private const PUBLIC_METHODS = array( 'setup', 'teardown', 'setupbeforeclass', 'teardownafterclass' );

	public const ID = 'test-classes';

	/** {@inheritdoc} */
	public static function purpose(): string {
		return 'Makes `setUp`, `tearDown`, `setUpBeforeClass` and `tearDownAfterClass` of a test public, because core\'s test base has them public and PHP then refuses anything less. A test property with the name of one in core\'s test base stops the run.';
	}

	/** {@inheritdoc} */
	public function edits( SourceFile $file, FileReferences $names, Context $context ): array {
		if ( ! str_ends_with( $context->names->test_files[ $file->path ] ?? '', 'Test' ) ) {
			return array();
		}
		$edits = array();
		foreach ( $file->nodes( Stmt\Class_::class ) as $class ) {
			foreach ( $class->getMethods() as $method ) {
				if ( $method->isProtected() && in_array( $method->name->toLowerString(), self::PUBLIC_METHODS, true ) ) {
					$start   = $method->getStartFilePos() + (int) stripos( $file->text( $method ), 'protected' );
					$edits[] = new Edit( $start, $start + strlen( 'protected' ), 'public', self::ID );
				}
			}
			foreach ( $class->getProperties() as $property ) {
				foreach ( $property->props as $item ) {
					if ( $class->extends && in_array( $item->name->toString(), $context->config->texts( 'core_test_properties' ), true ) ) {
						$context->tree->unclear->is_judged( 'test_code', $file, $property, 'Core\'s test base has a property with this name, and PHP refuses to declare it again in another way.' );
					}
				}
			}
		}
		return $edits;
	}
}
