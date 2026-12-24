<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Port;

use Automattic\WooCommerce\WooPaymentsPort\Cli\PullRequestText;
use Automattic\WooCommerce\WooPaymentsPort\Git\Trailers;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\OtherFiles;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * The facts about a port, in three forms: for the terminal, as JSON, and as text for the pull request.
 */
final class PortReport {

	/** What to say above the list of places that a person must correct. */
	public const BROKEN = 'The tool does not correct these places. Each is a path in a script or stylesheet that does not lead to the same file in core, or a heredoc in PHP that holds the old name of a class. Correct them by hand:';

	/**
	 * The facts; the other two forms only present these.
	 *
	 * @var array<string, mixed>
	 */
	public readonly array $facts;

	/**
	 * Collects the facts.
	 *
	 * @param PortPlan     $plan    The port.
	 * @param Toolkit      $tool    The tool's parts.
	 * @param string       $result  One of: dry run, ported, nothing to port, needs a person.
	 * @param string       $branch  Core branch with the port.
	 * @param string|null  $commit  The core commit, once there is one.
	 * @param list<string> $by_hand Files where the commit is not what the tool made.
	 */
	public function __construct( private readonly PortPlan $plan, private readonly Toolkit $tool, string $result, string $branch, private readonly ?string $commit = null, private readonly array $by_hand = array() ) {
		$this->facts = array(
			'result'          => $result,
			'source'          => array(
				'pull_request' => $plan->source->pull_request,
				'commit'       => $plan->source->commit,
				'since'        => $plan->source->before,
				'title'        => $plan->title,
				'is_merged'    => $plan->is_merged,
				'author'       => $plan->source->author['GIT_AUTHOR_NAME'],
			),
			'tool'            => $tool->version(),
			'core'            => array(
				'base'   => $plan->base,
				'branch' => $plan->is_empty() ? null : $branch,
				'commit' => $commit,
				'tree'   => $plan->tree,
			),
			'files'           => $plan->files,
			'added_by_tool'   => array_keys( $plan->added ),
			'conflicts'       => $plan->conflicts,
			'changed_by_hand' => $by_hand,
			'not_ported'      => $plan->skipped,
			'proposed_names'  => $plan->names,
			'for_a_person'    => $plan->notes,
			'broken'          => $plan->broken,
			'commit_message'  => $plan->message,
		);
	}

	/**
	 * The summary for the terminal.
	 *
	 * @param bool $in_full Whether to list every file and show the commit message.
	 */
	public function text( bool $in_full ): string {
		$source = $this->plan->source;
		$lines  = array( ( null === $source->pull_request ? '' : "Pull request $source->pull_request, " ) . 'extension commit ' . substr( $source->commit, 0, 12 ) . ": {$this->plan->title}", self::where( $this->plan->is_merged ) . " Read from: {$this->tool->main_branch()}." );
		if ( $this->plan->is_empty() ) {
			$lines[] = $this->plan->rewritten[0] === $this->plan->rewritten[1] ? 'Nothing to port: this change does not touch any code that core carries.' : 'Nothing to port: core already has this change.';
		} else {
			$lines[] = 'Files: ' . $this->files_by_change() . '.';
			foreach ( $in_full ? $this->plan->files : array() as $file ) {
				$lines[] = sprintf( '  %-8s %s', $file['change'], ( null === $file['core_before'] ? '' : "{$file['core_before']} -> " ) . $file['core'] );
				$lines[] = '           from ' . ( $file['extension'] ?? 'the tool itself (generated file)' );
			}
			foreach ( array_keys( $this->plan->added ) as $path ) {
				$lines[] = "  written by the tool: $path";
			}
		}
		foreach ( $this->plan->conflicts as $path => $kind ) {
			$lines[] = "Conflict ($kind): $path";
		}
		foreach ( $this->by_hand as $path ) {
			$lines[] = "Changed by hand: $path";
		}
		foreach ( $this->plan->names as $old => $row ) {
			$lines[] = "New name: $old -> {$row['name']}";
		}
		foreach ( $this->plan->skipped as $why => $paths ) {
			$lines[] = 'Not ported, ' . count( $paths ) . " $why: " . $this->some( $paths, $in_full ? count( $paths ) : 3 );
		}
		foreach ( $this->plan->notes as $note ) {
			$lines[] = "For a person: $note";
		}
		if ( $this->plan->broken ) {
			$lines[] = 'For a person: ' . self::BROKEN . "\n" . rtrim( OtherFiles::text( $this->plan->broken ) );
		}
		if ( $in_full && ! $this->plan->is_empty() ) {
			$lines[] = "Commit message:\n  " . str_replace( "\n", "\n  ", rtrim( $this->plan->message ) );
		}
		return implode( "\n", $lines ) . "\n";
	}

