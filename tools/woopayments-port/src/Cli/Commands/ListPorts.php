<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Cli\Commands;

use Automattic\WooCommerce\WooPaymentsPort\Cli\Command;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Input;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Result;
use Automattic\WooCommerce\WooPaymentsPort\ExitCode;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * Lists what has been ported and what has not.
 */
final class ListPorts implements Command {

	/** {@inheritdoc} */
	public static function usage(): string {
		return 'list [options]';
	}

	/** {@inheritdoc} */
	public static function summary(): string {
		return 'Lists the extension commits since the import that are not in core yet, and any that are there twice.';
	}

	/** {@inheritdoc} */
	public static function options(): array {
		return array( 'offline' => 'Do not fetch the extension first; use what was fetched last.' );
	}

	/** {@inheritdoc} */
	public function run( Input $input, Toolkit $tool ): Result {
		$tool->update_extension( $input->has( 'offline' ) );
		$ported  = $tool->checkout->ported( $tool->checkout->head() );
		$waiting = array();
		$removed = array();
		$no_code = 0;
		$done    = 0;
		$range   = $tool->extension->text( 'import_tip' ) . '..' . $tool->workshop->extension_head();
		// Each entry: a mark, the commit, its subject, then the changed paths.
		foreach ( explode( "\1", $tool->workshop->git->run( array( 'log', '--reverse', '--first-parent', '-m', '--no-renames', '--name-only', '--format=%x01%H%n%s', $range ) ) ) as $entry ) {
			$lines = array_values( array_filter( explode( "\n", $entry ), static fn( string $line ): bool => '' !== $line ) );
			if ( ! $lines ) {
				continue;
			}
			[ $commit, $subject ] = $lines + array( 1 => '' );
			$code                 = array_filter( array_slice( $lines, 2 ), static fn( string $path ): bool => ! $tool->layout->is_left_out( $path ) );
			if ( isset( $ported[ $commit ] ) ) {
				++$done;
			} elseif ( array_filter( $code, static fn( string $path ): bool => ! $tool->layout->is_removed( $path ) ) ) {
				$waiting[ $commit ] = $subject;
			} elseif ( $code ) {
				$removed[ $commit ] = $subject;
			} else {
				++$no_code;
			}
		}
		$twice = array_filter( $ported, static fn( array $commits ): bool => count( $commits ) > 1 );
		$text  = "$done ported, " . count( $waiting ) . ' not ported, ' . count( $removed ) . " only in code the built-in has removed, $no_code without code for core, " . count( $twice ) . " ported more than once.\n";
		foreach ( $waiting as $commit => $subject ) {
			$text .= '  not ported  ' . substr( $commit, 0, 12 ) . " $subject\n";
		}
		foreach ( $removed as $commit => $subject ) {
			$text .= '  removed     ' . substr( $commit, 0, 12 ) . " $subject\n";
		}
		foreach ( $twice as $commit => $commits ) {
			$text .= '  twice       ' . substr( $commit, 0, 12 ) . ' in core as ' . implode( ', ', $commits ) . "\n";
		}
		$facts = array(
			'ported'       => $done,
			'without_code' => $no_code,
			'not_ported'   => $waiting,
			'removed_code' => $removed,
			'twice'        => $twice,
		);
		return new Result( $twice ? ExitCode::FINDINGS : ExitCode::OK, $text, $facts );
	}
}
