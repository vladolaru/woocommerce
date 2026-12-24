<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Import;

use Automattic\WooCommerce\WooPaymentsPort\Config;
use Automattic\WooCommerce\WooPaymentsPort\Git\Workshop;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\RemovedCode;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * What must be true before the import can run. The tool cannot see whether the imported code works, but it can see these
 * reasons why it would not.
 */
final class ImportCheck {

	/**
	 * Takes the tool's parts.
	 *
	 * @param Toolkit $tool The tool's parts.
	 */
	public function __construct( private readonly Toolkit $tool ) {
	}

	/**
	 * Everything that stops the import, each with what to do about it. Nothing when it can run.
	 */
	public function problems(): string {
		$tip = $this->tool->extension_commit( $this->tool->extension->text( 'import_tip' ) );
		return implode( "\n\n", array_filter( array( $this->unmerged( $tip ), $this->open_questions(), $this->open_places(), $this->missing_changes( $tip ), $this->still_there( $tip ), $this->wrong_in_a_store( $tip ), $this->unknown_numbers( $tip ), ...$this->found_by_the_rules( $tip ) ) ) );
	}

	/**
	 * The import takes only commits that were merged in the extension, from the base to the tip.
	 *
	 * @param string $tip The import tip.
	 */
	private function unmerged( string $tip ): string {
		$line = $this->tool->workshop->git->items( array( 'rev-list', '--first-parent', Workshop::EXTENSION ) );
		$base = array_search( $this->tool->extension->text( 'import_base' ), $line, true );
		return false !== $base && in_array( $tip, array_slice( $line, 0, $base + 1 ), true ) ? '' : 'The import base and tip in config/extension.json must both be commits of the extension\'s main branch, the base first. They are not, on ' . $this->tool->main_branch() . '.';
	}

	/**
	 * Decisions in config/layout.json that nobody has made yet.
	 */
	private function open_questions(): string {
		$open = array_filter( $this->tool->layout->reasons, static fn( string $reason ): bool => str_starts_with( $reason, 'OPEN QUESTION' ) );
		return ! $open ? '' : "Nobody has decided yet whether core removes these paths. Decide, and write the reason into \"removed_from_core\" in config/layout.json:\n  " . implode( "\n  ", array_keys( $open ) );
	}

	/**
	 * Places in core that config/layout.json does not have as they were decided. The history carries files at their final
	 * paths, so the import must not run with others.
	 */
	private function open_places(): string {
		$open = array_map(
			static fn( Config $row ): string => "  {$row->text( 'what' )}\n    {$row->text( 'state' )}\n    Settled by: {$row->text( 'settled_by' )}",
			Config::read( "{$this->tool->folder}/config/layout.json" )->rows( 'open' )
		);
		return ! $open ? '' : "These places in core are not settled. Files keep the place that the import gives them, so settle each one first, and then take its row out of \"open\" in config/layout.json:\n" . implode( "\n", $open );
	}

	/**
	 * The lines that a person has marked in config/exceptions.json as wrong in core, if the extension still has them.
	 *
	 * @param string $tip The import tip.
	 * @return list<Config> The rows.
	 */
	public function known_to_be_wrong( string $tip ): array {
		$marked = array_filter( $this->tool->exceptions->rows( 'paths' ), static fn( Config $row ): bool => str_starts_with( $row->text( 'reason' ), 'NOT RIGHT IN CORE' ) );
		return array_values( array_filter( $marked, fn( Config $row ): bool => str_contains( (string) $this->tool->workshop->git->show( $tip, $row->text( 'file' ) ), $row->text( 'line' ) ) ) );
	}

	/**
	 * Those of them in product code. The ones in tests do not stop the import: they do not run in a store.
	 *
	 * @param string $tip The import tip.
	 */
	private function wrong_in_a_store( string $tip ): string {
		$wrong = array();
		foreach ( $this->known_to_be_wrong( $tip ) as $row ) {
			if ( null !== $this->tool->layout->class_folder( $row->text( 'file' ) ) ) {
				$wrong[] = "  {$row->text( 'file' )}: {$row->text( 'line' )}\n    {$row->text( 'reason' )}";
			}
		}
		return ! $wrong ? '' : "These lines of product code would be wrong in core. Change them in the extension:\n" . implode( "\n", $wrong );
	}

