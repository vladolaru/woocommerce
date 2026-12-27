<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Stages\Port;

use Automattic\WooCommerce\WooPaymentsPort\Git\Trailers;
use Automattic\WooCommerce\WooPaymentsPort\Requirements;
use Automattic\WooCommerce\WooPaymentsPort\Stages\Change;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * Makes sure that a port can start, and finds the extension's change.
 */
final class Check {

	/** What git keeps in its folder while something is under way, and the command that it belongs to. */
	private const UNDER_WAY = array(
		'MERGE_HEAD'       => 'merge',
		'CHERRY_PICK_HEAD' => 'cherry-pick',
		'REVERT_HEAD'      => 'revert',
		'rebase-merge'     => 'rebase',
		'rebase-apply'     => 'rebase',
	);

	/**
	 * Takes the tool's parts.
	 *
	 * @param Toolkit $tool The tool's parts.
	 */
	public function __construct( private readonly Toolkit $tool ) {
	}

	/**
	 * Checks everything, and stops at the first thing that is in the way.
	 *
	 * @param string $wanted    The number of an extension pull request, or a commit or branch of the extension.
	 * @param bool   $is_forced Whether to port a change that is in core already.
	 */
	public function run( string $wanted, bool $is_forced ): CheckResult {
		foreach ( Requirements::checks( $this->tool ) as $check ) {
			$problem = $check();
			if ( '' !== $problem ) {
				throw new Stopped( $problem );
			}
		}
		$core      = $this->tool->core;
		$base      = $core->head();
		$extension = $this->tool->clone_of_the_extension();
		$change    = Change::read( $this->tool, $extension, $extension->find( $wanted ) );
		if ( ! $this->tool->has_code( $base ) ) {
			throw new Stopped( 'The core commit ' . substr( $base, 0, 12 ) . " does not have WooPayments' code yet, so nothing can be ported to it. The import comes first." );
		}
		$previous = $core->ported( $base )[ $change->commit ] ?? array();
		if ( $previous && ! $is_forced ) {
			throw new Stopped( "$change->commit is already in this core history, as " . implode( ' and ', $previous ) . '. Use --force to port it again.' );
		}
		$this->stop_unless_core_is_ready( $change );
		return new CheckResult( $change, self::origin( $change, $wanted, $extension->name ), $base, $this->branch() );
	}

	/**
	 * Where the change comes from, for people.
	 *
	 * @param Change $change The extension's change.
	 * @param string $wanted What the engineer asked for.
	 * @param string $main   The extension's main line.
	 */
	private static function origin( Change $change, string $wanted, string $main ): string {
		$since = $change->trailers[ Trailers::SINCE ];
		$what  = str_starts_with( $change->commit, $wanted ) ? 'a branch' : "branch $wanted";
		return null === $since ? $main : "$what, " . ( $change->is_merged ? '' : 'not ' ) . "merged into $main; the change since " . substr( $since, 0, 12 );
	}

	/**
	 * Stops when git could not start a cherry-pick here, or when its commit would go to the wrong place.
	 *
	 * @param Change $change The extension's change, for the name of a branch.
	 */
	private function stop_unless_core_is_ready( Change $change ): void {
		$core = $this->tool->core;
		foreach ( self::UNDER_WAY as $file => $command ) {
			if ( file_exists( trim( $core->git->run( array( 'rev-parse', '--path-format=absolute', '--git-path', $file ) ) ) ) ) {
				throw new Stopped( "A $command is under way in this checkout. Finish it, or give it up with: git $command --abort" );
			}
		}
		$changes = $core->uncommitted();
		if ( $changes ) {
			throw new Stopped( "The checkout has uncommitted changes. Commit or stash them first:\n" . implode( "\n", array_slice( $changes, 0, 10 ) ) );
		}
		$branch = $this->branch();
		if ( in_array( $branch, array( 'HEAD', ...$this->tool->extension->texts( 'pull_request_branches_in_core' ) ), true ) ) {
			throw new Stopped( ( 'HEAD' === $branch ? 'No branch is checked out here' : "This checkout is on $branch" ) . ", and a port is a commit for a branch of its own. Make one: git switch -c woopayments-port/{$change->short_name()}" );
		}
	}

	/**
	 * The name of the current branch, or `HEAD` when none is checked out.
	 */
	private function branch(): string {
		return trim( $this->tool->core->git->run( array( 'rev-parse', '--abbrev-ref', 'HEAD' ) ) );
	}
}
