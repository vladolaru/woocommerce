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

	/** {@inheritdoc} */
	public static function usage(): string {
		return 'explain <extension path or core path> [<extension commit>] [options]';
	}

	/** {@inheritdoc} */
	public static function summary(): string {
		return 'Shows every change the rules make to one file: the line, the rule, the text before and after.';
	}

	/** {@inheritdoc} */
	public static function options(): array {
		return array( 'offline' => 'Do not fetch the extension first; use what was fetched last.' );
	}

	/** {@inheritdoc} */
	public function run( Input $input, Toolkit $tool ): Result {
		if ( ! in_array( count( $input->arguments ), array( 1, 2 ), true ) ) {
			throw new UsageError( 'Give one path, and the extension commit if it is not the newest.' );
		}
		$tool->update_extension( $input->has( 'offline' ) );
		$commit = $tool->extension_commit( $input->arguments[1] ?? null );
		$result = $tool->trees->rewrite( $commit, $tool->names() );
		$path   = $input->arguments[0];
		$path   = isset( $result->paths[ $path ] ) ? $path : array_search( $path, $result->paths, true );
		if ( false === $path ) {
			throw new Stopped( "{$input->arguments[0]} is neither a file of the extension that core carries, nor the core path of one, at commit $commit. The files in the Legacy folder are generated from the templates folder." );
		}
		$code    = (string) $tool->workshop->git->show( $commit, $path );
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
			$text .= isset( $fired[ $rule::id() ] ) ? "  {$rule::id()}: {$rule::purpose()}\n" : '';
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
