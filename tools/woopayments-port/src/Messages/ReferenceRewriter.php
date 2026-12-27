<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Messages;

use Automattic\WooCommerce\WooPaymentsPort\Config;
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

	/**
	 * An @ in front of a word, outside web addresses. GitHub notifies whoever has that name, and words such as `since`, `return`
	 * and `throws` are names of accounts. So there is no list of words that are safe. Mail addresses have a character before it.
	 */
	private const MENTIONS = '~(?<skip>(?:https?://|www\.)[^\s<>()\[\]"\'`]REST)|(?<!\w)@+(?=[A-Za-z0-9])~';

	/**
	 * Takes the data.
	 *
	 * @param list<Config> $exceptions Rows of data/reference-exceptions.json: reviewed texts that look like a reference and are not.
	 * @param string       $repository The extension's repository, as owner/name.
	 */
	public function __construct( private readonly array $exceptions, private readonly string $repository ) {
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
			$result  .= substr( $message, $position, $start - $position ) . $this->replacement( array_map( static fn( array $group ): ?string => $group[0], $found ) );
			$position = $start + strlen( (string) $found[0][0] );
		}
		$result .= substr( $message, $position );
		$result  = (string) preg_replace( str_replace( 'REST', self::ADDRESS_REST, self::MENTIONS ), '$1', $result );
		$left    = ReferenceChecker::findings( $result );
		if ( $left ) {
			throw new Stopped( "The message of extension commit $commit would still leave a mark on GitHub:\n" . implode( "\n", $left ) . "\nAdd a row for it to data/reference-exceptions.json." );
		}
		return $result;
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
	 * What a found text becomes. A number alone does not say whether it is a pull request. GitHub leads `/issues/` to either, so
	 * the tool needs no list of numbers.
	 *
	 * @param array<string|null> $found The match.
	 */
	private function replacement( array $found ): string {
		if ( isset( $found['address'] ) ) {
			$repository = (string) $found['a_repository'];
			$repository = 0 === strcasecmp( $repository, $this->repository ) ? $this->repository : $repository;
			return "https://redirect.github.com/$repository/" . strtolower( (string) $found['a_kind'] ) . "/{$found['a_number']}{$found['a_rest']}";
		}
		$number = $found['q_number'] ?? $found['number'] ?? null;
		if ( null === $number ) {
			return (string) $found[0];
		}
		$repository = $found['q_repository'] ?? $this->repository;
		$repository = 0 === strcasecmp( $repository, $this->repository ) ? $this->repository : $repository;
		return ( isset( $found['pr'] ) ? 'PR ' : '' ) . "https://redirect.github.com/$repository/issues/$number";
	}

	/**
	 * Applies the reviewed exceptions for a commit.
	 *
	 * @param string $message Commit message.
	 * @param string $commit  The extension commit.
	 */
	private function with_exceptions( string $message, string $commit ): string {
		foreach ( $this->exceptions as $row ) {
			$text = $row->text( 'text' );
			$new  = $row->text( 'replacement' );
			if ( ! str_starts_with( $commit, $row->text( 'commit' ) ) || ( ! str_contains( $message, $text ) && str_contains( $message, $new ) ) ) {
				continue;
			}
			if ( 1 !== substr_count( $message, $text ) ) {
				throw new Stopped( "The exception for {$row->text( 'commit' )} in reference-exceptions.json must match its message exactly once: \"$text\"." );
			}
			$message = str_replace( $text, $new, $message );
		}
		return $message;
	}
}
