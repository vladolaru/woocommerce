<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort;

use Automattic\WooCommerce\WooPaymentsPort\Git\Checkout;
use Automattic\WooCommerce\WooPaymentsPort\Git\Workshop;
use Composer\InstalledVersions;

/**
 * Whether the tool that runs is the one that people reviewed: its files are the committed ones, and its parser is the
 * version in composer.lock. Without this, a local change to a rule would change the result and the check of it alike.
 */
final class SelfCheck {

	/** What must be as committed besides the files the fingerprint covers: these start the tool, or can turn a check off. */
	private const ALSO = array( 'bin', 'prerequisites' );

	/**
	 * Takes the folder and where it is.
	 *
	 * @param string   $folder   The tooling folder.
	 * @param string   $path     Its path in core.
	 * @param Checkout $checkout The core checkout.
	 * @param Workshop $workshop The workshop.
	 */
	public function __construct( private readonly string $folder, private readonly string $path, private readonly Checkout $checkout, private readonly Workshop $workshop ) {
	}

	/**
	 * Stops unless the tool is the reviewed one.
	 *
	 * @param string $except A file that may differ: the name table file of the port that is being finished.
	 */
	public function stop_if_any( string $except = '' ): void {
		$problems = array_filter( array( $this->files_problem( $except ), $this->parser_problem() ) );
		if ( $problems ) {
			throw new Stopped( implode( "\n\n", $problems ) );
		}
	}

	/**
	 * What is wrong with the tool's files, or nothing. Each file is compared with the commit itself, because `git status`
	 * says nothing about ignored files and about files that git was told not to look at.
	 *
	 * @param string $except A file that may differ.
	 */
	public function files_problem( string $except = '' ): string {
		$names     = array( ...ToolVersion::COVERED, ...self::ALSO );
		$here      = ToolVersion::files( $this->folder, $names );
		$here      = array_combine( $here, $this->workshop->ids_of( array_map( fn( string $file ): string => "$this->folder/$file", $here ) ) );
		$committed = array();
		foreach ( $this->workshop->git->files( $this->checkout->head(), array_map( fn( string $name ): string => "$this->path/$name", $names ) ) as $path => $file ) {
			$committed[ substr( $path, strlen( $this->path ) + 1 ) ] = $file['id'];
		}
		$found = array_keys( array_diff_assoc( $here, $committed ) + array_diff_key( $committed, $here ) );
		$found = array_diff( $found, array( $except ) );
		sort( $found, SORT_STRING );
		return $found ? "These files of $this->path are not as the current commit has them. They decide what the tool makes, so nobody could check the result. Commit them, undo the change, or remove what does not belong there:\n  " . implode( "\n  ", $found ) : '';
	}

	/**
	 * What is wrong with the installed parser, or nothing.
	 */
	public function parser_problem(): string {
		$packages = Json::read( "$this->folder/composer.lock" )['packages'] ?? array();
		$locked   = is_array( $packages ) ? array_column( $packages, 'version', 'name' )['nikic/php-parser'] ?? null : null;
		$here     = (string) InstalledVersions::getPrettyVersion( 'nikic/php-parser' );
		return $locked === $here ? '' : "The PHP parser is not the one in composer.lock: installed is $here. Run: composer install --working-dir=" . escapeshellarg( $this->folder );
	}
}
