<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Cli\Commands;

use Automattic\WooCommerce\WooPaymentsPort\Cli\Command;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Input;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Result;
use Automattic\WooCommerce\WooPaymentsPort\Cli\UsageError;
use Automattic\WooCommerce\WooPaymentsPort\Config;
use Automattic\WooCommerce\WooPaymentsPort\ExitCode;
use Automattic\WooCommerce\WooPaymentsPort\Json;
use Automattic\WooCommerce\WooPaymentsPort\Port\PortPlan;
use Automattic\WooCommerce\WooPaymentsPort\Port\PortPlanner;
use Automattic\WooCommerce\WooPaymentsPort\Port\PortReport;
use Automattic\WooCommerce\WooPaymentsPort\Port\SourceCommit;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * Ports one extension pull request.
 */
final class Port implements Command {

	/** {@inheritdoc} */
	public static function usage(): string {
		return "port <pull request number or commit> [options]\nport --branch-of <last commit of an unmerged branch> [options]\nport --continue";
	}

	/** {@inheritdoc} */
	public static function summary(): string {
		return 'Ports one extension pull request onto the current core commit, as one commit on a new branch.';
	}

	/** {@inheritdoc} */
	public static function options(): array {
		return array(
			'dry-run'    => 'Work everything out and show it, but write nothing to the checkout.',
			'continue'   => 'Finish a port after you resolved its conflicts and staged the files.',
			'branch-of=' => 'Port an unmerged branch as one commit, given its last commit.',
			'branch='    => 'Name of the new core branch. Default: woopayments-port/<pull request>.',
			'force'      => 'Port a commit again that is already in this core history.',
			'offline'    => 'Do not fetch the extension first; use what was fetched last.',
			'markdown'   => 'Print the text for the pull request description.',
		);
	}

	/** {@inheritdoc} */
	public function run( Input $input, Toolkit $tool ): Result {
		$waiting = self::waiting( $tool );
		if ( $input->has( 'continue' ) ) {
			foreach ( array( 'dry-run', 'branch-of', 'branch', 'force' ) as $other ) {
				if ( $input->has( $other ) || $input->arguments ) {
					throw new UsageError( '--continue only commits the port that waits. It takes no pull request and no other option, except --offline, --json and --markdown.' );
				}
			}
			return $this->finish( $tool, $waiting );
		}
		if ( $waiting && $tool->checkout->head() === $waiting['base'] && $tool->checkout->branch() === $waiting['branch'] ) {
			throw new Stopped( "A port already waits on this branch, {$waiting['branch']}. Finish it with `port --continue`, or give it up: {$waiting['give_up']}" );
		}
		$tool->checkout->require_clean();
		$tool->self_check->stop_if_any();
		$tool->update_extension( $input->has( 'offline' ) );
		$source   = $this->source( $input, $tool );
		$base     = $tool->checkout->head();
		$previous = $tool->checkout->ported( $base )[ $source->commit ] ?? array();
		if ( $previous && ! $input->has( 'force' ) ) {
			throw new Stopped( "$source->commit is already in this core history, as " . implode( ' and ', $previous ) . '. Use --force to port it again.' );
		}
		$branch = $input->value( 'branch' ) ?? "woopayments-port/{$source->short_name()}";
		$tool->checkout->require_new_branch( $branch );

		$plan = ( new PortPlanner( $tool ) )->plan( $source, $base, $tool->names_at( $base ) );
		if ( $plan->is_empty() ) {
			return $this->result( new PortReport( $plan, $tool, 'nothing to port', $branch ), ExitCode::OK, '', true );
		}
		if ( $input->has( 'dry-run' ) ) {
			$next = "\nThis was a dry run: nothing was written to this checkout. Without --dry-run the tool would create the branch $branch" . ( $plan->conflicts ? ' and stop there for you to resolve the conflicts.' : ' with this commit.' ) . "\n";
			return $this->result( new PortReport( $plan, $tool, 'dry run', $branch ), $plan->conflicts ? ExitCode::NEEDS_A_PERSON : ExitCode::OK, $next, true );
		}
		if ( $plan->conflicts ) {
			return $this->stop_for_conflicts( $tool, $plan, $branch );
		}
		$commit = $tool->workshop->write_commit( $plan->tree, array( $base ), $plan->message, $source->author + $tool->checkout->committer() );
		$tool->checkout->switch_to_new_branch( $tool->workshop, $commit, $branch );
		return $this->done( $tool, $plan, $branch, $commit );
	}

