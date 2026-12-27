<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Cli\Commands;

use Automattic\WooCommerce\WooPaymentsPort\Cli\Command;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Input;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Result;
use Automattic\WooCommerce\WooPaymentsPort\ExitCode;
use Automattic\WooCommerce\WooPaymentsPort\Stages\Change;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * Lists what has been ported and what has not.
 */
final class ListPorts implements Command {

	public const USAGE = 'list [options]';

	public const SUMMARY = 'Lists the extension commits since the import that are not in core yet, any that are there twice, and the ports of branches that are not merged.';

	public const OPTIONS = array();

	/** {@inheritdoc} */
	public function run( Input $input, Toolkit $tool ): Result {
		$extension = $tool->clone_of_the_extension();
		$ported    = $tool->core->ported( $tool->core->head() );
		$groups    = array_fill_keys( array( 'ported', 'not_ported', 'removed_code', 'without_code' ), array() );
		foreach ( array_reverse( $extension->main_line( $tool->extension->text( 'import_tip' ) ), true ) as $commit => $message ) {
			$paths = $extension->git->changes( "$commit^1", $commit );
			$group = match ( true ) {
				// The port of a branch names the branch's last commit. In a merge commit that is the second parent.
				isset( $ported[ $commit ] ) || isset( $ported[ $extension->git->id( "$commit^2" ) ?? '' ] ) => 'ported',
				Change::is_for_core( $paths, $tool->layout, $tool->settings->text( 'main_file' ) ) => 'not_ported',
				array() !== array_filter( array_map( 'strval', array_keys( $paths ) ), static fn( string $path ): bool => ! $tool->layout->is_left_out( $path ) ) => 'removed_code',
				default => 'without_code',
			};
			$groups[ $group ][ $commit ] = explode( "\n", $message, 2 )[0];
		}
		$branches = array_intersect_key( $ported, array_flip( $extension->not_merged( array_map( 'strval', array_keys( $ported ) ) ) ) );
		$twice    = array_filter( $ported, static fn( array $commits ): bool => count( $commits ) > 1 );
		$count    = array_map( 'count', $groups );
		$main     = substr( $extension->main(), 0, 12 );
		$text     = "Extension: $extension->name, at $main of {$extension->newest_day()}. To see newer changes, run `git fetch origin` there.\n";
		$text    .= $tool->has_code( $tool->core->head() ) ? '' : "This core does not have WooPayments' code yet. The import comes first, and nothing can be ported before it. The changes below came after the commit that the import is set to end at.\n";
		$text    .= "{$count['ported']} ported, {$count['not_ported']} not ported, {$count['removed_code']} only in code the built-in has removed, {$count['without_code']} without code for core, " . count( $twice ) . " ported more than once.\n";
		foreach ( array(
			'not_ported'   => 'not ported ',
			'removed_code' => 'removed    ',
		) as $group => $mark ) {
			foreach ( $groups[ $group ] as $commit => $subject ) {
				$text .= "  $mark " . substr( $commit, 0, 12 ) . " $subject\n";
			}
		}
		foreach ( $twice as $commit => $commits ) {
			$text .= '  twice       ' . substr( $commit, 0, 12 ) . ' in core as ' . implode( ', ', $commits ) . "\n";
		}
		$text .= ! $branches ? '' : "Ports of branches that are not on the extension's main line, " . count( $branches ) . ". Their pull requests may still be open. If one was squashed, port it by its number too: that brings what is new since.\n";
		foreach ( $branches as $commit => $commits ) {
			$text .= '  branch      ' . substr( (string) $commit, 0, 12 ) . ' in core as ' . implode( ', ', $commits ) . "\n";
		}
		$facts = array(
			'extension'    => array(
				'main_line'  => $extension->name,
				'commit'     => $extension->main(),
				'newest_day' => $extension->newest_day(),
			),
			'ported'       => $count['ported'],
			'without_code' => $count['without_code'],
			'not_ported'   => $groups['not_ported'],
			'removed_code' => $groups['removed_code'],
			'twice'        => $twice,
			'branches'     => $branches,
		);
		return new Result( $twice ? ExitCode::FINDINGS : ExitCode::OK, $text, $facts );
	}
}
