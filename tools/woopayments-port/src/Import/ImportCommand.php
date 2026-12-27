<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Import;

use Automattic\WooCommerce\WooPaymentsPort\Cli\Command;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Input;
use Automattic\WooCommerce\WooPaymentsPort\Cli\PullRequestText;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Result;
use Automattic\WooCommerce\WooPaymentsPort\ExitCode;
use Automattic\WooCommerce\WooPaymentsPort\Git\Git;
use Automattic\WooCommerce\WooPaymentsPort\Requirements;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\NamesInDocTags;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\OtherFiles;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rules\TextDomains;
use Automattic\WooCommerce\WooPaymentsPort\Stages\Convert;
use Automattic\WooCommerce\WooPaymentsPort\Stages\ConvertResult;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * Makes the first import.
 */
final class ImportCommand implements Command {

	public const USAGE = 'import [options]';

	public const SUMMARY = 'Makes the first import, with the extension\'s history, on a new branch that is not connected to core yet.';

	public const OPTIONS = array(
		'dry-run'      => 'Make the import outside the checkout, show it and list what stops the real one, but add no branch.',
		'practice'     => 'Make the branch although something stops the real import. Its last commit says that it is for practice, so it has another id. With --dry-run: show that import.',
		'branch='      => 'Name of the new branch. Default: woopayments-import.',
		'markdown'     => 'Print the text for the pull request description.',
		'only-convert' => 'For the tool itself: convert the extension commits given, and keep the results for the import.',
	);

	/**
	 * What the pull request of the import needs besides the tool's output. The tool decides none of it. The README says the same.
	 */
	public const BESIDES = array(
		'**PHPUnit:** keep the carried PHP tests, `plugins/woocommerce/tests/php/src/Internal/WooPayments`, out of core\'s suites in `phpunit.xml` until they have a start-up of their own, or bring that start-up in the same pull request: otherwise the first of them that reads `WCPAY_ABSPATH` ends the process, and core\'s own PHPUnit jobs fail for every later pull request.',
		'**PHPStan, PHPCS and ESLint:** decide how each one treats the carried folders, because all three fail on them; PHPStan then fails for every later pull request that changes PHP, and whoever edits a carried PHP file gets its old errors.',
		'**Stylelint, and ESLint for plain scripts:** leave the carried files in `plugins/woocommerce/client/legacy/` out, with the pattern `css/woopayments-*.scss` in `ignoreFiles` of its `.stylelintrc` and the line `js/admin/woopayments-*.js` in `globalIgnores` of its `eslint.config.mjs`, because both find errors in them, nearly all about spacing; the automatic fix is no way out: in a trial, 27 of the extension\'s 58 past changes to these stylesheets collided with a corrected copy.',
		'**Jest for the carried client:** give its settings a stand-in for images that answers with the address as the client writes it, `assets/images/...`; that is a file of 13 lines and one line in `jest.config.js`. The extension\'s own stand-in counts from the folder where Jest runs, and with it 19 expected addresses in five test files are wrong in core.',
		'**Lines that a person corrects:** make the corrections that the text for this pull request lists, from the rows with `in_core` in `config/exceptions.json`. One is easy to miss, because only its test fails: the address of `visa.svg` in the test of the order success page.',
		'**`.gitignore`:** make an exception for `plugins/woocommerce/src/Internal/WooPayments/Vendor/`, because on a Mac core\'s rule `vendor/` hides new files there.',
		'**New functions:** decide whether `plugins/woocommerce/bin/check-new-functions.php` skips `plugins/woocommerce/includes/woopayments/`, because core allows no new global functions and this check finds the carried ones.',
		'**Email templates:** decide how PHPCS treats the carried templates with `ipp-receipt` in their names, because they lie among core\'s own in `plugins/woocommerce/templates/emails/` and it finds errors in them.',
		'**Markdown:** decide whether Markdown lint skips the carried folders, because it finds mistakes in most of their Markdown files.',
	);

	/** What is known about the second item. A fact and no advice. The README has it too. */
	public const MEASURED = 'Measured in a rehearsal: the carried PHP code passes its own rules inside core (the extension\'s PHPCS ruleset, adapted for the conversion, finds nothing, and PHPStan at the extension\'s level finds nothing beyond a baseline of its own), so leaving it out of core\'s rules need not mean leaving it unchecked.';

