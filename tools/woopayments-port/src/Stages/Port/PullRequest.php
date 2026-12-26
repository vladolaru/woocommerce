<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Stages\Port;

use Automattic\WooCommerce\WooPaymentsPort\Cli\PullRequestText;
use Automattic\WooCommerce\WooPaymentsPort\Git\Trailers;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\OtherFiles;
use Automattic\WooCommerce\WooPaymentsPort\Stages\ConvertResult;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * The text for the pull request of a port, in the sections of core's template.
 */
final class PullRequest {

	/**
	 * The text.
	 *
	 * @param CheckResult   $checked   The change and where it goes.
	 * @param ConvertResult $converted The change in core's shape.
	 * @param ApplyResult   $applied   What git made of it.
	 */
	public static function text( CheckResult $checked, ConvertResult $converted, ApplyResult $applied ): string {
		$change  = $checked->change;
		$address = $change->trailers[ Trailers::PULL_REQUEST ];
		$since   = $change->trailers[ Trailers::SINCE ];
		$source  = ( null === $since ? 'extension commit' : "the extension's branch up to commit" ) . " `$change->commit`";
		$count   = array_count_values( array_column( $converted->files, 'change' ) );
		$lines   = array(
			'Ports ' . ( null === $address ? $source : "$address ($source)" ) . ' into the built-in WooPayments code' . ( null === $since ? '' : ": everything since `$since`" ) . '. The extension commit is ' . ( $change->is_merged ? '' : 'NOT ' ) . 'on the extension\'s main branch.',
			'',
			'**What the tool did** (`' . Toolkit::VERSION . '`, on core commit `' . substr( $checked->base, 0, 12 ) . '`)',
			'- Files: ' . implode( ', ', array_map( static fn( string $kind, int $number ): string => "$number $kind", array_keys( $count ), $count ) ) . '.',
		);
		foreach ( $converted->skipped as $why => $paths ) {
			$lines[] = '- Not ported, ' . count( $paths ) . " $why: " . self::quoted( array_slice( $paths, 0, 5 ) ) . ( count( $paths ) > 5 ? ' and ' . ( count( $paths ) - 5 ) . ' more' : '' ) . '.';
		}
		array_push( $lines, '', '**What a person did or must check**' );
		$lines[] = $applied->collided ? '- These files collided with core\'s own changes, and a person resolved them: ' . self::quoted( $applied->collided ) . '. Review them line by line.' : '- No file collided with core\'s own changes.';
		foreach ( $converted->names as $old => $row ) {
			$lines[] = "- New name: `$old` becomes `{$row['name']}` ({$row['from']}).";
		}
		foreach ( $converted->notes as $note ) {
			$lines[] = "- $note";
		}
		if ( $converted->broken ) {
			$lines[] = '- ' . ConvertResult::BROKEN . "\n\n```text\n" . OtherFiles::text( $converted->broken ) . "```\n";
		}
		$entries = array_filter( array_column( $converted->files, 'core' ), static fn( string $path ): bool => str_contains( $path, '/changelog/' ) );
		return PullRequestText::fill(
			implode( "\n", $lines ),
			array( 'Check the commit against the tool: `tools/woopayments-port/bin/woopayments-port verify ' . ( $applied->commit ?? '<commit>' ) . '`. It counts the files that are exactly the extension\'s and lists the ones to read.' . ( $applied->collided ? ' The files named above are among those.' : '' ) ),
			$entries ? 'The commit has the entry ' . self::quoted( $entries ) . '.' : 'The tool wrote no entry; see above.'
		) . "\nPorted from:\n\n" . Trailers::lines( $change->trailers );
	}

	/**
	 * Paths as code.
	 *
	 * @param array<string> $paths The paths.
	 */
	private static function quoted( array $paths ): string {
		return '`' . implode( '`, `', $paths ) . '`';
	}
}
