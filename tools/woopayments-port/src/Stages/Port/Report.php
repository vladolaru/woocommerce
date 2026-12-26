<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Stages\Port;

use Automattic\WooCommerce\WooPaymentsPort\Files;
use Automattic\WooCommerce\WooPaymentsPort\Git\Core;
use Automattic\WooCommerce\WooPaymentsPort\Stages\ConvertResult;
use Automattic\WooCommerce\WooPaymentsPort\Stages\StageResult;

/**
 * Says what a person needs after a port, and writes the text for the pull request.
 */
final class Report {

	/**
	 * Takes the core clone.
	 *
	 * @param Core $core The core clone.
	 */
	public function __construct( private readonly Core $core ) {
	}

	/**
	 * Makes the report.
	 *
	 * @param CheckResult   $checked   The change and where it goes.
	 * @param ConvertResult $converted The change in core's shape.
	 * @param ApplyResult   $applied   What git made of it.
	 */
	public function run( CheckResult $checked, ConvertResult $converted, ApplyResult $applied ): StageResult {
		$details = array();
		if ( $applied->collided ) {
			$details[] = StageResult::listed( 'Collided', $applied->collided );
		}
		$details[] = 'The extension\'s change, converted: git show ' . substr( $applied->converted, 0, 12 );
		if ( $converted->names ) {
			$details[] = StageResult::listed( 'New names', array_map( static fn( string $old, array $row ): string => "$old -> {$row['name']} ({$row['from']})", array_keys( $converted->names ), $converted->names ) );
		}
		array_push( $details, ...$converted->skipped(), ...$converted->for_a_person() );
		$facts = array();
		if ( ! $applied->is_dry_run ) {
			// In git's own folder: it is no part of any commit, and nothing reads it back.
			$file = trim( $this->core->git->run( array( 'rev-parse', '--path-format=absolute', '--git-path', "woopayments-port-{$checked->change->short_name()}.md" ) ) );
			Files::write( $file, PullRequest::text( $checked, $converted, $applied ) );
			$details[] = "Text for the pull request: $file";
			$details[] = self::next( $applied );
			$facts     = array( 'pull_request_text' => $file );
		}
		return new StageResult( '', '', $details, $facts );
	}

	/**
	 * What to do next.
	 *
	 * @param ApplyResult $applied What git made of the change.
	 */
	private static function next( ApplyResult $applied ): string {
		$verify = 'tools/woopayments-port/bin/woopayments-port verify HEAD';
		$finish = "git cherry-pick --continue, then: $verify      To give up: git cherry-pick --abort";
		return 'Next: ' . match ( true ) {
			null !== $applied->commit     => $verify,
			array() !== $applied->collided => "fix the files that collided, git add them, then: $finish",
			default                        => "correct what git says, then: $finish",
		};
	}
}
