<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort;

use Automattic\WooCommerce\WooPaymentsPort\Git\Git;
use Composer\InstalledVersions;

/**
 * What must be on this machine for a conversion and a port. `doctor` shows all of it, and `port` stops at the first problem.
 */
final class Requirements {

	/** The first git version that has `git cherry-pick --empty`. */
	private const GIT = '2.45';

	/**
	 * The checks, keyed by what each one makes sure of. Each gives the problem, or nothing; one that stops says why.
	 *
	 * @param Toolkit $tool The tool's parts.
	 * @return array<string, \Closure(): string>
	 */
	public static function checks( Toolkit $tool ): array {
		return array(
			'git is ' . self::GIT . ' or newer' => static fn(): string => version_compare( Git::version(), self::GIT, '>=' ) ? '' : 'This is git ' . Git::version() . '. Update git.',
			'the parser for scripts is here'    => static fn(): string => '' === $tool->scripts->version() ? 'It says no version.' : '',
			'the PHP parser is the version in composer.lock' => static fn(): string => self::parser_problem( $tool->folder ),
			'the tooling folder is complete'    => static fn(): string => self::folder_problem( $tool ),
		);
	}

	/**
	 * What is wrong with the installed parser, or nothing. Another version can read code in another way.
	 *
	 * @param string $folder The tooling folder.
	 */
	private static function parser_problem( string $folder ): string {
		$packages = Json::read( "$folder/composer.lock" )['packages'] ?? array();
		$locked   = is_array( $packages ) ? array_column( $packages, 'version', 'name' )['nikic/php-parser'] ?? null : null;
		$here     = (string) InstalledVersions::getPrettyVersion( 'nikic/php-parser' );
		return $locked === $here ? '' : "The PHP parser is not the one in composer.lock: installed is $here. Run: composer install --working-dir=" . escapeshellarg( $folder );
	}

	/**
	 * What is wrong with the tooling folder, or nothing. Each file is read and compared with its form, which stops with its own
	 * message. The files in config/ were read before any command ran.
	 *
	 * @param Toolkit $tool The tool's parts.
	 */
	private static function folder_problem( Toolkit $tool ): string {
		$tool->names();
		$tool->references();
		$tool->pull_requests();
		return '';
	}
}
