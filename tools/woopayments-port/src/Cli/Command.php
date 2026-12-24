<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Cli;

use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * One subcommand.
 */
interface Command {

	/**
	 * How to call it, for the help.
	 */
	public static function usage(): string;

	/**
	 * What it does, in one sentence.
	 */
	public static function summary(): string;

	/**
	 * Its options and what they do. The name of an option that takes a value ends in `=`.
	 *
	 * @return array<string, string>
	 */
	public static function options(): array;

	/**
	 * Does the work.
	 *
	 * @param Input   $input The arguments.
	 * @param Toolkit $tool  The tool's parts.
	 */
	public function run( Input $input, Toolkit $tool ): Result;
}
