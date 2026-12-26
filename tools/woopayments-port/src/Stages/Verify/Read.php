<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Stages\Verify;

use Automattic\WooCommerce\WooPaymentsPort\Git\Trailers;
use Automattic\WooCommerce\WooPaymentsPort\Stages\Change;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * Reads the core commit to check: one commit, with one parent, that names one extension commit.
 */
final class Read {

	/**
	 * Takes the tool's parts.
	 *
	 * @param Toolkit $tool The tool's parts.
	 */
	public function __construct( private readonly Toolkit $tool ) {
	}

	/**
	 * Reads the commit. For anything that is not a port, it stops and says what to check instead.
	 *
	 * @param string $wanted The core commit.
	 */
	public function run( string $wanted ): ReadResult {
		$git     = $this->tool->core->git;
		$commit  = $git->id( "$wanted^{commit}" ) ?? throw new Stopped( "This checkout has no commit $wanted." );
		$short   = substr( $commit, 0, 12 );
		$parents = $git->items( array( 'rev-parse', "$commit^@" ) );
		if ( 1 !== count( $parents ) ) {
			throw new Stopped( "$short has " . count( $parents ) . ' parents, and a port has one; check each commit of the branch that it merges instead' . ( $parents ? ": git log $parents[0]..$commit" : '.' ) );
		}
		$sources = Trailers::values( $git->run( array( 'log', '-1', '--no-show-signature', '--encoding=UTF-8', '--format=%B', $commit ) ), Trailers::COMMIT );
		if ( ! $sources ) {
			throw new Stopped( "$short is not a port: it has no line " . Trailers::COMMIT . ', so read all of it like any other change.' );
		}
		if ( count( $sources ) > 1 || 1 !== preg_match( '/^[0-9a-f]{40}$/D', $sources[0] ) ) {
			throw new Stopped( "$short names " . implode( ' and ', $sources ) . ' in ' . Trailers::COMMIT . ', and a port names one extension commit in full; check the commits it was made from, or read all of it.' );
		}
		$extension = $this->tool->clone_of_the_extension();
		$change    = Change::read( $this->tool, $extension, $extension->find( $sources[0] ) );
		return new ReadResult( $commit, $parents[0], $change, $this->tool->core->ported( $parents[0] )[ $change->commit ] ?? array() );
	}
}
