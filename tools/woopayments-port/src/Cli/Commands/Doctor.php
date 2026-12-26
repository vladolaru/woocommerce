<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Cli\Commands;

use Automattic\WooCommerce\WooPaymentsPort\Cli\Command;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Input;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Result;
use Automattic\WooCommerce\WooPaymentsPort\ExitCode;
use Automattic\WooCommerce\WooPaymentsPort\Git\Objects;
use Automattic\WooCommerce\WooPaymentsPort\Import\ImportCheck;
use Automattic\WooCommerce\WooPaymentsPort\Requirements;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * Checks that the tool can run here.
 */
final class Doctor implements Command {

	public const USAGE = 'doctor';

	public const SUMMARY = 'Checks that everything the tool needs is here, and says what to do about each problem.';

	public const OPTIONS = array();

	/** {@inheritdoc} */
	public function run( Input $input, Toolkit $tool ): Result {
		$checks   = Requirements::checks( $tool ) + array(
			'the clone of the extension is here'      => static fn(): string => '' === $tool->clone_of_the_extension()->main() ? 'It has no main branch.' : '',
			'the checkout has no uncommitted changes' => static fn(): string => $tool->core->uncommitted() ? 'Commit or stash them before `port` or `import`.' : '',
			'the known result comes out again'        => static fn(): string => self::result_problem( $tool ),
		);
		$text     = '';
		$problems = array();
		foreach ( $checks as $name => $check ) {
			$problem = self::answer( $check );
			$text   .= ( '' === $problem ? 'ok       ' : 'problem  ' ) . $name . ( '' === $problem ? '' : "\n" . self::indented( $problem ) ) . "\n";
			if ( '' !== $problem ) {
				$problems[ $name ] = $problem;
			}
		}
		$import = self::answer( static fn(): string => $tool->has_code( $tool->core->head() ) ? '' : ( new ImportCheck( $tool ) )->problems( $tool->names() ) ); // Import only.
		$text  .= '' === $import ? '' : "\nThe import cannot run yet. Ports do not need this.\n" . self::indented( $import ) . "\n"; // Import only.
		$text  .= "\nTool:      " . Toolkit::VERSION . "\nCheckout:  {$tool->core->folder}\nExtension: " . self::answer( static fn(): string => $tool->clone_of_the_extension()->name ) . "\n";
		$facts  = array(
			'tool'     => Toolkit::VERSION,
			'checkout' => $tool->core->folder,
			'problems' => $problems,
			'import'   => $import, // Import only.
		);
		return new Result( $problems ? ExitCode::FINDINGS : ExitCode::OK, $text, $facts );
	}

	/**
	 * What a check finds. One that stops says why.
	 *
	 * @param callable(): string $check The check.
	 */
	private static function answer( callable $check ): string {
		try {
			return $check();
		} catch ( Stopped $e ) {
			return $e->getMessage();
		}
	}

	/**
	 * A text below the name of its check.
	 *
	 * @param string $text The text.
	 */
	private static function indented( string $text ): string {
		return rtrim( (string) preg_replace( '/^(?=.)/m', '         ', $text ) );
	}

	/**
	 * Whether one extension commit still becomes the tree in config/extension.json, which the README shows too. The ids are
	 * worked out here, because `doctor` writes nothing, not even git objects.
	 *
	 * @param Toolkit $tool The tool's parts.
	 */
	private static function result_problem( Toolkit $tool ): string {
		$known  = $tool->extension->map( 'known_result' );
		$result = $tool->converter()->rewrite( $tool->clone_of_the_extension()->commit( $known['commit'] ), $tool->names() );
		$files  = $result->kept;
		foreach ( $result->written as $path => $file ) {
			$files[ $path ] = array(
				'mode' => $file['mode'],
				'id'   => Objects::file_id( $file['text'] ),
			);
		}
		$actual = Objects::tree_id( $files );
		return $actual === $known['tree'] ? '' : "The extension commit {$known['commit']} becomes tree $actual, and the known result is {$known['tree']}. If a change to the tool is meant to do that, put the new tree into config/extension.json and the README, and say in the pull request what changed in the files.";
	}
}