	/**
	 * Finds the extension commit to port.
	 *
	 * @param Input   $input The arguments.
	 * @param Toolkit $tool  The tool's parts.
	 */
	private function source( Input $input, Toolkit $tool ): SourceCommit {
		$workshop = $tool->workshop;
		$main     = $workshop->extension_head();
		$last     = $input->value( 'branch-of' );
		if ( null !== $last ) {
			if ( 1 !== preg_match( '/^[0-9a-f]{40}$/D', $last ) ) {
				throw new UsageError( 'Give the full id of the last commit, 40 characters.' );
			}
			if ( null === $workshop->git->id( "$last^{commit}" ) ) {
				$workshop->fetch_commit( $tool->extension_address(), $last );
			}
			return SourceCommit::read( $workshop, $last, SourceCommit::branch_start( $workshop, $last ) ?? throw new Stopped( "$last is a commit of the extension's main branch, not of a branch. Run: port $last" ) );
		}
		$wanted = $input->only_argument( 'pull request number or commit' );
		$merged = array();
		foreach ( $workshop->git->items( array( 'log', '--first-parent', '--format=%H %s', $main ) ) as $line ) {
			[ $commit, $subject ] = explode( ' ', $line, 2 ) + array( 1 => '' );
			$merged[ $commit ]    = $subject;
		}
		if ( 1 === preg_match( '/^#?(\d{1,6})$/D', $wanted, $number ) ) {
			foreach ( $merged as $commit => $subject ) {
				if ( str_ends_with( rtrim( $subject ), "(#$number[1])" ) ) {
					return SourceCommit::read( $workshop, (string) $commit );
				}
			}
			throw new Stopped( "No commit on the extension's main branch ends its subject with (#$number[1]). Is the pull request merged? For an unmerged one, use --branch-of <its last commit>." );
		}
		$commit = $workshop->git->id( "$wanted^{commit}" );
		if ( null === $commit || ! isset( $merged[ $commit ] ) ) {
			throw new Stopped( "$wanted is not a merged pull request on the extension's main branch. For an unmerged branch, use --branch-of <its last commit>." );
		}
		return SourceCommit::read( $workshop, $commit );
	}

	/**
	 * Puts the change with its conflicts into the checkout and hands over to a person.
	 *
	 * @param Toolkit  $tool   The tool's parts.
	 * @param PortPlan $plan   The port.
	 * @param string   $branch The new branch.
	 */
	private function stop_for_conflicts( Toolkit $tool, PortPlan $plan, string $branch ): Result {
		$who     = array(
			'GIT_AUTHOR_NAME'     => 'woopayments-port',
			'GIT_AUTHOR_EMAIL'    => 'woopayments-port@woocommerce.invalid',
			'GIT_COMMITTER_NAME'  => 'woopayments-port',
			'GIT_COMMITTER_EMAIL' => 'woopayments-port@woocommerce.invalid',
		);
		$before  = $tool->workshop->write_commit( $plan->rewritten[0], array(), 'Before the change', $who );
		$after   = $tool->workshop->write_commit( $plan->rewritten[1], array( $before ), "WooPayments {$plan->source->short_name()}", $who );
		$back    = $tool->checkout->branch();
		$give_up = 'git switch --discard-changes ' . ( 'HEAD' === $back ? "--detach $plan->base" : escapeshellarg( $back ) ) . ' && git branch -D ' . escapeshellarg( $branch );
		$tool->checkout->start_with_conflicts( $tool->workshop, $after, $branch, array_map( 'strval', array_keys( $plan->conflicts ) ) );
		foreach ( $plan->added as $path => $content ) {
			$tool->checkout->add_file( $path, $content );
		}
		$pending = array(
			'commit'  => $plan->source->commit,
			'base'    => $plan->base,
			'branch'  => $branch,
			'give_up' => $give_up,
		);
		file_put_contents( $tool->workshop->folder . '/pending.json', Json::encode( $pending ) );
		$next = "\nThe change is on the new branch $branch, not committed. Resolve the conflicts, stage the files with `git add` or `git rm`, then run:\n  bin/woopayments-port port --continue\nTo give up instead: $give_up\n";
		return $this->result( new PortReport( $plan, $tool, 'needs a person', $branch ), ExitCode::NEEDS_A_PERSON, $next, false );
	}

