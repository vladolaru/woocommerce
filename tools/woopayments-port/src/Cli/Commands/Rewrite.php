<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Cli\Commands;

use Automattic\WooCommerce\WooPaymentsPort\Cli\Command;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Input;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Result;
use Automattic\WooCommerce\WooPaymentsPort\Cli\UsageError;
use Automattic\WooCommerce\WooPaymentsPort\ExitCode;
use Automattic\WooCommerce\WooPaymentsPort\Port\PortReport;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\OtherFiles;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\RemovedCode;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * Rewrites whole extension commits.
 */
final class Rewrite implements Command {

	/** {@inheritdoc} */
	public static function usage(): string {
		return 'rewrite [<extension commit>...] [options]';
	}

	/** {@inheritdoc} */
	public static function summary(): string {
		return 'Rewrites the whole extension at one or more commits, or at the newest one, and prints the resulting git tree of each. It also lists what will not work in core: uses of removed code, broken paths outside PHP, and old class names in heredocs.';
	}

	/** {@inheritdoc} */
	public static function options(): array {
		return array(
			'export=' => 'Also write the files to this new folder, to look at them (one commit only).',
			'offline' => 'Do not fetch the extension first; use what was fetched last.',
		);
	}

	/** {@inheritdoc} */
	public function run( Input $input, Toolkit $tool ): Result {
		$folder = $input->value( 'export' );
		if ( null !== $folder && count( $input->arguments ) > 1 ) {
			throw new UsageError( 'Give only one extension commit with --export.' );
		}
		$tool->update_extension( $input->has( 'offline' ) );
		$names = $tool->names();
		$facts = array();
		$text  = '';
		foreach ( $input->arguments ? $input->arguments : array( null ) as $wanted ) {
			$commit = $tool->extension_commit( $wanted );
			$stored = $tool->trees->get( $commit, $names );

			$facts[ $commit ] = array(
				'tree'           => $stored->tree,
				'files'          => count( $stored->paths ) + 2,
				'proposed_names' => $stored->proposed,
				'uses_removed'   => $stored->uses_removed,
				'broken'         => $stored->broken,
			);
			$text            .= "$commit becomes tree $stored->tree, {$facts[ $commit ]['files']} files\n";
			foreach ( $stored->proposed as $old => $row ) {
				$text .= "No name table row yet, the rules propose: $old -> {$row['name']}\n";
			}
			if ( $stored->uses_removed ) {
				$text .= "\nCode that core carries uses code that core removes. Places: " . count( $stored->uses_removed ) . "\n\n" . RemovedCode::text( $stored->uses_removed ) . "\n";
			}
			if ( $stored->broken ) {
				$text .= PortReport::BROKEN . "\n" . OtherFiles::text( $stored->broken );
			}
			if ( null !== $folder ) {
				$this->export( $tool, $stored->tree, $folder );
				$text .= "Written to $folder\n";
			}
		}
		return new Result( ExitCode::OK, $text, $facts );
	}

	/**
	 * Writes a tree's files to a new folder.
	 *
	 * @param Toolkit $tool   The tool's parts.
	 * @param string  $tree   The tree.
	 * @param string  $folder The folder.
	 */
	private function export( Toolkit $tool, string $tree, string $folder ): void {
		if ( file_exists( $folder ) ) {
			throw new Stopped( "$folder already exists. Give a new folder." );
		}
		$files    = $tool->workshop->git->files( $tree );
		$contents = $tool->workshop->git->blobs( array_values( array_unique( array_column( $files, 'id' ) ) ) );
		foreach ( $files as $path => $file ) {
			if ( ! is_dir( dirname( "$folder/$path" ) ) ) {
				mkdir( dirname( "$folder/$path" ), 0777, true );
			}
			file_put_contents( "$folder/$path", $contents[ $file['id'] ] );
			chmod( "$folder/$path", '100755' === $file['mode'] ? 0755 : 0644 );
		}
	}
}
