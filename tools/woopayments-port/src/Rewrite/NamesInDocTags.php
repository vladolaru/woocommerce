<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

/**
 * Finds old class names in doc tags that `DocCommentReader` does not know. The rules leave such a tag as it is, so it is listed
 * for a person. A name in free text is not listed.
 */
final class NamesInDocTags {

	/** What is wrong, before the names. */
	public const WHY = 'no rule reads this doc tag, and it holds old class names: ';

	/**
	 * The lines of a file with such a tag.
	 *
	 * @param SourceFile $file  The file.
	 * @param RenameMap  $names Old name to new name.
	 * @return list<array{file: string, line: int, code: string, why: string}>
	 */
	public static function in( SourceFile $file, RenameMap $names ): array {
		$lines = array();
		foreach ( DocCommentReader::unread( $file->tokens ) as [ $position, $word ] ) {
			// People also write the full name without a backslash in front, whatever the namespace.
			$new = $names->in_text( ltrim( $word, '\\' ) ) ?? $names->in_text( (string) $file->block_at( $position )->class_name( $word ) );
			if ( null !== $new && ! in_array( $word, array( $new, "\\$new", PhpName::short( $new ) ), true ) ) {
				$lines[ substr_count( $file->code, "\n", 0, $position ) + 1 ][] = $word;
			}
		}
		$found = array();
		foreach ( $lines as $line => $words ) {
			$found[] = array(
				'file' => $file->path,
				'line' => $line,
				'code' => $file->line( $line ),
				'why'  => self::WHY . implode( ', ', array_unique( $words ) ),
			);
		}
		return $found;
	}
}