	/**
	 * What is on record about a port that waits for `port --continue`, or nothing. When its branch is gone, it was given up.
	 *
	 * @param Toolkit $tool The tool's parts.
	 * @return array{commit: string, base: string, branch: string, give_up: string}|null
	 */
	public static function waiting( Toolkit $tool ): ?array {
		$file = $tool->workshop->folder . '/pending.json';
		$note = is_file( $file ) ? Config::read( $file ) : null;
		if ( ! $note || ! $tool->checkout->has_branch( $note->text( 'branch' ) ) ) {
			return null;
		}
		return array(
			'commit'  => $note->text( 'commit' ),
			'base'    => $note->text( 'base' ),
			'branch'  => $note->text( 'branch' ),
			'give_up' => $note->text( 'give_up' ),
		);
	}

	/**
	 * Commits a port whose conflicts a person has resolved.
	 *
	 * @param Toolkit                                                                   $tool    The tool's parts.
	 * @param array{commit: string, base: string, branch: string, give_up: string}|null $waiting What is on record about it.
	 */
	private function finish( Toolkit $tool, ?array $waiting ): Result {
		if ( ! $waiting ) {
			throw new Stopped( 'No port is waiting to be continued.' );
		}
		$branch = $waiting['branch'];
		if ( $tool->checkout->head() !== $waiting['base'] || $tool->checkout->branch() !== $branch ) {
			throw new Stopped( "The port that is waiting is on the branch $branch, right on top of the commit it started from. Switch back to it first." );
		}
		$unresolved = $tool->checkout->unresolved();
		if ( $unresolved ) {
			throw new Stopped( "These files still have conflicts. Resolve and stage them:\n" . implode( "\n", $unresolved ) );
		}
		$unstaged = $tool->checkout->unstaged();
		if ( $unstaged ) {
			throw new Stopped( "These files have changes that are not staged. Run `git add` on them, or undo them:\n" . implode( "\n", $unstaged ) );
		}
		$source = SourceCommit::read( $tool->workshop, $waiting['commit'], SourceCommit::branch_start( $tool->workshop, $waiting['commit'] ) );
		$tool->self_check->stop_if_any( "data/name-table-pr-{$source->short_name()}.json" );
		$plan   = ( new PortPlanner( $tool ) )->plan( $source, $tool->checkout->head(), $tool->names_at( $tool->checkout->head() ) );
		$marked = $tool->checkout->with_conflict_marks( array_map( 'strval', array_keys( $plan->conflicts ) ) );
		if ( $marked ) {
			throw new Stopped( "These files still have conflict marks in them. Resolve and stage them:\n" . implode( "\n", $marked ) );
		}
		$commit = $tool->checkout->commit( $plan->message, $source->author );
		unlink( $tool->workshop->folder . '/pending.json' );
		return $this->done( $tool, $plan, $branch, $commit );
	}

	/**
	 * Reports a finished port, stores the report and says what to do next.
	 *
	 * @param Toolkit  $tool   The tool's parts.
	 * @param PortPlan $plan   The port.
	 * @param string   $branch The new branch.
	 * @param string   $commit The core commit.
	 */
	private function done( Toolkit $tool, PortPlan $plan, string $branch, string $commit ): Result {
		$by_hand = $tool->workshop->git->items( array( 'diff-tree', '-r', '-z', '--name-only', '--no-renames', $plan->tree, $commit ), "\0" );
		$report  = new PortReport( $plan, $tool, 'ported', $branch, $commit, $by_hand );
		$file    = $tool->workshop->folder . "/pull-request-$commit.md";
		file_put_contents( $file, $report->markdown() );
		$next = "\nCommitted " . substr( $commit, 0, 12 ) . " on the new branch $branch. The tool stops here. To open the pull request:\n"
			. '  git push -u origin ' . escapeshellarg( $branch ) . "\n"
			. '  gh pr create --repo woocommerce/woocommerce --base trunk --head ' . escapeshellarg( $branch ) . ' --title ' . escapeshellarg( "WooPayments: {$plan->title}" ) . ' --body-file ' . escapeshellarg( $file ) . "\n";
		return $this->result( $report, ExitCode::OK, $next, false );
	}

	/**
	 * Turns a report into the command's result.
	 *
	 * @param PortReport $report  The report.
	 * @param int        $status  The exit code.
	 * @param string     $next    What to do next.
	 * @param bool       $in_full Whether the terminal text lists every file.
	 */
	private function result( PortReport $report, int $status, string $next, bool $in_full ): Result {
		return new Result( $status, $report->text( $in_full ) . $next, $report->facts, $report->markdown() );
	}
}
