<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Stages;

use Automattic\WooCommerce\WooPaymentsPort\Rewrite\OtherFiles;

/**
 * The extension's change in core's shape: the files that core carries before the change, and after it.
 */
final class ConvertResult extends StageResult {

	/** What to say above the list of places that a person must correct. */
	public const BROKEN = 'The tool does not correct these places. Each is a path in a script or stylesheet that does not lead to the same file in core, a heredoc or an unknown doc tag in PHP that holds the old name of a class, an address in a PHP test that the rules do not convert, or the name of a class that core leaves out. Correct them by hand:';

	/**
	 * Holds the result.
	 *
	 * @param string                                                            $headline What happened.
	 * @param array<string, list<string>>                                       $skipped  Extension paths that are not ported, keyed by the reason.
	 * @param array<string, array{mode: string, id: string}>                    $before   The files before the change, keyed by core path.
	 * @param array<string, array{mode: string, id: string}>                    $after    The files after it.
	 * @param list<array{change: string, core: string, extension: string|null}> $files    What differs between the two. A file without an extension path is written by the tool.
	 * @param array<string, array{name: string, from: string}>                  $names    The names of the classes that the change adds, each with who gave it, keyed by old name.
	 * @param array<string, string>                                             $unnamed  Classes from earlier changes that the name table does not have, each with the name that the rules gave it here.
	 * @param list<string>                                                      $notes    What a person must look at.
	 * @param list<array{file: string, line: int, code: string, why: string}>   $broken   Places in the change that a person must correct.
	 */
	public function __construct(
		string $headline,
		public readonly array $skipped,
		public readonly array $before = array(),
		public readonly array $after = array(),
		public readonly array $files = array(),
		public readonly array $names = array(),
		public readonly array $unnamed = array(),
		public readonly array $notes = array(),
		public readonly array $broken = array(),
	) {
		$facts = array(
			'files'        => $files,
			'new_names'    => $names,
			'unnamed'      => $unnamed,
			'not_ported'   => $skipped,
			'for_a_person' => $notes,
			'broken'       => $broken,
		);
		parent::__construct( self::OK, $headline, $files ? array() : array( ...$this->skipped(), ...$this->for_a_person() ), $facts );
	}

	/**
	 * The files that are not ported, one text for each reason. A long list is cut; `--json` has all of it.
	 *
	 * @return list<string>
	 */
	public function skipped(): array {
		return array_map( static fn( string $why, array $paths ): string => self::listed( "Not ported, $why", count( $paths ) > 6 ? array( ...array_slice( $paths, 0, 5 ), 'and ' . ( count( $paths ) - 5 ) . ' more' ) : $paths ), array_keys( $this->skipped ), $this->skipped );
	}

	/**
	 * What a person must check or do, one text for each thing.
	 *
	 * @return list<string>
	 */
	public function for_a_person(): array {
		$notes = array_map( static fn( string $note ): string => "For a person: $note", $this->notes );
		return array( ...$notes, ...( $this->broken ? array( self::BROKEN . "\n" . rtrim( OtherFiles::text( $this->broken ) ) ) : array() ) );
	}
}
