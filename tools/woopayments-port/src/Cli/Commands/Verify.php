<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Cli\Commands;

use Automattic\WooCommerce\WooPaymentsPort\Cli\Command;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Input;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Result;
use Automattic\WooCommerce\WooPaymentsPort\ExitCode;
use Automattic\WooCommerce\WooPaymentsPort\Port\CommitVerifier;
use Automattic\WooCommerce\WooPaymentsPort\Port\PortReport;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * Checks one core commit against the tool.
 */
final class Verify implements Command {

	/** {@inheritdoc} */
	public static function usage(): string {
		return 'verify <core commit> [options]';
	}

	/** {@inheritdoc} */
	public static function summary(): string {
		return 'Makes one ported or imported core commit again, or the merge of the import, and says whether its files are exactly the tool\'s output.';
	}

	/** {@inheritdoc} */
	public static function options(): array {
		return array(
			'offline'  => 'Do not fetch the extension first; use what was fetched last.',
			'unmerged' => 'Accept that the extension change is not merged there yet, and check only the files.',
		);
	}

	/** {@inheritdoc} */
	public function run( Input $input, Toolkit $tool ): Result {
		$wanted = $input->only_argument( 'core commit' );
		$commit = $tool->checkout->git->id( "$wanted^{commit}" ) ?? throw new Stopped( "This checkout has no commit $wanted." );
		$tool->self_check->stop_if_any();
		$tool->update_extension( $input->has( 'offline' ) );
		$facts = ( new CommitVerifier( $tool ) )->verify( $commit, $input->has( 'offline' ), $input->has( 'unmerged' ) );
		$text  = 'Core commit ' . substr( $commit, 0, 12 ) . ', made from extension commit ' . substr( $facts['source'], 0, 12 ) . ": {$facts['source_title']}\n{$facts['checked']}\n"
			. PortReport::where( $facts['source_is_merged'] ) . " Read from: {$facts['main_branch']}.\n"
			. "Made with: {$facts['made_with']}. Checked with: {$facts['checked_with']}.\n";
		foreach ( $facts['problems'] as $problem ) {
			$text .= "Problem: $problem\n";
		}
		if ( $facts['differences'] && $facts['made_with'] !== $facts['checked_with'] ) {
			$text .= "A difference below can come from the tool, if it is not the same one. To rule that out, run this from a checkout of the commit itself.\n";
		}
		foreach ( $facts['new_names'] as $old => $new ) {
			$text .= "New name, given by the rules; review it like code: $old -> $new\n";
		}
		if ( $facts['identical'] ) {
			$text .= "Identical to the tool's output, file by file.\n";
		} elseif ( ! $facts['differences'] ) {
			$text .= "The files are the tool's output, but this commit is not in order: see the problem above.\n";
		} else {
			$text .= count( $facts['differences'] ) . " files differ from the tool's output (-), as a person changed them (+):\n";
		}
		foreach ( $facts['differences'] as $path => $diff ) {
			$text .= "\n$path" . ( isset( $facts['conflicts'][ $path ] ) ? " (conflict, resolved by a person: {$facts['conflicts'][ $path ]})" : '' ) . "\n$diff\n";
		}
		return new Result( $facts['identical'] ? ExitCode::OK : ExitCode::FINDINGS, $text, $facts );
	}
}
