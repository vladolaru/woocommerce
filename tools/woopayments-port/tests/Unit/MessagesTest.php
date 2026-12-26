<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Tests\Unit;

use Automattic\WooCommerce\WooPaymentsPort\Config;
use Automattic\WooCommerce\WooPaymentsPort\Git\Trailers;
use Automattic\WooCommerce\WooPaymentsPort\Json;
use Automattic\WooCommerce\WooPaymentsPort\Messages\PullRequestList;
use Automattic\WooCommerce\WooPaymentsPort\Messages\ReferenceChecker;
use Automattic\WooCommerce\WooPaymentsPort\Messages\ReferenceRewriter;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use PHPUnit\Framework\TestCase;

/**
 * Commit messages: references, the independent check, trailers, and the list of pull request numbers.
 *
 * In these tests 10 and 12 are pull requests, 11 is an issue, and the list ends at 20.
 */
final class MessagesTest extends TestCase {

	private const PULL  = 'https://redirect.github.com/Automattic/woocommerce-payments/pull/';
	private const ISSUE = 'https://redirect.github.com/Automattic/woocommerce-payments/issues/';

	/**
	 * Messages before and after.
	 *
	 * @return array<string, array{string, string}>
	 */
	public static function messages(): array {
		$person = 'Co-authored-by: A Person <12+person@users.noreply.github.com>';
		return array(
			'the number at the end of a subject' => array( 'Fix the button (#10)', 'Fix the button (' . self::PULL . '10)' ),
			'an issue, known from the list'      => array( 'See #11', 'See ' . self::ISSUE . '11' ),
			'after a closing word'               => array( 'Fixes #11, #10 and #12', 'Fixes ' . self::ISSUE . '11, ' . self::ISSUE . '10 and ' . self::ISSUE . '12' ),
			'other short forms'                  => array( 'PR #10, GH-11, woocommerce-payments#12', 'PR ' . self::PULL . '10, ' . self::ISSUE . '11, ' . self::PULL . '12' ),
			'with the repository'                => array( 'Automattic/woocommerce-payments#10', self::PULL . '10' ),
			'another repository'                 => array( 'woocommerce/woocommerce#5', 'https://redirect.github.com/woocommerce/woocommerce/issues/5' ),
			'an address, with its end'           => array( 'https://github.com/Automattic/woocommerce-payments/pull/10#discussion_r1', self::PULL . '10#discussion_r1' ),
			'an address of another repository'   => array( 'www.github.com/a/b/issues/3', 'https://redirect.github.com/a/b/issues/3' ),
			'above the list, called an issue'    => array( 'issue #99 and #98', 'issue ' . self::ISSUE . '99 and ' . self::PULL . '98' ),
			'a person is not notified'           => array( 'Thanks @some-one!', 'Thanks some-one!' ),
			'a doc tag is a name on GitHub too'  => array( 'Add @since, `@return int` and (@throws)', 'Add since, `return int` and (throws)' ),
			'a package and a mail address'       => array( 'Bump @wordpress/scripts, a@b.c', 'Bump wordpress/scripts, a@b.c' ),
			'an address with an @ in it'         => array( 'See https://example.com/@someone/1', 'See https://example.com/@someone/1' ),
			'nothing that is not a reference'    => array( '&#8217; #fff https://example.com/#10', '&#8217; #fff https://example.com/#10' ),
			'credit lines stay as they are'      => array( "Fix\n\n$person", "Fix\n\n$person" ),
		);
	}

	/**
	 * A message is rewritten, once and for all, and passes the check.
	 *
	 * @dataProvider messages
	 * @param string $before The message.
	 * @param string $after  What it becomes.
	 */
	public function test_rewrite( string $before, string $after ): void {
		$rewriter = $this->rewriter();
		$this->assertSame( $after, $rewriter->rewrite( $before, 'abcdef123456' ) );
		$this->assertSame( $after, $rewriter->rewrite( $after, 'abcdef123456' ) );
	}

	/**
	 * A reviewed exception changes the message of its own commit, and must fit it.
	 */
	public function test_exception(): void {
		$rewriter = $this->rewriter();
		$this->assertSame( 'Second approach 2', $rewriter->rewrite( 'Second approach #2', 'fedcba1' ) );
		$this->assertSame( 'Second approach 2', $rewriter->rewrite( 'Second approach 2', 'fedcba1' ) );
		$this->expectException( Stopped::class );
		$rewriter->rewrite( 'Another message', 'fedcba1' );
	}

