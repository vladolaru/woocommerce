<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

/**
 * Checks the relative references in scripts and stylesheets, such as `import './a'` and `url( ../b.svg )`. The tool moves
 * these files and never changes them, so a reference breaks when the two files move apart. It is listed for a person.
 *
 * Only references that start with a dot can be checked. What a build setting gives a name to, such as `wcpay/utils`, cannot.
 */
final class OtherFiles {

	/** The files to look at, as a pattern for their paths. */
	public const PATHS = '/\.(?:[cm]?jsx?|tsx?|s?css)$/D';

	/** What a reference may leave out at its end. */
	private const ENDINGS = array( '', '.js', '.jsx', '.ts', '.tsx', '.d.ts', '.json', '.scss', '.css', '/index.js', '/index.jsx', '/index.ts', '/index.tsx', '/index.scss' );

	/**
	 * References that lead somewhere else in core, or nowhere.
	 *
	 * @var list<array{file: string, line: int, code: string, why: string}>
	 */
	public readonly array $broken;

	/**
	 * References to files that core has removed, without those a person has accepted.
	 *
	 * @var list<array{file: string, line: int, code: string, uses: string}>
	 */
	public readonly array $uses_removed;

	/**
	 * Checks the files.
	 *
	 * @param Context $context The extension, its new names and paths, and the settings.
	 */
	public function __construct( Context $context ) {
		$broken  = array();
		$removed = array();
		foreach ( $context->tree->other_code as $path => $code ) {
			if ( $context->layout->is_removed( $path ) ) {
				continue;
			}
			preg_match_all( '~(?:["\']|url\(\s*)((?:\.\.?/)+[^"\'\s)?#]*)~', $code, $found, PREG_OFFSET_CAPTURE );
			foreach ( $found[1] as [ $text, $position ] ) {
				[ $target, $written ] = self::target( $path, $text, $context->tree->all_paths );
				if ( null === $target ) {
					continue;
				}
				$is_removed = $context->layout->is_removed( $target );
				$leads_to   = FilePaths::normalize( dirname( $context->placement->paths[ $path ] ) . "/$written" );
				if ( ! $is_removed && ( $context->placement->paths[ $target ] ?? null ) === $leads_to ) {
					continue;
				}
				$line  = substr_count( $code, "\n", 0, $position ) + 1;
				$place = array(
					'file' => $path,
					'line' => $line,
					'code' => trim( explode( "\n", $code, $line + 1 )[ $line - 1 ] ),
				);
				if ( ! $is_removed ) {
					$broken[] = $place + array( 'why' => "leads to $target in the extension" );
				} elseif ( ! $context->tree->unclear->is_listed( 'removed_code', $path, $place['code'], $line ) ) {
					$removed[] = $place + array( 'uses' => "file $target" );
				}
			}
		}
		$this->broken       = $broken;
		$this->uses_removed = $removed;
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