	/** {@inheritdoc} */
	public function run( Input $input, Toolkit $tool ): Result {
		if ( $input->has( 'only-convert' ) ) {
			array_map( ( new TreeStore( $tool ) )->get( ... ), $input->arguments, array_fill( 0, count( $input->arguments ), $tool->names() ) );
			return new Result( ExitCode::OK, '', array() );
		}
		$is_dry_run  = $input->has( 'dry-run' );
		$is_practice = $input->has( 'practice' );
		if ( $tool->core->uncommitted() ) {
			throw new Stopped( "The checkout has uncommitted changes. Commit or stash them first:\n" . implode( "\n", array_slice( $tool->core->uncommitted(), 0, 10 ) ) );
		}
		$branch     = $input->value( 'branch' ) ?? 'woopayments-import';
		$new_branch = new NewBranch( $tool->core->folder, $branch );
		if ( ! $is_dry_run ) {
			$new_branch->must_be_free();
		}
		$names    = $tool->names();
		$workshop = new Workshop( $tool );
		$check    = new ImportCheck( $tool );
		$missing  = $is_dry_run || $is_practice ? $check->missing_rows() : '';
		if ( '' !== $missing ) {
			throw new Stopped( "The import stops here, before it converts the history. Without what is named below there is no import, not even a dry run or one for practice. `doctor` names it too, in seconds.\n\n$missing" );
		}
		$problems = implode( "\n\n", array_filter( array( ...array_map( static fn( \Closure $check ): string => $check(), array_values( Requirements::checks( $tool ) ) ), $check->problems( $names ) ) ) );
		if ( '' !== $problems && ! $is_dry_run && ! $is_practice ) {
			throw new Stopped( "The import cannot run yet. Its result would not work in core, or could not be checked. `doctor` shows this list too.\n\n$problems" );
		}
		$plan  = ( new ImportPlanner( $tool, $names, $is_practice ) )->plan();
		$git   = $workshop->git;
		$files = array_keys( $git->files( $plan->result ) );
		$slugs = self::slugs( $git, $plan->result );
		$text  = $this->text( $plan, count( $files ) ) . ( ! $slugs ? '' : "\nLines that still say `" . TextDomains::OLD . '`, ' . array_sum( $slugs ) . ' in ' . count( $slugs ) . " files. That is right for a slug and wrong for a text domain:\n" . implode( '', array_map( static fn( string $path, int $count ): string => "  $path: $count\n", array_keys( $slugs ), $slugs ) ) );
		if ( $is_dry_run ) {
			$text .= "\nThis was a dry run: the checkout is untouched. --json lists every file.\n"
				. ( '' === $problems ? "Without --dry-run the tool would create the branch $branch at $plan->result.\n" : "\nTHE REAL IMPORT WOULD STOP HERE.\n\n$problems\n" );
		} else {
			$new_branch->make( $workshop, $plan->result );
			$text .= "\nThe import is on the new branch $branch. The tool stops here. To bring it into the current branch, as a merge commit:\n  git merge --no-ff --allow-unrelated-histories " . escapeshellarg( $branch ) . "\nThen check that merge: tools/woopayments-port/bin/woopayments-port verify HEAD\n"
				. self::after_the_merge( $plan );
		}
		$text .= "\nTHE PULL REQUEST OF THE IMPORT NEEDS MORE THAN THIS. The tool decides none of it, core's maintainers do:\n\n" . self::besides()
			. ( $is_practice && ! $is_dry_run ? "\nTHIS IS FOR PRACTICE. Do not merge it into core.\n" : '' );
		$facts = array(
			'result'              => $is_dry_run ? 'dry run' : ( $is_practice ? 'practice' : 'imported' ),
			'problems'            => $problems,
			'tool'                => Toolkit::VERSION,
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
			'slugs'               => $slugs,
			'old_names_in_tags'   => self::old_names_in_doc_tags( $plan ),
			'besides'             => self::BESIDES,
		);
		return new Result( $is_dry_run && '' !== $problems ? ExitCode::FINDINGS : ExitCode::OK, $text, $facts, $this->markdown( $plan, $tool, count( $files ), $problems, $is_practice ) );
	}

	/**
	 * How many lines of each file still have the extension's slug as a text of its own.
	 *
	 * @param Git    $git    The workshop.
	 * @param string $commit The import.
	 * @return array<string, int> Keyed by core path.
	 */
	private static function slugs( Git $git, string $commit ): array {
		$counts = array();
		foreach ( explode( "\n", trim( $git->attempt( array( 'grep', '--count', '-I', '-E', Convert::SLUG, $commit ), array( 0, 1 ) )[1] ) ) as $line ) {
			if ( 1 === preg_match( '/^[^:]+:(.+):(\d+)$/D', $line, $found ) ) {
				$counts[ $found[1] ] = (int) $found[2];
			}
		}
		return $counts;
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
			. '  doc tags  ' . self::old_names_in_doc_tags( $plan ) . " lines have a doc tag that no rule reads, with an old class name\n"
			. ( $plan->broken ? "\n" . ConvertResult::BROKEN . "\n" . OtherFiles::text( $plan->broken ) : '' );
	}

	/**
	 * How many lines have an old class name in a doc tag that no rule reads. The list of places for a person names them.
	 *
	 * @param ImportPlan $plan The import.
	 */
	private static function old_names_in_doc_tags( ImportPlan $plan ): int {
		return count( array_filter( $plan->broken, static fn( array $place ): bool => str_starts_with( $place['why'], NamesInDocTags::WHY ) ) );
	}