	/**
	 * The text for the pull request's description.
	 */
	public function markdown(): string {
		$source  = $this->plan->source;
		$address = Trailers::values( $this->plan->message, Trailers::PULL_REQUEST );
		$name    = $address ? "$address[0] (extension commit `$source->commit`)" : "extension commit `$source->commit`";
		$lines   = array( "Ports $name into the built-in WooPayments code. " . self::where( $this->plan->is_merged ) );
		$lines[] = '';
		$lines[] = "**What the tool did** (`{$this->facts['tool']}`, on core commit `" . substr( $this->plan->base, 0, 12 ) . '`)';
		$lines[] = '- Files: ' . $this->files_by_change() . '.';
		foreach ( $this->plan->skipped as $why => $paths ) {
			$lines[] = '- Not ported, ' . count( $paths ) . " $why: " . $this->some( $paths, 5, '`' ) . '.';
		}
		$lines[] = '';
		$lines[] = '**What a person did or must check**';
		foreach ( $this->plan->conflicts as $path => $kind ) {
			$lines[] = "- Conflict ($kind), " . ( null === $this->commit ? 'for a person to resolve' : 'resolved by a person' ) . ": `$path`.";
		}
		$lines[] = $this->by_hand ? '- Files that differ from the tool\'s output: ' . $this->some( $this->by_hand, count( $this->by_hand ), '`' ) . '. Review these line by line.' : '- No file differs from the tool\'s output.';
		foreach ( $this->plan->names as $old => $row ) {
			$lines[] = "- New name: `$old` becomes `{$row['name']}`.";
		}
		foreach ( $this->plan->notes as $note ) {
			$lines[] = "- $note";
		}
		if ( $this->plan->broken ) {
			$lines[] = '- ' . self::BROKEN . "\n\n```text\n" . OtherFiles::text( $this->plan->broken ) . "```\n";
		}
		$entries = array_filter( array_keys( $this->plan->added ), static fn( string $path ): bool => str_contains( $path, '/changelog/' ) );
		return PullRequestText::fill(
			implode( "\n", $lines ),
			array( 'Check the commit against the tool: `tools/woopayments-port/bin/woopayments-port verify ' . ( $this->commit ?? '<commit>' ) . '`. ' . ( $this->by_hand ? 'It must show only the differences named above.' : 'It must say that the commit is identical to the tool\'s output.' ) . ( $this->plan->is_merged ? '' : ' Until the extension\'s change is merged it reports that as a problem. With `--unmerged` it checks only the files. Merge the extension\'s change first.' ) ),
			$entries ? 'The commit has the entry `' . implode( '`, `', $entries ) . '`.' : 'The tool wrote no entry; see above.'
		);
	}

	/**
	 * Where the extension commit is, as a sentence.
	 *
	 * @param bool $is_merged Whether it is on the extension's main branch.
	 */
	public static function where( bool $is_merged ): string {
		return $is_merged ? 'The extension commit is on the extension\'s main branch.' : 'The extension commit is NOT on the extension\'s main branch: nobody may have approved it there.';
	}

	/**
	 * How many files changed, by kind of change.
	 */
	private function files_by_change(): string {
		$parts = array();
		foreach ( array_count_values( array_column( $this->plan->files, 'change' ) ) as $name => $count ) {
			$parts[] = "$count $name";
		}
		return $parts ? implode( ', ', $parts ) : 'none';
	}

	/**
	 * The first items of a list, and how many more there are.
	 *
	 * @param list<string> $items The list.
	 * @param int          $limit How many to show.
	 * @param string       $quote What to put around each item.
	 */
	private function some( array $items, int $limit, string $quote = '' ): string {
		$shown = array_map( static fn( string $item ): string => $quote . $item . $quote, array_slice( $items, 0, $limit ) );
		return implode( ', ', $shown ) . ( count( $items ) > $limit ? ' and ' . ( count( $items ) - $limit ) . ' more' : '' );
	}
}