	/**
	 * A message that would still link to core or close something there stops the run.
	 */
	public function test_what_no_rule_knows_stops_the_run(): void {
		$this->expectException( Stopped::class );
		$this->expectExceptionMessage( 'would still leave a mark on GitHub' );
		$this->rewriter()->rewrite( 'See a#1', 'abcdef1' );
	}

	/**
	 * Numbers above the list are reported, because their kind was guessed.
	 */
	public function test_guessed(): void {
		$this->assertSame( array( 99 ), $this->rewriter()->guessed( $this->rewriter()->rewrite( '#10 #99', 'x' ) ) );
	}

	/**
	 * The check finds every form that GitHub links.
	 */
	public function test_checker(): void {
		$message = "Fix (#10)\na/b#1\nGH-3\ngithub.com/a/b/pull/4\nCloses https://redirect.github.com/a/b/pull/5\nhttps://redirect.github.com/a/b/pull/6 &#8217;\nBy @someone, a@b.c";
		$this->assertSame(
			array( '1: #N: Fix (#10)', '2: #N: a/b#1', '3: GH-N: GH-3', '4: github.com address: github.com/a/b/pull/4', '5: closing word before /pull/: Closes https://redirect.github.com/a/b/pull/5', '7: @name: By @someone, a@b.c' ),
			ReferenceChecker::findings( $message )
		);
	}

	/**
	 * Trailers join the block a message ends in, so GitHub still credits co-authors.
	 */
	public function test_trailers(): void {
		$this->assertSame( "Fix\n\nWooPayments-Commit: abc\n", Trailers::add( "Fix\n", array( Trailers::COMMIT => 'abc' ) ) );
		$message = Trailers::add(
			"Fix\n\nWhy.\n\nCo-authored-by: A <a@b.c>\n\n",
			array(
				Trailers::PULL_REQUEST => null,
				Trailers::COMMIT       => 'abc',
			)
		);
		$this->assertSame( "Fix\n\nWhy.\n\nCo-authored-by: A <a@b.c>\nWooPayments-Commit: abc\n", $message );
		$this->assertSame( array( 'abc' ), Trailers::values( $message . "\nMore text below, from a squash merge.\n", Trailers::COMMIT ) );
		$this->assertSame( array( 'abc', 'def' ), Trailers::values( $message . "woopayments-commit: def\n", Trailers::COMMIT ), 'Git reads this line too.' );
	}

	/**
	 * The list of numbers grows by the newer ones only, and reads no more pages than it needs.
	 */
	public function test_refresh(): void {
		$asked = array();
		$json  = $this->pulls()->refreshed(
			'a/b',
			static function ( string $address ) use ( &$asked ): string {
				$asked[] = $address;
				return 1 === count( $asked ) ? '[{"number":25},{"number":23}]' : '[{"number":21},{"number":12}]';
			},
			'2027-01-02'
		);
		$this->assertCount( 2, $asked );
		$this->assertStringContainsString( 'repos/a/b/pulls?state=all&sort=created&direction=desc&per_page=100&page=2', $asked[1] );
		$this->assertSame( '{"source":"test","read":"2027-01-02","highest":25,"count":5,"pulls":[10,12,21,23,25]}' . "\n", $json );
		$this->assertFalse( ( new PullRequestList( Json::decode( $json, 'list' ) ) )->is_pull_request( 24 ) );
	}

	/**
	 * The list used here.
	 */
	private function pulls(): PullRequestList {
		return new PullRequestList(
			array(
				'source'  => 'test',
				'highest' => 20,
				'count'   => 2,
				'pulls'   => array( 10, 12 ),
			)
		);
	}

	/**
	 * The rewriter used here.
	 */
	private function rewriter(): ReferenceRewriter {
		$exception = array(
			'commit'      => 'fedcba',
			'text'        => 'approach #2',
			'replacement' => 'approach 2',
		);
		return new ReferenceRewriter( $this->pulls(), array( Config::of( $exception, 'The exception' ) ), 'Automattic/woocommerce-payments' );
	}
}
