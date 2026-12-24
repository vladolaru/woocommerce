<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rules;

use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Context;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Edit;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\FileReferences;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\SourceFile;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\StaticCallbacks;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar;
use PhpParser\Node\Scalar\String_;

/**
 * Renames classes in strings.
 */
final class NamesInStrings implements Rule {

	/** Functions, methods and constructors that take a class name, and the positions of those arguments. */
	private const TAKES_A_CLASS = array(
		'class_exists'           => array( 0 ),
		'interface_exists'       => array( 0 ),
		'trait_exists'           => array( 0 ),
		'method_exists'          => array( 0 ),
		'property_exists'        => array( 0 ),
		'is_a'                   => array( 1 ),
		'is_subclass_of'         => array( 0, 1 ),
		'is_callable'            => array( 0 ),
		'call_user_func'         => array( 0 ),
		'defined'                => array( 0 ),
		'constant'               => array( 0 ),
		'new ReflectionClass'    => array( 0 ),
		'new ReflectionMethod'   => array( 0 ),
		'new ReflectionProperty' => array( 0 ),
		// PHPUnit and WordPress tests. In the last four, a wrong name would fail the test, so it cannot go unnoticed.
		'getMockBuilder'         => array( 0 ),
		'createMock'             => array( 0 ),
		'createPartialMock'      => array( 0 ),
		'createStub'             => array( 0 ),
		'expectException'        => array( 0 ),
		'assertInstanceOf'       => array( 0 ),
		'assertNotInstanceOf'    => array( 0 ),
		'setExpectedDeprecated'  => array( 0 ),
		'assertSame'             => array( 0 ),
		'assertEquals'           => array( 0 ),
		'assertContains'         => array( 0 ),
		'assertNotContains'      => array( 0 ),
	);

	/** Functions and assertions whose first argument is an array key. */
	private const TAKES_A_KEY = array( 'array_key_exists', 'assertarrayhaskey', 'assertarraynothaskey' );

	/** {@inheritdoc} */
	public static function id(): string {
		return 'names-in-strings';
	}

	/** {@inheritdoc} */
	public static function purpose(): string {
		return 'Writes the new name in a string that is exactly a class name or `Class::member`, where a class name belongs: in ' . implode( ', ', array_map( static fn( string $name ): string => "`$name`", array_keys( self::TAKES_A_CLASS ) ) ) . '. Array keys and hook callbacks keep the old name, because other code looks them up by it. Anywhere else such a string stops the run. A class name inside a longer text is left alone. If that text is a heredoc or nowdoc, it can be code, so it is on the list of places that a person must correct, in the output of `import`, `port` and `rewrite`.';
	}

	/** {@inheritdoc} */
	public function edits( SourceFile $file, FileReferences $names, Context $context ): array {
		$edits   = array();
		$unclear = $context->tree->unclear;
		foreach ( $file->nodes( String_::class ) as $string ) {
			$name     = ltrim( $string->value, '\\' );
			$new      = $context->names->in_text( $name );
			$is_other = null === $new && $context->names->is_other_name( $name );
			if ( ( null === $new && ! $is_other ) || $unclear->is_listed( 'plain_texts', $file->path, $file->line( $string->getStartLine() ), $string->getStartLine() ) ) {
				continue;
			}
			if ( $is_other ) {
				$unclear->is_judged( 'plain_texts', $file, $string, 'This text is the name of a function or namespace that changes, or the beginning of a class name.' );
				continue;
			}
			$keeps = $this->keeps_old_name( $string, $names );
			if ( $keeps || ( null === $keeps && ! $unclear->is_judged( 'class_names', $file, $string, 'This text is exactly the name of a class, but the tool does not know whether it means the class here.' ) ) ) {
				continue;
			}
			$raw = $file->text( $string );
			if ( ! in_array( $raw[0], array( "'", '"' ), true ) ) {
				$unclear->add( $file, $string, 'This class name is in a heredoc or nowdoc.', 'Write it as a plain string in the extension.' );
				continue;
			}
			$new = ( '\\' === $string->value[0] ? '\\' : '' ) . $new;
			if ( '"' === $raw[0] || str_contains( $raw, '\\\\' ) ) {
				$new = str_replace( '\\', '\\\\', $new );
			}
			if ( substr( $raw, 1, -1 ) !== $new ) {
				$edits[] = new Edit( $string->getStartFilePos() + 1, $string->getEndFilePos(), $new, self::id() );
			}
		}
		$this->require_whole_names( $file, $names, $context );
		return $edits;
	}

