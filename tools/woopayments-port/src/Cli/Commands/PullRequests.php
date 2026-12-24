<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Cli\Commands;

use Automattic\WooCommerce\WooPaymentsPort\Cli\Command;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Input;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Result;
use Automattic\WooCommerce\WooPaymentsPort\ExitCode;
use Automattic\WooCommerce\WooPaymentsPort\Json;
use Automattic\WooCommerce\WooPaymentsPort\Messages\PullRequestList;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * Updates the list of pull request numbers.
 */
final class PullRequests implements Command {

	/** {@inheritdoc} */
	public static function usage(): string {
		return 'pull-requests [options]';
	}

	/** {@inheritdoc} */
	public static function summary(): string {
		return 'Adds the extension\'s newest pull request numbers to data/pull-numbers.json, read from GitHub.';
	}

	/** {@inheritdoc} */
	public static function options(): array {
		return array( 'dry-run' => 'Read from GitHub and say what would be added, but write nothing.' );
	}

	/** {@inheritdoc} */
	public function run( Input $input, Toolkit $tool ): Result {
		$old  = $tool->pull_requests();
		$json = $old->refreshed( $tool->extension->text( 'repository' ), self::read( ... ), gmdate( 'Y-m-d' ) );
		$new  = new PullRequestList( Json::decode( $json, 'The new list' ) );
		$path = "$tool->folder/data/pull-numbers.json";
		$grew = $new->highest > $old->highest && ! $input->has( 'dry-run' );
		if ( $grew && false === file_put_contents( $path, $json ) ) {
			throw new Stopped( "Cannot write $path." );
		}
		$facts = array(
			'highest_before' => $old->highest,
			'highest_after'  => $new->highest,
			'written'        => $grew,
		);
		return new Result( ExitCode::OK, "The list went up to $old->highest, GitHub is at $new->highest." . ( $facts['written'] ? ' Written; commit the file.' : ' Nothing written.' ) . "\n", $facts );
	}

	/**
	 * Reads a public address of GitHub's API.
	 *
	 * @param string $address The address.
	 */
	private static function read( string $address ): string {
		$options = array(
			'http' => array(
				'header'  => "User-Agent: woopayments-port\r\nAccept: application/vnd.github+json",
				'timeout' => 30,
			),
		);
		// A failed read is reported below, with what to do.
		$body = @file_get_contents( $address, false, stream_context_create( $options ) ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- See above.
		return false === $body ? throw new Stopped( 'GitHub did not answer. Try again later.' ) : $body;
	}
}