	/**
	 * What the pull request needs besides, as list items, and what is known about it.
	 */
	private static function besides(): string {
		return implode( '', array_map( static fn( string $item ): string => "- $item\n", self::BESIDES ) ) . "\n" . self::MEASURED . "\n";
	}

	/**
	 * What a person adds after the merge, with the exact lines. The id of the commit that renames exists only now.
	 *
	 * @param ImportPlan $plan The import.
	 */
	private static function after_the_merge( ImportPlan $plan ): string {
		return <<<TEXT

After that, in one more commit on the same branch, add these two things.

To the file .git-blame-ignore-revs in core's top folder, so that `git blame` names who wrote a line and not the commit that renamed it:

# WooPayments: the commit that applies core's class names and namespaces to the imported code.
$plan->rules

To core's AGENTS.md, for engineers and agents:

## WooPayments

- Its code came from the repository `Automattic/woocommerce-payments`, with its history. Later changes there are ported one by one with `tools/woopayments-port`. Its README says how.
- **Old and new places:** `tools/woopayments-port/config/layout.json` says where each folder went. `tools/woopayments-port/data/name-table*.json` have the old and the new name of each class.
- **Who wrote a line:** run `git config blame.ignoreRevsFile .git-blame-ignore-revs` once in your clone. GitHub reads that file by itself.

TEXT;
	}

	/**
	 * The text for the pull request's description.
	 *
	 * @param ImportPlan $plan     The import.
	 * @param Toolkit    $tool     The tool's parts.
	 * @param int        $files    Number of files core gets.
	 * @param string     $problems What stops the real import.
	 * @param bool       $is_practice Whether the import is only for practice.
	 */
	private function markdown( ImportPlan $plan, Toolkit $tool, int $files, string $problems, bool $is_practice ): string {
		$check   = new ImportCheck( $tool );
		$repairs = $check->known_to_be_wrong( $plan->tip );
		$missing = $check->accepted_names( $plan->tip );
		$changes = ( '' === $problems ? '' : "**This import is not ready: the tool lists reasons why it would not work in core.** Run `import --dry-run` to see them.\n\n" )
			. "Imports the WooPayments extension up to commit `$plan->tip`, with its history: $files files.\n\n"
			. "**What to review**\n"
			. '- The commits are the output of `' . Toolkit::VERSION . "` and nothing else. Review the tool, its configuration and its name table, not the files. `REVIEW.md` in its folder is the checklist.\n"
			. "- Names: they cannot change after a release. The README says in which order to read them.\n"
			. "- History: $plan->commits commits up to `$plan->base`, with files at their core paths and contents as they were written.\n"
			. "- Rules: `$plan->rules` applies the rules. It moves no file.\n"
			. "- After that: $plan->later extension commits, rewritten, with their authors and dates.\n"
			. ( $plan->removed ? "- Removals: `$plan->result` removes " . count( $plan->removed ) . " files that core does not carry, listed with reasons in the tool's `config/layout.json`.\n" : '' )
			. "\n"
			. "**What people must still do**\n"
			. ( $repairs ? '- ' . ImportCheck::REPAIRS . "\n" . ImportCheck::lines( $repairs ) : '' )
			. ( $missing ? "- These lines use a name that core does not have, and a person accepted that:\n" . ImportCheck::lines( $missing ) : '' )
			. ( $plan->broken ? '- ' . ConvertResult::BROKEN . "\n\n```text\n" . OtherFiles::text( $plan->broken ) . "```\n\n" : '' )
			. "- Add `.git-blame-ignore-revs` and the notes in `AGENTS.md`. `import` prints the lines.\n"
			. "- Run the result in a store, with its tests. The tool does not show that the code works.\n\n"
			. "**What this pull request needs besides the tool's output**, as decisions for core's maintainers\n" . self::besides() . "\n"
			. '**How to merge**: with a merge commit, never squashed or rebased. An administrator has to allow that, because core\'s trunk takes only squashed pull requests. `docs/MERGING.md` in the tool\'s folder says why and how.';
		$steps   = array(
			'Make the import again: `tools/woopayments-port/bin/woopayments-port import --dry-run' . ( $is_practice ? ' --practice' : '' ) . "`. The last commit must be `$plan->result`.",
			'Check out the merge commit of the import and run `tools/woopayments-port/bin/woopayments-port verify HEAD`. ' . ( $is_practice ? 'For this import, which is for practice, it must say that the files are the tool\'s output but that the commit is not in order, and end with exit code 1.' : 'It must say that the commit is identical to the tool\'s output.' ),
		);
		return PullRequestText::fill( $changes, $steps, 'The tool wrote no entry for the import.' );
	}
}
