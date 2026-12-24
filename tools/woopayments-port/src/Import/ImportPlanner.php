<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Import;

use Automattic\WooCommerce\WooPaymentsPort\Git\Trailers;
use Automattic\WooCommerce\WooPaymentsPort\Messages\ReferenceRewriter;
use Automattic\WooCommerce\WooPaymentsPort\Names\NameTable;
use Automattic\WooCommerce\WooPaymentsPort\Port\SourceCommit;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;
use Automattic\WooCommerce\WooPaymentsPort\Trees\StoredTree;

/**
 * Makes the first import, as four parts on one line of commits:
 *
 * 1. history:  every extension commit up to the base, with files at their core paths and contents as they were written;
 * 2. rules:    one commit that applies the rewriting rules and moves no file;
 * 3. commit:   every commit of the extension's main branch after the base, rewritten; a merge is one commit with all it brings;
 * 4. removals: one commit that removes the files core does not carry.
 *
 * The commits keep their authors and dates, and the tool's own two commits take their date from the extension, so the
 * same configuration always gives the same commit ids.
 */
final class ImportPlanner {

	/** How the last commit of an import for practice begins, so nobody takes it for the real one. */
	public const PRACTICE = 'PRACTICE, DO NOT MERGE: ';

	/** Author of the commits that no person wrote. */
	private const BOT = array( 'WooPayments import', 'woopayments-import@woocommerce.invalid' );

	/**
	 * Rewrites the messages.
	 *
	 * @var ReferenceRewriter
	 */
	private readonly ReferenceRewriter $references;

	/**
	 * Takes the tool's parts.
	 *
	 * @param Toolkit   $tool        The tool's parts.
	 * @param NameTable $names       The names.
	 * @param bool      $is_practice Whether the import is only for practice.
	 */
	public function __construct( private readonly Toolkit $tool, private readonly NameTable $names, private readonly bool $is_practice = false ) {
		$this->references = $tool->references();
	}

	/**
	 * Makes the import in the workshop.
	 */
	public function plan(): ImportPlan {
		$git     = $this->tool->workshop->git;
		$base    = $this->tool->extension->text( 'import_base' );
		$tip     = $this->tool->extension->text( 'import_tip' );
		$names   = $this->names;
		$commits = $git->items( array( 'rev-list', '--reverse', '--first-parent', "$base..$tip" ) );
		$this->tool->trees->prepare( array( $base, ...$commits ), $names );

		$unnamed = array();
		foreach ( array( $base, ...$commits ) as $commit ) {
			$unnamed += $this->tool->trees->get( $commit, $names )->proposed;
		}
		if ( $unnamed ) {
			throw new Stopped( "These classes have no row in the name table. The rules propose the names below. Review them, add the rows to data/name-table.json and commit the file.\n\n" . NameTable::file( $this->tool->settings->text( 'namespace' ), 'proposed', $unnamed ) );
		}
		$at_base = $this->tool->trees->get( $base, $names );
		$history = $this->history( $base, $at_base );
		$start   = SourceCommit::read( $this->tool->workshop, $base, $git->id( "$base^" ) ?? $base );
		$rules   = $this->bot_commit( $at_base->tree, $history, "Apply the WooPayments import rules\n\nMechanical commit: the files are what the tool makes from the extension\ncommit below. It moves no file.", "rules $base", $start );
		$line    = $rules;
		$last    = $start;
		foreach ( $commits as $commit ) {
			$last = SourceCommit::read( $this->tool->workshop, $commit, "$commit^" );
			$line = $this->tool->workshop->write_commit( $this->tool->trees->get( $commit, $names )->tree, array( $line ), $this->message( $last->message, $commit, 'commit' ), $last->author + $last->committer );
		}
		$removed = $this->removed( $this->tool->trees->get( $tip, $names ) );
		$result  = $this->bot_commit( $this->tree( 'removals', $tip ), $line, ( $this->is_practice ? self::PRACTICE : '' ) . "Finish the WooPayments import\n\nMechanical commit: it removes the paths listed under \"removed_from_core\" in\nthe port tool's layout.json. Files: " . count( $removed ) . '.', "removals $tip", $last );
		return new ImportPlan(
			$base,
			$tip,
			$history,
			$rules,
			$line,
			$result,
			(int) $git->run( array( 'rev-list', '--count', $history ) ),
			count( $commits ),
			$removed,
			$this->tool->trees->get( $tip, $names )->broken
		);
	}

