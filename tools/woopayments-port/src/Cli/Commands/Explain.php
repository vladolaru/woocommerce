<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Cli\Commands;

use Automattic\WooCommerce\WooPaymentsPort\Cli\Command;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Input;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Result;
use Automattic\WooCommerce\WooPaymentsPort\Cli\UsageError;
use Automattic\WooCommerce\WooPaymentsPort\ExitCode;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\Rewriter;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * Explains the changes in one file.
 */
final class Explain implements Command {

	public const USAGE = 'explain <extension path or core path> [<extension commit>] [options]';

	public const SUMMARY = 'Shows every change the rules make to one file: the line, the rule, the text before and after.';

	public const OPTIONS = array();

	/** {@inheritdoc} */
	public function run( Input $input, Toolkit $tool ): Result {
		if ( ! in_array( count( $input->arguments ), array( 1, 2 ), true ) ) {
			throw new UsageError( 'Give one path, and the extension commit if it is not the newest.' );
		}
		$extension = $tool->clone_of_the_extension();
		$commit    = isset( $input->arguments[1] ) ? $extension->commit( $input->arguments[1] ) : $extension->main();
		$result    = $tool->converter()->rewrite( $commit, $tool->names() );
		$path      = $input->arguments[0];
		$path      = isset( $result->paths[ $path ] ) ? $path : array_search( $path, $result->paths, true );
		if ( false === $path ) {
			throw new Stopped( "{$input->arguments[0]} is neither a file of the extension that core carries, nor the core path of one, at commit $commit. The files in the Legacy folder are generated from the templates folder." );
		}
		if ( $tool->layout->is_removed( $path ) ) {
			throw new Stopped( "Core does not get $path, so no rule changes it. config/layout.json says why." );
		}
		$code    = (string) $extension->git->show( $commit, $path );
		$changes = array();
		$text    = "extension  $path\ncore       {$result->paths[ $path ]}\n";
		foreach ( $result->edits[ $path ] ?? array() as $edit ) {
			$change    = array(
				'line'   => substr_count( $code, "\n", 0, $edit->start ) + 1,
				'rule'   => $edit->rule,
				'before' => substr( $code, $edit->start, $edit->end - $edit->start ),
				'after'  => $edit->text,
			);
			$changes[] = $change;
			$text     .= sprintf( "\nline %d, %s\n", $change['line'], $change['rule'] ) . self::marked( '-', $change['before'] ) . self::marked( '+', $change['after'] );
		}
		$text .= $changes ? "\nThe rules:\n" : "\nNo rule changes this file; it only moves.\n";
		$fired = array_column( $changes, 'rule', 'rule' );
		foreach ( Rewriter::RULES as $rule ) {
			$text .= isset( $fired[ $rule::ID ] ) ? '  ' . $rule::ID . ": {$rule::purpose()}\n" : '';
		}
		$facts = array(
			'commit'    => $commit,
			'extension' => $path,
			'core'      => $result->paths[ $path ],
			'changes'   => $changes,
		);
		foreach ( $result->proposed as $old => $row ) {
			$text .= "\nNo name table row yet, the rules propose: $old -> {$row['name']}";
		}
		$text .= $result->proposed ? "\n" : '';
		return new Result( ExitCode::OK, $text, $facts );
	}

	/**
	 * A text with a mark before each of its lines.
	 *
	 * @param string $mark The mark.
	 * @param string $text The text.
	 */
	private static function marked( string $mark, string $text ): string {
		$text = trim( $text, "\n" );
		return '' === $text ? '' : "  $mark " . str_replace( "\n", "\n  $mark ", $text ) . "\n";
	}
}
