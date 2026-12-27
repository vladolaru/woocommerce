<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rules;

use Automattic\WooCommerce\WooPaymentsPort\Rewrite\ClassDeclaration;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Context;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\DeletedLines;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Edit;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\FileReferences;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\PhpName;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\SourceFile;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;

/**
 * Takes the use of a class that core leaves out from the code that core carries.
 */
final class LeftOutClasses implements Rule {

	public const ID = 'left-out-classes';

	/** What is wrong, before the names. */
	private const WHY = 'names a class that core leaves out: ';

	/** {@inheritdoc} */
	public static function purpose(): string {
		return 'Core leaves out some classes on purpose: `config/layout.json` lists their files. For each place where carried code uses one, `left_out_classes` in `config/exceptions.json` has the lines of the extension and what core has instead, which can be nothing. A use without a row stops the run. The name in a comment, or in an import that nothing needs, is listed for a person.';
	}

	/** {@inheritdoc} */
	public function edits( SourceFile $file, FileReferences $names, Context $context ): array {
		$edits   = array();
		$deleted = new DeletedLines( $file );
		foreach ( $context->tree->unclear->exceptions->rows( 'left_out_classes' ) as $row ) {
			$lines = $row->texts( 'lines' );
			$place = $row->text( 'file' ) === $file->path ? self::find( $file->code, $lines ) : null;
			if ( null === $place ) {
				continue;
			}
			if ( ! self::named( implode( "\n", $lines ), $context ) ) {
				throw new Stopped( "config/exceptions.json: a row of \"left_out_classes\" for $file->path names no class that core leaves out. The list is only for those. Its lines begin with: $lines[0]" );
			}
			[ $start, $end, $indent ] = $place;
			if ( $row->texts( 'instead' ) ) {
				$text    = implode( '', array_map( static fn( string $line ): string => ( '' === $line ? '' : $indent . $line ) . "\n", $row->texts( 'instead' ) ) );
				$edits[] = new Edit( $start, $end, $text, self::ID, true );
			} else {
				$deleted->delete( $start + strlen( $indent ), $end - 2 );
			}
		}
		// From the line break above instead of the one below: an import that another rule adds goes right behind the last `use`,
		// and must not go with it.
		$whole = array_map( static fn( Edit $edit ): Edit => new Edit( $edit->start - 1, $edit->end - 1, '', self::ID ), $deleted->edits( self::ID ) );
		return array( ...$edits, ...$whole );
	}

	/**
	 * Whether this rule changes the text at a position, so that nothing of it is left in core.
	 *
	 * @param list<Edit> $edits    What the rules change in the file.
	 * @param int        $position Byte position.
	 */
	public static function covers( array $edits, int $position ): bool {
		return array() !== array_filter( $edits, static fn( Edit $edit ): bool => self::ID === $edit->rule && $edit->start <= $position && $position < $edit->end );
	}

	/**
	 * The lines of a file that still name such a class.
	 *
	 * @param SourceFile $file    The file.
	 * @param list<Edit> $edits   What the rules change in it.
	 * @param Context    $context The extension, its new names and paths, and the settings.
	 * @return list<array{file: string, line: int, code: string, why: string}>
	 */
	public static function left( SourceFile $file, array $edits, Context $context ): array {
		$found    = array();
		$position = 0;
		foreach ( self::named( $file->code, $context ) ? explode( "\n", $file->code ) : array() as $number => $line ) {
			$named = self::covers( $edits, $position ) ? array() : self::named( $line, $context );
			if ( $named ) {
				$found[] = array(
					'file' => $file->path,
					'line' => $number + 1,
					'code' => trim( $line ),
					'why'  => self::WHY . implode( ', ', $named ),
				);
			}
			$position += strlen( $line ) + 1;
		}
		return $found;
	}

	/**
	 * The classes that core leaves out and that a text names.
	 *
	 * @param string  $text    The text.
	 * @param Context $context The extension, its new names and paths, and the settings.
	 * @return list<string>
	 */
	private static function named( string $text, Context $context ): array {
		$names = array_map( static fn( ClassDeclaration $declared ): string => PhpName::short( $declared->name ), array_values( $context->tree->left_out ) );
		return array_values( array_filter( $names, static fn( string $name ): bool => 1 === preg_match( "/\\b$name\\b/", $text ) ) );
	}

	/**
	 * The first place where these lines follow each other, whatever their indentation.
	 *
	 * @param string       $code  The source text.
	 * @param list<string> $lines The lines, without the space around them.
	 * @return array{int, int, string}|null First byte, first byte after them, and the indentation of the first line.
	 */
	private static function find( string $code, array $lines ): ?array {
		$pattern = implode( '\n', array_map( static fn( string $line ): string => '[ \t]*' . preg_quote( $line, '~' ) . '[ \t]*', $lines ) );
		if ( ! $lines || 1 !== preg_match( "~^$pattern\n~m", $code, $found, PREG_OFFSET_CAPTURE ) ) {
			return null;
		}
		return array( $found[0][1], $found[0][1] + strlen( $found[0][0] ), substr( $found[0][0], 0, strspn( $found[0][0], " \t" ) ) );
	}
}