	/**
	 * Whether a string that is a class name keeps the old one: true for array keys and hook callbacks, false where a class
	 * name belongs, null when neither is certain.
	 *
	 * @param String_        $text  The string.
	 * @param FileReferences $names What the names in the file mean.
	 */
	private function keeps_old_name( String_ $text, FileReferences $names ): ?bool {
		$around = SourceFile::parent( $text );
		if ( $around instanceof Expr\ArrayDimFetch && $around->dim === $text ) {
			return true;
		}
		if ( $around instanceof Node\ArrayItem ) {
			$array = SourceFile::parent( $around );
			if ( $around->key === $text ) {
				return true;
			}
			return $array instanceof Expr\Array_ && $array->items[0] === $around && StaticCallbacks::is_pair( $array ) ? $names->callback_reader->is_hook_callback( $array ) : null;
		}
		$call = $around instanceof Node\Arg ? SourceFile::parent( $around ) : null;
		if ( ! $call instanceof Expr\CallLike ) {
			return null;
		}
		$function = $call instanceof Expr\New_ && $call->class instanceof Name ? 'new ' . strtolower( $call->class->getLast() ) : StaticCallbacks::called( $call );
		$position = array_search( $around, $call->getRawArgs(), true );
		if ( StaticCallbacks::is_hook_call( $call ) && str_contains( $text->value, '::' ) ) {
			return true;
		}
		if ( 0 === $position && in_array( $function, self::TAKES_A_KEY, true ) ) {
			return true;
		}
		return in_array( $position, array_change_key_case( self::TAKES_A_CLASS )[ $function ] ?? array(), true ) ? false : null;
	}

	/**
	 * Notes each class name that is put together from its beginning and something else, such as `"WCPay\\$name"`,
	 * `'WC_Payments_' . $name` or `sprintf( 'WC_Payments_%s', $name )`. `__NAMESPACE__` counts too where the namespace changes.
	 *
	 * @param SourceFile     $file    The file.
	 * @param FileReferences $names   What the names in the file mean.
	 * @param Context        $context The extension, its new names and paths, and the settings.
	 */
	private function require_whole_names( SourceFile $file, FileReferences $names, Context $context ): void {
		foreach ( $file->nodes( Scalar\MagicConst\Namespace_::class ) as $constant ) {
			foreach ( $names->scopes as $scope ) {
				if ( $scope->block === $file->block_at( $constant->getStartFilePos() ) && $scope->space !== $scope->block->name ) {
					$context->tree->unclear->is_judged( 'plain_texts', $file, $constant, 'The namespace of this file changes, so what this makes changes too.' );
				}
			}
		}
		$beginnings = array();
		foreach ( $file->nodes( Scalar\InterpolatedString::class ) as $text ) {
			$beginnings[] = array( $text, $text->parts[0] instanceof Node\InterpolatedStringPart ? $text->parts[0]->value : '' );
		}
		foreach ( $file->nodes( Expr\BinaryOp\Concat::class ) as $text ) {
			$beginnings[] = array( $text, $text->left instanceof String_ ? $text->left->value : '' );
		}
		foreach ( $file->nodes( Expr\FuncCall::class ) as $call ) {
			$format       = 'sprintf' === StaticCallbacks::called( $call ) && ! $call->isFirstClassCallable() ? $call->getArgs()[0]->value ?? null : null;
			$beginnings[] = array( $call, $format instanceof String_ && str_contains( $format->value, '%' ) ? strstr( $format->value, '%', true ) : '' );
		}
		foreach ( $beginnings as [ $text, $beginning ] ) {
			$beginning = ltrim( (string) $beginning, '\\' );
			if ( $context->names->is_beginning_of_class( $beginning ) || ( $text instanceof Scalar\InterpolatedString && $context->names->is_other_name( $beginning ) ) ) {
				$context->tree->unclear->is_judged( 'plain_texts', $file, $text, 'This text puts a class name together from parts.' );
			}
		}
	}
}
