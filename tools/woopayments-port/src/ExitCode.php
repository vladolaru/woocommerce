<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort;

/**
 * The exit codes of every subcommand. They are stable: scripts and CI jobs may rely on them.
 */
final class ExitCode {

	/** The command did what it says, or a check found nothing wrong. */
	public const OK = 0;

	/** A check ran to the end and found a difference or a problem, which it lists. */
	public const FINDINGS = 1;

	/** The command line was wrong. */
	public const USAGE = 2;

	/** The tool stopped because it could not go on safely. The message says why and what to do. */
	public const STOPPED = 3;

	/** Files of a port collide with core's own changes, or its commit could not be made. A person goes on from there, with git. */
	public const NEEDS_A_PERSON = 4;
}
