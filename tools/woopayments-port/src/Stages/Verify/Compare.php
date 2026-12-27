<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Stages\Verify;

use Automattic\WooCommerce\WooPaymentsPort\Stages\ConvertResult;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * Compares a port with the converted change, one path at a time. It does not look for renamed files: one that git followed to
 * another place comes out as two paths to read.
 */
final class Compare {

	/** The reasons why a person must read a file. */
	public const NOT_THE_EXTENSIONS = 'not part of the extension\'s change';
	public const MARKS              = 'has conflict marks';
	public const MISSING            = 'the extension\'s change to this file is not in the commit';
	public const DECIDED            = 'a person or git decided';
	public const DIFFERS            = 'differs from both';

	/**
	 * Takes the tool's parts.
	 *
	 * @param Toolkit $tool The tool's parts.
	 */
	public function __construct( private readonly Toolkit $tool ) {
	}

	/**
	 * Compares every file that the extension's change or the commit touches.
	 *
	 * @param ReadResult    $read      The commit.
	 * @param ConvertResult $converted The extension's change in core's shape.
	 */
	public function run( ReadResult $read, ConvertResult $converted ): CompareResult {
		$git        = $this->tool->core->git;
		$core       = $git->files( $read->base );
		$here       = $git->files( $read->commit );
		$touched    = array_map( 'strval', array_keys( $git->changes( $read->base, $read->commit ) ) );
		$changed    = array_column( $converted->files, 'core' );
		$tables     = array_values( array_filter( $touched, fn( string $path ): bool => str_starts_with( $path, "{$this->tool->path}/data/" ) || str_starts_with( $path, "{$this->tool->path}/config/" ) ) );
		$extensions = array();
		$merged     = array();
		$to_read    = array_fill_keys( array_diff( $touched, $changed, $tables ), self::NOT_THE_EXTENSIONS );
		foreach ( $changed as $path ) {
			$before = $converted->before[ $path ] ?? null;
			$after  = $converted->after[ $path ] ?? null;
			$ours   = $core[ $path ] ?? null;
			$now    = $here[ $path ] ?? null;
			$merge  = $this->merge( $before, $ours, $after );
			if ( $now === $after && in_array( $ours, array( $before, $after ), true ) ) {
				$extensions[] = $path;
			} elseif ( null !== $merge && $now === $merge ) {
				$merged[] = $path;
			} else {
				$to_read[ $path ] = match ( true ) {
					null !== $now && 1 === preg_match( '/^(?:<{7}|>{7}) /m', $git->blobs( array( $now['id'] ) )[ $now['id'] ] ) => self::MARKS,
					$now === $ours  => self::MISSING,
					null === $merge => self::DECIDED,
					default         => self::DIFFERS,
				};
			}
		}
		ksort( $to_read, SORT_STRING );
		return new CompareResult( $extensions, $merged, $to_read, $tables );
	}

	/**
	 * Git's merge of a single file, or null when git cannot do it alone: both sides changed the same lines, one side has no such
	 * file, or it is not a text.
	 *
	 * @param array{mode: string, id: string}|null $before The converted file before the change.
	 * @param array{mode: string, id: string}|null $ours   Core's file.
	 * @param array{mode: string, id: string}|null $after  The converted file after the change.
	 * @return array{mode: string, id: string}|null
	 */
	private function merge( ?array $before, ?array $ours, ?array $after ): ?array {
		if ( null === $before || null === $ours || null === $after ) {
			return null;
		}
		// The status is the number of conflicts, up to 127, or 255 for a file that is not a text. Cherry-pick uses this algorithm too.
		[ $status, $id ] = $this->tool->core->git->attempt( array( 'merge-file', '--object-id', '--diff-algorithm=histogram', $ours['id'], $before['id'], $after['id'] ), array( ...range( 0, 127 ), 255 ) );
		return 0 !== $status ? null : array(
			'mode' => $before['mode'] === $after['mode'] ? $ours['mode'] : $after['mode'],
			'id'   => trim( $id ),
		);
	}
}
