<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

use Automattic\WooCommerce\WooPaymentsPort\Line;

/**
 * Checks the relative references in scripts and stylesheets, such as `import './a'` and `@import '../b'`. A reference breaks
 * when the two files move apart. The rule StylesheetAddresses corrects `url( ../c.svg )`. The others are listed for a person.
 *
 * Only references that start with a dot can be checked. What a build setting gives a name to, such as `wcpay/utils`, cannot.
 */
final class OtherFiles {

	/** Stylesheets, as a pattern for their paths. */
	public const STYLES = '/\.s?css$/D';

	/** What a reference may leave out at its end. */
	private const ENDINGS = array( '', '.js', '.jsx', '.mjs', '.cjs', '.ts', '.tsx', '.mts', '.cts', '.d.ts', '.json', '.scss', '.css', '/index.js', '/index.jsx', '/index.ts', '/index.tsx', '/index.scss' );

	/**
	 * Whether this class looks at a file: a script or a stylesheet.
	 *
	 * @param string $path The path.
	 */
	public static function reads( string $path ): bool {
		return 1 === preg_match( ScriptFile::PATHS, $path ) || 1 === preg_match( self::STYLES, $path );
	}

	/**
	 * References that lead somewhere else in core, or nowhere.
	 *
	 * @var list<array{file: string, line: int, code: string, why: string}>
	 */
	public readonly array $broken;

	/**
	 * Checks the files.
	 *
	 * @param Context $context The extension, its new names and paths, and the settings.
	 */
	public function __construct( Context $context ) {
		$broken = array();
		foreach ( $context->tree->other_code as $path => $code ) {
			if ( $context->layout->is_removed( $path ) ) {
				continue;
			}
			preg_match_all( '~(?:["\']|url\(\s*)((?:\.\.?/)+[^"\'\s)?#]*)~', $code, $found, PREG_OFFSET_CAPTURE );
			$right = Rules\StylesheetAddresses::addresses( $path, $code, $context );
			foreach ( $found[1] as [ $text, $position ] ) {
				if ( isset( $right[ $position ] ) ) {
					continue;
				}
				[ $target, $written ] = self::target( $path, $text, $context->tree->all_paths );
				if ( null === $target ) {
					continue;
				}
				$is_removed = $context->layout->is_removed( $target );
				$leads_to   = FilePaths::normalize( dirname( $context->placement->paths[ $path ] ) . "/$written" );
				if ( ! $is_removed && ( $context->placement->paths[ $target ] ?? null ) === $leads_to ) {
					continue;
				}
				$line     = substr_count( $code, "\n", 0, $position ) + 1;
				$broken[] = array(
					'file' => $path,
					'line' => $line,
					'code' => Line::at( $code, $line ),
					'why'  => "leads to $target in the extension" . ( $is_removed ? ', which core does not carry' : '' ),
				);
			}
		}
		$this->broken = $broken;
	}

	/**
	 * Places for a person to correct, as text.
	 *
	 * @param list<array{file: string, line: int, code: string, why: string}> $broken The places.
	 */
	public static function text( array $broken ): string {
		return implode( '', array_map( static fn( array $place ): string => "  {$place['file']} line {$place['line']}: {$place['code']}\n    {$place['why']}\n", $broken ) );
	}

	/**
	 * The file a reference means in the extension, and the reference with the ending it left out. The file is null when
	 * there is none, as for a file that a build makes.
	 *
	 * @param string              $path  The file with the reference.
	 * @param string              $text  The reference.
	 * @param array<string, true> $files Every path of the extension, as keys.
	 * @return array{string|null, string}
	 */
	private static function target( string $path, string $text, array $files ): array {
		$partial = substr_replace( $text, '/_', (int) strrpos( $text, '/' ), 1 );
		foreach ( self::ENDINGS as $ending ) {
			foreach ( array( $text, $partial ) as $form ) {
				$target = FilePaths::normalize( dirname( $path ) . "/$form$ending" );
				if ( isset( $files[ $target ] ) ) {
					return array( $target, "$form$ending" );
				}
			}
		}
		return array( null, '' );
	}
}
