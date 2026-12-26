<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Import;

use Automattic\WooCommerce\WooPaymentsPort\Git\Git;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;

/**
 * The new core branch that gets the import. Nobody switches to it, and an existing branch never moves.
 */
final class NewBranch {

	/**
	 * Git in the core checkout.
	 *
	 * @var Git
	 */
	private readonly Git $git;

	/**
	 * Takes the checkout and the name.
	 *
	 * @param string $checkout The core checkout.
	 * @param string $name     The branch.
	 */
	public function __construct( string $checkout, private readonly string $name ) {
		$this->git = new Git( $checkout, array( 'check-ref-format', 'fetch', 'rev-parse' ) );
	}

	/**
	 * Stops when git cannot make a branch of this name, or when it exists.
	 */
	public function must_be_free(): void {
		$this->git->run( array( 'check-ref-format', '--branch', $this->name ) );
		for ( $taken = $this->name; '.' !== $taken; $taken = dirname( $taken ) ) {
			if ( null !== $this->git->id( "refs/heads/$taken" ) ) {
				throw new Stopped( "The branch $taken already exists" . ( $taken === $this->name ? ', perhaps from an earlier attempt' : ", so git cannot make $this->name" ) . '. Delete it, or pass --branch <another name>.' );
			}
		}
	}

	/**
	 * Copies a commit from the workshop and makes the branch at it.
	 *
	 * @param Workshop $workshop The workshop that holds the commit.
	 * @param string   $commit   The commit.
	 */
	public function make( Workshop $workshop, string $commit ): void {
		$this->must_be_free();
		$workshop->git->run( array( 'update-ref', "refs/results/$commit", $commit ) );
		$this->git->run( array( 'fetch', '--quiet', '--no-tags', '--no-write-fetch-head', $workshop->folder, "refs/results/$commit:refs/heads/$this->name" ) );
	}
}
