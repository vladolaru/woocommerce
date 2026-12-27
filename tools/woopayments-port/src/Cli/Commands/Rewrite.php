<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Cli\Commands;

use Automattic\WooCommerce\WooPaymentsPort\Cli\Command;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Input;
use Automattic\WooCommerce\WooPaymentsPort\Cli\Result;
use Automattic\WooCommerce\WooPaymentsPort\Cli\UsageError;
use Automattic\WooCommerce\WooPaymentsPort\ExitCode;
use Automattic\WooCommerce\WooPaymentsPort\Files;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\OtherFiles;
use Automattic\WooCommerce\WooPaymentsPort\Stages\ConvertResult;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * Rewrites whole extension commits.
 */
final class Rewrite implements Command {

	public const USAGE = 'rewrite [<extension commit>...] [options]';

	public const SUMMARY = 'Rewrites the whole extension at one or more commits, or at the newest one, and prints the resulting git tree of each. It also lists what will not work in core: broken paths outside PHP, old class names in heredocs and in doc tags that no rule reads, and addresses in tests that no rule converts.';

	public const OPTIONS = array(
		'export=' => 'Also write the files to this new folder, to look at them (one commit only).',
	);

	/** {@inheritdoc} */
	public function run( Input $input, Toolkit $tool ): Result {
		$folder = $input->value( 'export' );
		if ( null !== $folder && count( $input->arguments ) > 1 ) {
			throw new UsageError( 'Give only one extension commit with --export.' );
		}
		$extension = $tool->clone_of_the_extension();
		$converter = $tool->converter();
		$names     = $tool->names();
		$facts     = array();
		$text      = '';
		foreach ( $input->arguments ? $input->arguments : array( $extension->main() ) as $wanted ) {
			$commit    = $extension->commit( $wanted );
			$converted = $converter->convert( $commit, $names, $tool->core->objects );
			$tree      = $tool->core->objects->tree( $converted->files );

			$facts[ $commit ] = array(
				'tree'           => $tree,
				'files'          => count( $converted->paths ) + 2,
				'proposed_names' => $converted->proposed,
				'broken'         => $converted->broken,
			);
			$text            .= "$commit becomes tree $tree, {$facts[ $commit ]['files']} files\n";
			foreach ( $converted->proposed as $old => $row ) {
				$text .= "No name table row yet, the rules propose: $old -> {$row['name']}\n";
			}
			if ( $converted->broken ) {
				$text .= ConvertResult::BROKEN . "\n" . OtherFiles::text( $converted->broken );
			}
			if ( null !== $folder ) {
				$this->export( $tool, $tree, $folder );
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
		$files    = $tool->core->git->files( $tree );
		$contents = $tool->core->git->blobs( array_values( array_unique( array_column( $files, 'id' ) ) ) );
		foreach ( $files as $path => $file ) {
			if ( ! is_dir( dirname( "$folder/$path" ) ) ) {
				mkdir( dirname( "$folder/$path" ), 0777, true );
			}
			Files::write( "$folder/$path", $contents[ $file['id'] ] );
			chmod( "$folder/$path", '100755' === $file['mode'] ? 0755 : 0644 );
		}
	}
}
