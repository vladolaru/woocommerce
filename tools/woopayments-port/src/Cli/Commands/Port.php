<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Cli\Commands;

use Automattic\WooCommerce\WooPaymentsPort\Cli\Command;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Input;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Result;
use Automattic\WooCommerce\WooPaymentsPort\ExitCode;
use Automattic\WooCommerce\WooPaymentsPort\Stages\Convert;
use Automattic\WooCommerce\WooPaymentsPort\Stages\Port\Apply;
use Automattic\WooCommerce\WooPaymentsPort\Stages\Port\Check;
use Automattic\WooCommerce\WooPaymentsPort\Stages\Port\Report;
use Automattic\WooCommerce\WooPaymentsPort\Stages\Progress;
use Automattic\WooCommerce\WooPaymentsPort\Stages\StageResult;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * Ports one extension pull request.
 */
final class Port implements Command {

	public const USAGE = 'port <pull request number, commit or branch> [options]';

	public const SUMMARY = 'Ports one extension pull request, merged or not, onto the current branch, as one commit made by git cherry-pick.';

	public const OPTIONS = array(
		'dry-run' => 'Convert the change and ask git whether it would apply, but change nothing here.',
		'force'   => 'Port a change again that is already in this core history.',
	);

	/** {@inheritdoc} */
	public function run( Input $input, Toolkit $tool ): Result {
		$wanted   = $input->only_argument( 'pull request number, commit or branch' );
		$progress = new Progress( "port $wanted", array( 'Check', 'Convert', 'Apply', 'Report' ) );
		try {
			$checked         = $progress->add( ( new Check( $tool ) )->run( $wanted, $input->has( 'force' ) ) );
			$progress->title = "port {$checked->change->label()}";
			$converted       = $progress->add( ( new Convert( $tool ) )->run( $checked->change, $checked->base, $tool->names_at( $checked->base ), true ) );
			if ( ! $converted->files ) {
				return $progress->ended( ExitCode::OK );
			}
			$applied = $progress->add( ( new Apply( $tool->core ) )->run( $checked, $converted, $input->has( 'dry-run' ) ) );
			$progress->add( ( new Report( $tool->core ) )->run( $checked, $converted, $applied ) );
			return $progress->ended( StageResult::OK === $applied->status ? ExitCode::OK : ExitCode::NEEDS_A_PERSON );
		} catch ( Stopped $reason ) {
			return $progress->stopped( $reason );
		}
	}
}
