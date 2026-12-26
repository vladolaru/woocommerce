<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Messages;

use Automattic\WooCommerce\WooPaymentsPort\Json;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;

/**
 * Which of the extension's numbers are pull requests, as read from GitHub. All other numbers up to the highest are issues.
 */
final class PullRequestList {

	/**
	 * The numbers as keys.
	 *
	 * @var array<int, true>
	 */
	private readonly array $numbers;

	/**
	 * The highest number the list covers.
	 *
	 * @var int
	 */
	public readonly int $highest;

	/**
	 * Takes the content of data/pull-numbers.json.
	 *
	 * @param array<mixed> $data The decoded file.
	 */
	public function __construct( private readonly array $data ) {
		if ( ! is_array( $data['pulls'] ?? null ) || ! is_int( $data['highest'] ?? null ) ) {
			throw new Stopped( 'pull-numbers.json must have "pulls" and "highest".' );
		}
		$this->numbers = array_fill_keys( array_filter( $data['pulls'], 'is_int' ), true );
		// A number that got lost would pass for an issue.
		if ( count( $this->numbers ) !== ( $data['count'] ?? null ) ) {
			throw new Stopped( 'pull-numbers.json does not have as many numbers under "pulls" as "count" says. Take the committed file.' );
		}
		$this->highest = $data['highest'];
	}

	/**
	 * Whether a number is a pull request, or null when the list does not reach that far.
	 *
	 * @param int $number The number.
	 */
	public function is_pull_request( int $number ): ?bool {
		return $number > $this->highest ? null : isset( $this->numbers[ $number ] );
	}

	/**
	 * Adds the numbers above the highest one, read from GitHub newest first.
	 *
	 * @param string                   $repository The extension's repository, as owner/name.
	 * @param callable(string): string $fetch    Returns the body of a web address.
	 * @param string                   $today      Date of the read, for the file.
	 * @return string The new content of the file.
	 */
	public function refreshed( string $repository, callable $fetch, string $today ): string {
		$found = array();
		$page  = 1;
		do {
			$rows  = Json::decode( $fetch( "https://api.github.com/repos/$repository/pulls?state=all&sort=created&direction=desc&per_page=100&page=$page" ), 'The answer from GitHub' );
			$newer = array();
			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) || ! is_int( $row['number'] ?? null ) ) {
					throw new Stopped( 'GitHub answered with something that is not a list of pull requests.' );
				}
				if ( $row['number'] > $this->highest ) {
					$newer[] = $row['number'];
				}
			}
			array_push( $found, ...$newer );
			++$page;
			// A page with an older number on it is the last one of interest.
			$more = $newer && count( $newer ) === count( $rows );
		} while ( $more );
		$pulls = array_merge( array_keys( $this->numbers ), $found );
		sort( $pulls );
		$data = array(
			'source'  => $this->data['source'] ?? '',
			'read'    => $today,
			'highest' => max( $this->highest, ...$pulls ),
			'count'   => count( $pulls ),
			'pulls'   => $pulls,
		);
		return json_encode( $data, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR ) . "\n";
	}
}
