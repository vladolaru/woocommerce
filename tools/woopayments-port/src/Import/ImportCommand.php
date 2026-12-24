<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Import;

use Automattic\WooCommerce\WooPaymentsPort\Cli\Command;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Input;
use Automattic\WooCommerce\WooPaymentsPort\Cli\PullRequestText;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Result;
use Automattic\WooCommerce\WooPaymentsPort\Cli\UsageError;
use Automattic\WooCommerce\WooPaymentsPort\Config;
use Automattic\WooCommerce\WooPaymentsPort\ExitCode;
use Automattic\WooCommerce\WooPaymentsPort\Port\PortReport;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\OtherFiles;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * Makes the first import.
 */
final class ImportCommand implements Command {

	/** {@inheritdoc} */
	public static function usage(): string {
		return 'import [options]';
	}

	/** {@inheritdoc} */
	public static function summary(): string {
		return 'Makes the first import, with the extension\'s history, on a new branch that is not connected to core yet.';
	}

	/** {@inheritdoc} */
	public static function options(): array {
		return array(
			'dry-run'  => 'Make the import outside the checkout, show it and list what stops the real one, but add no branch.',
			'practice' => 'Make the branch although something stops the real import. Its last commit says that it is for practice.',
			'branch='  => 'Name of the new branch. Default: woopayments-import.',
			'offline'  => 'Do not fetch the extension first; use what was fetched last.',
			'markdown' => 'Print the text for the pull request description.',
		);
	}

	/** {@inheritdoc} */
	public function run( Input $input, Toolkit $tool ): Result {
		$is_dry_run  = $input->has( 'dry-run' );
		$is_practice = $input->has( 'practice' );
		if ( $is_dry_run && $is_practice ) {
			throw new UsageError( 'Give --dry-run or --practice, not both.' );
		}
		$tool->checkout->require_clean();
		$branch = $input->value( 'branch' ) ?? 'woopayments-import';
		if ( ! $is_dry_run ) {
			$tool->checkout->require_new_branch( $branch );
		}
		$tool->update_extension( $input->has( 'offline' ) );
		$names    = $tool->names_at( $tool->checkout->head() );
		$problems = implode( "\n\n", array_filter( array( $tool->self_check->files_problem(), $tool->self_check->parser_problem(), ( new ImportCheck( $tool ) )->problems() ) ) );
		if ( '' !== $problems && ! $is_dry_run && ! $is_practice ) {
			throw new Stopped( "The import cannot run yet. Its result would not work in core, or could not be checked.\n\n$problems" );
		}
		$plan  = ( new ImportPlanner( $tool, $names, $is_practice ) )->plan();
		$git   = $tool->workshop->git;
		$files = array_keys( $git->files( $plan->result ) );
		$text  = $this->text( $plan, count( $files ) );
		if ( $is_dry_run ) {
			$text .= "\nThis was a dry run: the checkout is untouched. --json lists every file.\n"
				. ( '' === $problems ? "Without --dry-run the tool would create the branch $branch at $plan->result.\n" : "\nTHE REAL IMPORT WOULD STOP HERE.\n\n$problems\n" );
		} else {
			$tool->checkout->add_branch( $tool->workshop, $plan->result, $branch );
			$text .= "\nThe import is on the new branch $branch. The tool stops here. To bring it into the current branch, as a merge commit:\n  git merge --no-ff --allow-unrelated-histories " . escapeshellarg( $branch ) . "\nThen check that merge: bin/woopayments-port verify HEAD\n"
				. ( $is_practice ? "\nTHIS IS FOR PRACTICE. Do not merge it into core.\n" : '' );
		}
		$facts = array(
			'result'              => $is_dry_run ? 'dry run' : ( $is_practice ? 'practice' : 'imported' ),
			'problems'            => $problems,
			'tool'                => $tool->version(),
			'base'                => $plan->base,
			'tip'                 => $plan->tip,
			'branch'              => $branch,
			'commits_in_history'  => $plan->commits,
			'commits_after_base'  => $plan->later,
			'history'             => $plan->history,
			'rules'               => $plan->rules,
			'line'                => $plan->line,
			'last_commit'         => $plan->result,
			'tree'                => $git->id( "$plan->result^{tree}" ),
			'files_added_to_core' => $files,
			'removed'             => $plan->removed,
			'broken'              => $plan->broken,
		);
		return new Result( $is_dry_run && '' !== $problems ? ExitCode::FINDINGS : ExitCode::OK, $text, $facts, $this->markdown( $plan, $tool, count( $files ), $problems ) );
	}

