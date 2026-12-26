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
	 *
	 * @var string
	 */
	public const USAGE = '';

	/**
	 * What it does, in one sentence.
	 *
	 * @var string
	 */
	public const SUMMARY = '';

	/**
	 * Its options and what they do. The name of an option that takes a value ends in `=`.
	 *
	 * @var array<string, string>
	 */
	public const OPTIONS = array();

	/**
	 * Does the work.
	 *
	 * @param Input   $input The arguments.
	 * @param Toolkit $tool  The tool's parts.
	 */
	public function run( Input $input, Toolkit $tool ): Result;
}
