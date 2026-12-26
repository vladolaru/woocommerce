<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Cli\Commands;

use Automattic\WooCommerce\WooPaymentsPort\Cli\Command;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Input;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Result;
use Automattic\WooCommerce\WooPaymentsPort\ExitCode;
use Automattic\WooCommerce\WooPaymentsPort\Import\ImportVerifier;
use Automattic\WooCommerce\WooPaymentsPort\Stages\Convert;
use Automattic\WooCommerce\WooPaymentsPort\Stages\Progress;
use Automattic\WooCommerce\WooPaymentsPort\Stages\Verify\Compare;
use Automattic\WooCommerce\WooPaymentsPort\Stages\Verify\Read;
use Automattic\WooCommerce\WooPaymentsPort\Stages\Verify\Report;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * Checks one ported core commit, file by file, for the person who reviews it.
 */
final class Verify implements Command {

	public const USAGE = 'verify <core commit> [options]';

	public const SUMMARY = 'Says which files of a ported core commit are exactly the extension\'s, which ones git merged, and which ones a person must read.';

	public const OPTIONS = array();

	/** {@inheritdoc} */
	public function run( Input $input, Toolkit $tool ): Result {
		$wanted = $input->only_argument( 'core commit' );
		$import = ( new ImportVerifier( $tool ) )->result( $wanted ); // Import only.
		if ( null !== $import ) { // Import only.
			return $import; // Import only.
		} // Import only.
		$progress = new Progress( "verify $wanted", array( 'Read', 'Convert', 'Compare', 'Report' ) );
		try {
			$read            = $progress->add( ( new Read( $tool ) )->run( $wanted ) );
			$progress->title = "verify $wanted, port of {$read->change->label()}";
			$converted       = $progress->add( ( new Convert( $tool ) )->run( $read->change, $read->base, $tool->names_at( $read->commit ), false ) );
			$compared        = $progress->add( ( new Compare( $tool ) )->run( $read, $converted ) );
			$progress->add( ( new Report( $tool ) )->run( $read, $converted, $compared ) );
			return $progress->ended( $compared->to_read || $read->previous ? ExitCode::FINDINGS : ExitCode::OK );
		} catch ( Stopped $reason ) {
			return $progress->stopped( $reason );
		}
	}
}