	/**
	 * The summary for the terminal.
	 *
	 * @param ImportPlan $plan  The import.
	 * @param int        $files Number of files core gets.
	 */
	private function text( ImportPlan $plan, int $files ): string {
		return "Import of the extension up to $plan->tip, $files files in core.\n"
			. "  history   $plan->commits commits up to $plan->base, files at their core paths, contents as written\n"
			. "  rules     $plan->rules applies the rules and moves no file\n"
			. "  commits   $plan->later rewritten commits after that\n"
			. "  removals  $plan->result removes " . count( $plan->removed ) . " files that core does not carry\n"
			. ( $plan->broken ? "\n" . PortReport::BROKEN . "\n" . OtherFiles::text( $plan->broken ) : '' );
	}

	/**
	 * The text for the pull request's description.
	 *
	 * @param ImportPlan $plan     The import.
	 * @param Toolkit    $tool     The tool's parts.
	 * @param int        $files    Number of files core gets.
	 * @param string     $problems What stops the real import.
	 */
	private function markdown( ImportPlan $plan, Toolkit $tool, int $files, string $problems ): string {
		$repairs  = ( new ImportCheck( $tool ) )->known_to_be_wrong( $plan->tip );
		$accepted = $tool->exceptions->rows( 'removed_code' );
		$changes  = ( '' === $problems ? '' : "**This import is not ready: the tool lists reasons why it would not work in core.** Run `import --dry-run` to see them.\n\n" )
			. "Imports the WooPayments extension up to commit `$plan->tip`, with its history: $files files.\n\n"
			. "**What to review**\n"
			. "- The commits are the output of `{$tool->version()}` and nothing else. Review the tool, its configuration and its name table, not the files. `REVIEW.md` in its folder is the checklist.\n"
			. "- Names: they cannot change after a release. The README says in which order to read them.\n"
			. "- History: $plan->commits commits up to `$plan->base`, with files at their core paths and contents as they were written.\n"
			. "- Rules: `$plan->rules` applies the rules. It moves no file.\n"
			. "- After that: $plan->later extension commits, rewritten, with their authors and dates.\n"
			. ( $plan->removed ? "- Removals: `$plan->result` removes " . count( $plan->removed ) . " files that core does not carry, listed with reasons in the tool's `config/layout.json`.\n" : '' )
			. "\n"
			. "**What people must still do**\n"
			. ( $repairs ? "- Repair these lines, which are known to be wrong in core:\n" . self::lines( $repairs ) : '' )
			. ( $accepted ? "- These lines use removed code and were accepted for now:\n" . self::lines( $accepted ) : '' )
			. ( $plan->broken ? '- ' . PortReport::BROKEN . "\n\n```text\n" . OtherFiles::text( $plan->broken ) . "```\n\n" : '' )
			. "- Run the result in a store, with its tests. The tool does not show that the code works.\n\n"
			. '**How to merge**: with a merge commit, never squashed or rebased. `docs/MERGING.md` in the tool\'s folder says why.';
		$steps    = array(
			"Make the import again: `tools/woopayments-port/bin/woopayments-port import --dry-run`. The last commit must be `$plan->result`.",
			'Check out the merge commit of the import and run `tools/woopayments-port/bin/woopayments-port verify HEAD`. It must say that the commit is identical to the tool\'s output.',
		);
		return PullRequestText::fill( $changes, $steps, 'The tool wrote no entry for the import.' );
	}

	/**
	 * Rows of config/exceptions.json as list items.
	 *
	 * @param array<Config> $rows The rows.
	 */
	private static function lines( array $rows ): string {
		return implode( '', array_map( static fn( Config $row ): string => "  - `{$row->text( 'file' )}`: `{$row->text( 'line' )}` {$row->text( 'reason' )}\n", $rows ) );
	}
}