	/**
	 * The tree one part of the import must have, for checking a commit of it.
	 *
	 * @param string $part   history, rules, commit or removals.
	 * @param string $commit The extension commit it is made from.
	 */
	public function tree( string $part, string $commit ): string {
		$names = $this->names;
		if ( 'rules' === $part || 'commit' === $part ) {
			return $this->tool->trees->get( $commit, $names )->tree;
		}
		if ( 'removals' === $part ) {
			$stored = $this->tool->trees->get( $commit, $names );
			return $this->tool->workshop->write_tree( array_fill_keys( $this->removed( $stored ), null ), $stored->tree );
		}
		if ( 'history' !== $part ) {
			throw new Stopped( "The commit says it is the part \"$part\" of the import, which does not exist." );
		}
		$base  = $this->tool->extension->text( 'import_base' );
		$paths = $this->paths( $base, $this->tool->trees->get( $base, $names ) );
		$files = array();
		foreach ( $this->tool->workshop->git->files( $commit ) as $path => $file ) {
			if ( isset( $paths[ $path ] ) ) {
				$files[ $paths[ $path ] ] = $file;
			}
		}
		return $this->tool->workshop->write_tree( $files );
	}

	/**
	 * Copies the extension's history with new paths and messages.
	 *
	 * @param string     $base    The import base.
	 * @param StoredTree $at_base The rewritten extension at the base.
	 * @return string The last commit.
	 */
	private function history( string $base, StoredTree $at_base ): string {
		$git = $this->tool->workshop->git;
		$git->run( array( 'update-ref', 'refs/import/source', $base ) );
		$exported = $git->run( array( 'fast-export', '--no-data', '--show-original-ids', '--reencode=no', 'refs/import/source' ) );
		$stream   = new HistoryStream( $this->paths( $base, $at_base ), fn( string $message, string $commit ): string => $this->message( $message, $commit, 'history' ) );
		$git->run( array( 'fast-import', '--quiet', '--force' ), $stream->edit( $exported, 'refs/import/history' ) );
		return (string) $git->id( 'refs/import/history' );
	}

	/**
	 * The path of every file in the history.
	 *
	 * @param string     $base    The import base.
	 * @param StoredTree $at_base The rewritten extension at the base.
	 * @return array<string, string>
	 */
	private function paths( string $base, StoredTree $at_base ): array {
		return ( new HistoryPaths( $this->tool->workshop->git, $base, $at_base->paths, $this->tool->layout ) )->paths;
	}

	/**
	 * The message of an imported commit.
	 *
	 * @param string $message The extension's message.
	 * @param string $commit  The extension commit.
	 * @param string $part    Which part of the import it is in.
	 */
	private function message( string $message, string $commit, string $part ): string {
		return Trailers::add(
			$this->references->rewrite( $message, $commit ),
			array(
				Trailers::COMMIT => $commit,
				Trailers::IMPORT => $part,
			)
		);
	}

	/**
	 * Core paths of the files that core does not carry.
	 *
	 * @param StoredTree $stored The rewritten extension.
	 * @return list<string>
	 */
	private function removed( StoredTree $stored ): array {
		return array_values( array_filter( $stored->paths, fn( string $path ): bool => $this->tool->layout->is_removed( $path ), ARRAY_FILTER_USE_KEY ) );
	}

	/**
	 * Writes one of the tool's own commits.
	 *
	 * @param string       $tree    Its tree.
	 * @param string       $onto  Its parent.
	 * @param string       $message Its message.
	 * @param string       $part    Value of the import trailer.
	 * @param SourceCommit $dated   The extension commit it takes its date from.
	 */
	private function bot_commit( string $tree, string $onto, string $message, string $part, SourceCommit $dated ): string {
		$date = $dated->committer['GIT_COMMITTER_DATE'];
		return $this->tool->workshop->write_commit(
			$tree,
			array( $onto ),
			Trailers::add(
				$message,
				array(
					Trailers::IMPORT => $part,
					Trailers::TOOL   => $this->tool->version(),
				)
			),
			array(
				'GIT_AUTHOR_NAME'     => self::BOT[0],
				'GIT_AUTHOR_EMAIL'    => self::BOT[1],
				'GIT_AUTHOR_DATE'     => $date,
				'GIT_COMMITTER_NAME'  => self::BOT[0],
				'GIT_COMMITTER_EMAIL' => self::BOT[1],
				'GIT_COMMITTER_DATE'  => $date,
			)
		);
	}
}
