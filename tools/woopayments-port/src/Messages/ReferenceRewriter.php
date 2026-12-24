<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Messages;

use Automattic\WooCommerce\WooPaymentsPort\Stopped;

/**
 * Rewrites references in commit messages, so that in core they lead to the extension and leave no mark on GitHub.
 *
 * In core, `#123` would link to core's own 123, and `Fixes #123` would close it. An address on redirect.github.com opens the
 * right page, but GitHub does not count it as a reference.
 */
final class ReferenceRewriter {

	/** What follows in a web address: anything up to a space, bracket or quote; a pair of round brackets is part of it. */
	private const ADDRESS_REST = '[^\s<>()\[\]"\'`]*(?:\([^\s()]*\)[^\s<>()\[\]"\'`]*)*';

	/**
	 * One scan from left to right. The first alternatives are texts to step over, so nothing inside them is matched.
	 */
	private const REFERENCES = '~
		(?<skip>
			^[ \t]*(?:[A-Za-z][A-Za-z0-9-]*-[Bb][Yy]|Change-Id):[ \t]+\S.*$  # Co-authored-by and similar lines.
			| &\#(?:\d+|[xX][0-9a-fA-F]+);                                   # HTML entities such as &#8217;
		)
		| (?<address>(?<![\w.@-])(?:https?://)?(?:www\.)?github\.com/(?<a_repository>[A-Za-z0-9][\w.-]*/[\w.-]+)/(?<a_kind>pull|issues)/(?<a_number>\d+)(?!\d)(?<a_rest>REST))
		| (?<other_address>(?:https?://|www\.)[^\s<>()\[\]"\'`]REST)
		| (?<qualified>(?<![\w.-])(?<q_repository>[A-Za-z0-9][A-Za-z0-9-]*/[A-Za-z0-9._-]+)\#(?<q_number>\d+)(?![\w-]))
		| (?<short>(?:(?<![\w-])(?<pr>PR)\s?\# | (?<![\w/.-])woocommerce-payments\# | (?<![\w/-])GH- | (?<![\w/&\#-])\#)(?<number>\d+)(?![\w-]))
	~xmi';

	/** A word that closes an issue on GitHub, right before the reference or before the list the reference is in. */
	private const AFTER_CLOSING_WORD = '~\b(?:close[sd]?|fix(?:e[sd])?|resolve[sd]?)\b:?\s+(?:(?:#\d+|https://redirect\.github\.com/\S+?/(?:pull|issues)/\d+)\s*(?:,|\band\b)\s*)*$~i';

	/** An @name that GitHub would notify. Not a mail address, a path, an npm scope with its package, or a doc tag in code. */
	private const MENTIONS = '~
		(?<skip>^[ \t]*(?:[A-Za-z][A-Za-z0-9-]*-[Bb][Yy]|Change-Id):[ \t]+\S.*$ | (?:https?://|www\.)[^\s<>()\[\]"\'`]REST | `[^`\n]*`)
		| (?<![\w.+/@`-])@(?<name>[A-Za-z0-9](?:[A-Za-z0-9]|-(?=[A-Za-z0-9])){0,38})(?![\w/@.-]*[\w/@-])
	~xm';

	/**
	 * Takes the data.
	 *
	 * @param PullRequestList                                                $pulls      Which numbers are pull requests.
	 * @param list<array{commit: string, text: string, replacement: string}> $exceptions Reviewed texts that look like a reference and are not.
	 * @param string                                                         $repository The extension's repository, as owner/name.
	 */
	public function __construct( private readonly PullRequestList $pulls, private readonly array $exceptions, private readonly string $repository ) {
	}

	/**
	 * Rewrites a message, and stops when the independent check still finds a reference in it. Rewriting the result again
	 * changes nothing.
	 *
	 * @param string $message Commit message.
	 * @param string $commit  The extension commit it belongs to.
	 */
	public function rewrite( string $message, string $commit ): string {
		$message  = $this->with_exceptions( $message, $commit );
		$result   = '';
		$position = 0;
		preg_match_all( str_replace( 'REST', self::ADDRESS_REST, self::REFERENCES ), $message, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE | PREG_UNMATCHED_AS_NULL );
		foreach ( $matches as $found ) {
			$start    = $found[0][1];
			$line     = substr( (string) strrchr( "\n" . substr( $message, 0, $start ), "\n" ), 1 );
			$result  .= substr( $message, $position, $start - $position ) . $this->replacement( array_map( static fn( array $group ): ?string => $group[0], $found ), $line );
			$position = $start + strlen( (string) $found[0][0] );
		}
		$result .= substr( $message, $position );
		$result  = (string) preg_replace_callback(
			str_replace( 'REST', self::ADDRESS_REST, self::MENTIONS ),
			static fn( array $found ): string => isset( $found['name'] ) ? $found['name'] : $found[0],
			$result
		);
		$left    = ReferenceChecker::findings( $result );
		if ( $left ) {
			throw new Stopped( "The message of extension commit $commit would still leave a mark on GitHub:\n" . implode( "\n", $left ) . "\nAdd a row for it to data/reference-exceptions.json." );
		}
		return $result;
	}

	/**
	 * Numbers in a rewritten message that are above the list, so whether they are pull requests was guessed from the wording.
	 *
	 * @param string $message A rewritten message.
	 * @return list<int>
	 */
	public function guessed( string $message ): array {
		preg_match_all( '~redirect\.github\.com/' . preg_quote( $this->repository, '~' ) . '/(?:pull|issues)/(\d+)~', $message, $found );
		return array_values( array_unique( array_filter( array_map( 'intval', $found[1] ), fn( int $number ): bool => null === $this->pulls->is_pull_request( $number ) ) ) );
	}

	/**
	 * The address of one of the extension's pull requests, in the form that leaves no mark.
	 *
	 * @param int $number Its number.
	 */
	public function pull_request_address( int $number ): string {
		return "https://redirect.github.com/$this->repository/pull/$number";
	}

	/**
	 * What a found text becomes.
	 *
	 * @param array<string|null> $found  The match.
	 * @param string             $before The text before it on the same line.
	 */
	private function replacement( array $found, string $before ): string {
		if ( isset( $found['address'] ) ) {
			$repository = (string) $found['a_repository'];
			$repository = 0 === strcasecmp( $repository, $this->repository ) ? $this->repository : $repository;
			return "https://redirect.github.com/$repository/" . strtolower( (string) $found['a_kind'] ) . "/{$found['a_number']}{$found['a_rest']}";
		}
		if ( isset( $found['qualified'] ) && 0 !== strcasecmp( (string) $found['q_repository'], $this->repository ) ) {
			return "https://redirect.github.com/{$found['q_repository']}/issues/{$found['q_number']}";
		}
		$digits = $found['q_number'] ?? $found['number'] ?? null;
		if ( null === $digits ) {
			return (string) $found[0];
		}
		$number = (int) $digits;
		// After a closing word only the /issues/ form was measured to close nothing.
		$is_pull = 1 !== preg_match( self::AFTER_CLOSING_WORD, $before )
			&& ( $this->pulls->is_pull_request( $number ) ?? 1 !== preg_match( '/\bissues?\s*:?\s*$/i', $before ) );
		return ( isset( $found['pr'] ) ? 'PR ' : '' ) . "https://redirect.github.com/$this->repository/" . ( $is_pull ? 'pull' : 'issues' ) . "/$number";
	}

	/**
	 * Applies the reviewed exceptions for a commit.
	 *
	 * @param string $message Commit message.
	 * @param string $commit  The extension commit.
	 */
	private function with_exceptions( string $message, string $commit ): string {
		foreach ( $this->exceptions as $row ) {
			if ( ! str_starts_with( $commit, $row['commit'] ) || ( ! str_contains( $message, $row['text'] ) && str_contains( $message, $row['replacement'] ) ) ) {
				continue;
			}
			if ( 1 !== substr_count( $message, $row['text'] ) ) {
				throw new Stopped( "The exception for {$row['commit']} in reference-exceptions.json must match its message exactly once: \"{$row['text']}\"." );
			}
			$message = str_replace( $row['text'], $row['replacement'], $message );
		}
		return $message;
	}
}
