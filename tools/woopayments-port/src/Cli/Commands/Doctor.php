<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Cli\Commands;

use Automattic\WooCommerce\WooPaymentsPort\Cli\Command;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Input;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Result;
use Automattic\WooCommerce\WooPaymentsPort\ExitCode;
use Automattic\WooCommerce\WooPaymentsPort\Git\Workshop;
use Automattic\WooCommerce\WooPaymentsPort\Import\ImportCheck;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * Checks that the tool can run here.
 */
final class Doctor implements Command {

	/** The first git version that can merge from a tree without a commit. */
	private const GIT = '2.45';

	/** {@inheritdoc} */
	public static function usage(): string {
		return 'doctor';
	}

	/** {@inheritdoc} */
	public static function summary(): string {
		return 'Checks that everything the tool needs is here, and says what to do about each problem.';
	}

	/** {@inheritdoc} */
	public static function options(): array {
		return array();
	}

	/** {@inheritdoc} */
	public function run( Input $input, Toolkit $tool ): Result {
		$checks   = array(
			'PHP is 8.1 or newer'                     => static fn(): string => PHP_VERSION_ID >= 80100 ? '' : 'This is PHP ' . PHP_VERSION . '.',
			'git is ' . self::GIT . ' or newer'       => static fn(): string => self::git_problem(),
			'the PHP parser is the version in composer.lock' => static fn(): string => $tool->self_check->parser_problem(),
			'the tooling folder is complete'          => static fn(): string => self::folder_problem( $tool ),
			'the tooling folder is committed'         => static fn(): string => $tool->self_check->files_problem(),
			'the checkout has no uncommitted changes' => static fn(): string => $tool->checkout->uncommitted() ? 'Commit or stash them before `port` or `import`.' : '',
			'the extension has been fetched'          => static fn(): string => null === $tool->workshop->git->id( Workshop::EXTENSION ) ? 'Run bin/woopayments-port list. It fetches the extension and changes nothing.' : '',
			'the known result comes out again'        => static fn(): string => self::result_problem( $tool ),
			'the extension is ready for the import'   => static fn(): string => ( new ImportCheck( $tool ) )->problems(), // Import only.
		);
		$text     = '';
		$problems = array();
		foreach ( $checks as $name => $check ) {
			try {
				$problem = $check();
			} catch ( Stopped $e ) {
				$problem = $e->getMessage();
			}
			$text .= ( '' === $problem ? 'ok       ' : 'problem  ' ) . $name . ( '' === $problem ? '' : "\n" . rtrim( (string) preg_replace( '/^(?=.)/m', '         ', $problem ) ) ) . "\n";
			if ( '' !== $problem ) {
				$problems[ $name ] = $problem;
			}
		}
		$text .= "\nTool:       {$tool->version()}\nCheckout:   {$tool->checkout->folder}\nWork folder: {$tool->workshop->folder} (" . ( Port::waiting( $tool ) ? 'do not delete it: a port waits there for `port --continue`' : 'safe to delete' ) . ")\n";
		$facts = array(
			'tool'        => $tool->version(),
			'checkout'    => $tool->checkout->folder,
			'work_folder' => $tool->workshop->folder,
			'problems'    => $problems,
		);
		return new Result( $problems ? ExitCode::FINDINGS : ExitCode::OK, $text, $facts );
	}

	/**
	 * What is wrong with git, or nothing.
	 */
	private static function git_problem(): string {
		$version = 1 === preg_match( '/\d+\.\d+(\.\d+)?/', (string) shell_exec( 'git --version' ), $found ) ? $found[0] : '0';
		return version_compare( $version, self::GIT, '>=' ) ? '' : "This is git $version. Update git.";
	}

	/**
	 * Whether one extension commit still becomes the tree in config/extension.json, which the README shows too.
	 *
	 * @param Toolkit $tool The tool's parts.
	 */
	private static function result_problem( Toolkit $tool ): string {
		$known  = $tool->extension->map( 'known_result' ) + array(
			'commit' => '',
			'tree'   => '',
		);
		$actual = $tool->trees->get( $tool->extension_commit( $known['commit'] ), $tool->names() )->tree;
		return $actual === $known['tree'] ? '' : "The extension commit {$known['commit']} becomes tree $actual, and the known result is {$known['tree']}. If a change to the tool is meant to do that, put the new tree into config/extension.json and the README, and say in the pull request what changed in the files.";
	}

	/**
	 * What is wrong with the tooling folder, or nothing. Reading each file stops with its own message.
	 *
	 * @param Toolkit $tool The tool's parts.
	 */
	private static function folder_problem( Toolkit $tool ): string {
		$tool->names();
		$tool->references();
		return '';
	}
}
