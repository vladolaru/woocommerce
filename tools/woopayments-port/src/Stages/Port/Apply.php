<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Stages\Port;

use Automattic\WooCommerce\WooPaymentsPort\Git\Core;
use Automattic\WooCommerce\WooPaymentsPort\Stages\ConvertResult;
use Automattic\WooCommerce\WooPaymentsPort\Stages\StageResult;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;

/**
 * Applies the converted change to core with `git cherry-pick`. Whether git could do it is git's exit status, and nothing is read
 * from its messages.
 */
final class Apply {

	/**
	 * Takes the core clone.
	 *
	 * @param Core $core The core clone.
	 */
	public function __construct( private readonly Core $core ) {
	}

	/**
	 * Applies the change to the current branch, or only asks git whether it could.
	 *
	 * @param CheckResult   $checked    The change and where it goes.
	 * @param ConvertResult $converted  The change in core's shape.
	 * @param bool          $is_dry_run Whether to only ask.
	 */
	public function run( CheckResult $checked, ConvertResult $converted, bool $is_dry_run ): ApplyResult {
		$git    = $this->core->git;
		$write  = $this->core->objects;
		$before = $write->commit( $write->tree( $converted->before ), null, "WooPayments, converted, before {$checked->change->commit}\n" );
		$after  = $write->commit( $write->tree( $converted->after ), $before, $checked->change->message, $checked->change->author );
		if ( $is_dry_run ) {
			[ , $output ] = $git->attempt( array( 'merge-tree', '--write-tree', '--name-only', '--no-messages', '-z', "--merge-base=$before", $checked->base, $after ), array( 0, 1 ) );
			// Git names the merged tree first, and then the files that collide.
			$collided = array_slice( explode( "\0", rtrim( $output, "\0" ) ), 1 );
			return new ApplyResult( $collided ? StageResult::STOP : StageResult::OK, 'dry run, nothing changed here: ' . ( $collided ? self::count( $collided, $converted ) . ' would collide with core\'s own changes' : 'the change would apply' ), $after, null, $collided, true );
		}

		// A commit is made even when core has every line already: it records that this pull request is dealt with.
		[ $status, , $message ] = $git->attempt( array( 'cherry-pick', '--empty=keep', $after ), range( 0, 255 ) );
		if ( 0 === $status ) {
			$commit = $this->core->head();
			return new ApplyResult( StageResult::OK, 'commit ' . substr( $commit, 0, 12 ) . " on branch $checked->branch", $after, $commit );
		}
		if ( null === $git->id( 'CHERRY_PICK_HEAD' ) ) {
			throw new Stopped( "git could not start the cherry-pick, and there is none under way. It says:\n" . trim( $message ) );
		}
		$collided = $git->items( array( 'diff', '--name-only', '--diff-filter=U', '-z' ), "\0" );
		return $collided
			? new ApplyResult( StageResult::STOP, self::count( $collided, $converted ) . ' collide with core\'s own changes', $after, null, $collided )
			: new ApplyResult( StageResult::STOP, 'git applied the change and could not make the commit', $after, null, array(), false, array( "git says:\n" . trim( $message ) ) );
	}

	/**
	 * How many files collide.
	 *
	 * @param list<string>  $collided  The files.
	 * @param ConvertResult $converted The change.
	 */
	private static function count( array $collided, ConvertResult $converted ): string {
		return count( $collided ) . ' of ' . StageResult::counted( count( $converted->files ), 'file' );
	}
}