	/**
	 * Numbers in commit messages that are too new for the list of pull requests. The kind of their links would be guessed.
	 *
	 * @param string $tip The import tip.
	 */
	private function unknown_numbers( string $tip ): string {
		$references = $this->tool->references();
		$numbers    = array();
		foreach ( $this->tool->workshop->git->items( array( 'log', '-z', '--format=%H%n%B', $tip ), "\0" ) as $entry ) {
			[ $commit, $message ] = explode( "\n", $entry, 2 );
			try {
				array_push( $numbers, ...$references->guessed( $references->rewrite( $message, $commit ) ) );
			} catch ( Stopped $e ) {
				return $e->getMessage();
			}
		}
		sort( $numbers );
		return ! $numbers ? '' : 'Commit messages name ' . implode( ', ', array_unique( $numbers ) ) . ', which data/pull-numbers.json does not cover. Run `pull-requests` to update the list.';
	}

	/**
	 * The changes that the extension itself must have and does not have. Each is a patch named in config/extension.json.
	 *
	 * @param string $tip The import tip.
	 */
	private function missing_changes( string $tip ): string {
		$missing = array();
		foreach ( $this->tool->extension->texts( 'prerequisites' ) as $patch ) {
			if ( ! is_file( "{$this->tool->folder}/$patch" ) ) {
				$missing[] = "  $patch (the file is gone, so this cannot be checked)";
			} elseif ( ! $this->has_change( $tip, "{$this->tool->folder}/$patch" ) ) {
				$missing[] = "  $patch";
			}
		}
		return ! $missing ? '' : "The extension does not have these changes yet at the import tip $tip:\n" . implode( "\n", $missing )
			. "\nMerge them in the extension's repository, then set \"import_tip\" in config/extension.json to a commit that has them. If the extension got such a change in another form, check that by hand and take the patch off the list \"prerequisites\" in the same file.";
	}

	/**
	 * What the extension must have removed itself, and still has. Each is a row of "must_be_gone" in config/extension.json: a
	 * text in a file, or the whole file when the text is empty. A row that finds nothing at the import base either would always
	 * pass, so it stops the import too.
	 *
	 * @param string $tip The import tip.
	 */
	private function still_there( string $tip ): string {
		$has   = function ( string $commit, Config $row ): bool {
			$content = $this->tool->workshop->git->show( $commit, $row->text( 'file' ) );
			return null !== $content && str_contains( $content, $row->text( 'text' ) );
		};
		$found = array();
		foreach ( $this->tool->extension->rows( 'must_be_gone' ) as $row ) {
			$place = "  {$row->text( 'file' )}" . ( '' === $row->text( 'text' ) ? '' : ": {$row->text( 'text' )}" ) . "\n    ";
			if ( $has( $tip, $row ) ) {
				$found[] = "$place{$row->text( 'reason' )} Removed by: " . ( '' === $row->text( 'removed_by' ) ? 'nothing yet' : $row->text( 'removed_by' ) ) . '.';
			} elseif ( ! $has( $this->tool->extension->text( 'import_base' ), $row ) ) {
				$found[] = "{$place}The import base does not have this either, so the row checks nothing. Correct it in config/extension.json.";
			}
		}
		return ! $found ? '' : "These must be gone from the extension at the import tip $tip:\n" . implode( "\n", $found )
			. "\nMerge what removes them in the extension's repository, then set \"import_tip\" in config/extension.json to a commit without them.";
	}

	/**
	 * What the rules find at the import tip: classes without a reviewed name, carried code that uses what the import
	 * removes, or code that they do not know.
	 *
	 * @param string $tip The import tip.
	 * @return list<string>
	 */
	private function found_by_the_rules( string $tip ): array {
		try {
			$stored = $this->tool->trees->get( $tip, $this->tool->names() );
		} catch ( Stopped $e ) {
			return array( $e->getMessage() );
		}
		$uses = $stored->uses_removed;
		return array(
			! $stored->proposed ? '' : 'At the import tip, these classes have no row in the name table: ' . implode( ', ', array_keys( $stored->proposed ) ) . '. `import --dry-run` prints the rows that the rules propose. Review them and add them to data/name-table.json.',
			! $uses ? '' : 'At the import tip, code that core carries uses code that core removes. Places: ' . count( $uses ) . "\n\n" . RemovedCode::text( $uses ) . "\n" . RemovedCode::TODO,
		);
	}

	/**
	 * Whether a commit already has the change of a patch: the patch can be taken back from it.
	 *
	 * @param string $commit Extension commit.
	 * @param string $patch  The patch file.
	 */
	private function has_change( string $commit, string $patch ): bool {
		$workshop = $this->tool->workshop;
		$index    = array( 'GIT_INDEX_FILE' => "$workshop->folder/index-" . bin2hex( random_bytes( 6 ) ) );
		$workshop->git->run( array( 'read-tree', $commit ), '', $index );
		$result = $workshop->git->attempt( array( 'apply', '--cached', '--check', '--reverse', $patch ), '', $index );
		unlink( $index['GIT_INDEX_FILE'] );
		return 0 === $result->status;
	}
}
