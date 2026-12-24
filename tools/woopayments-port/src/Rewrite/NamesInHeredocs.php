<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

use PhpParser\Node\Scalar;

/**
 * Finds old class names in heredocs and nowdocs. Such a text can be code, for example for a new PHP process in a test. The
 * tool does not change it, so it is listed for a person. A name in an ordinary quoted text is a message and not listed.
 */
final class NamesInHeredocs {

	/**
	 * The texts in a file that hold the old name of a class.
	 *
	 * @param SourceFile $file  The file.
	 * @param RenameMap  $names Old name to new name.
	 * @return list<array{file: string, line: int, code: string, why: string}>
	 */
	public static function in( SourceFile $file, RenameMap $names ): array {
		$found = array();
		foreach ( array( ...$file->nodes( Scalar\String_::class ), ...$file->nodes( Scalar\InterpolatedString::class ) ) as $text ) {
			$raw = $file->text( $text );
			if ( ! str_starts_with( $raw, '<<<' ) ) {
				continue;
			}
			preg_match_all( '/(?<![\w$])[a-z_]\w*(?:\\\\+\w+)*/i', $raw, $words );
			$words = array_unique( str_replace( '\\\\', '\\', $words[0] ) );
			$old   = array_filter( $words, static fn( string $word ): bool => null !== $names->in_text( $word ) );
			if ( $old ) {
				$found[] = array(
					'file' => $file->path,
					'line' => $text->getStartLine(),
					'code' => $file->line( $text->getStartLine() ),
					'why'  => 'holds old class names: ' . implode( ', ', $old ),
				);
			}
		}
		return $found;
	}
}
