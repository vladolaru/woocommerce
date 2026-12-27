<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Import;

use Automattic\WooCommerce\WooPaymentsPort\Git\Trailers;
use Automattic\WooCommerce\WooPaymentsPort\Messages\ReferenceRewriter;
use Automattic\WooCommerce\WooPaymentsPort\Names\NameTable;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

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

	/** Why a row can still be missing when `doctor` finds none. */
	private const OLDER_COMMITS = '`doctor` names the rows that the import tip needs, in seconds. An older commit can need more, and only the import converts all of them.';

	/** Author of the commits that no person wrote. */
	private const BOT = array( 'WooPayments import', 'woopayments-import@woocommerce.invalid' );

	/**
	 * Rewrites the messages.
	 *
	 * @var ReferenceRewriter
	 */
	private readonly ReferenceRewriter $references;

	/**
	 * The converted extension commits.
	 *
	 * @var TreeStore
	 */
	private readonly TreeStore $trees;

	/**
	 * Takes the tool's parts.
	 *
	 * @param Toolkit   $tool        The tool's parts.
	 * @param NameTable $names       The names.
	 * @param bool      $is_practice Whether the import is only for practice.
	 */
	public function __construct( private readonly Toolkit $tool, private readonly NameTable $names, private readonly bool $is_practice = false ) {
		$this->references = $tool->references();
		$this->trees      = new TreeStore( $tool );
	}

	/**
	 * Makes the import in the workshop.
	 */
	public function plan(): ImportPlan {
		$git     = $this->trees->workshop->git;
		$base    = $this->tool->extension->text( 'import_base' );
		$tip     = $this->tool->extension->text( 'import_tip' );
		$names   = $this->names;
		$commits = array_reverse( array_keys( $this->tool->clone_of_the_extension()->main_line( $base, $tip ) ) );
		$this->trees->prepare( array( $base, ...$commits ), $names );

		$unnamed = array();
		foreach ( array( $base, ...$commits ) as $commit ) {
			try {
				$unnamed += $this->trees->get( $commit, $names )->proposed;
			} catch ( Stopped $e ) {
				throw new Stopped( "At the extension commit $commit: {$e->getMessage()}\n\n" . self::OLDER_COMMITS . " To try a row on this one, in seconds: rewrite $commit" );
			}
		}
		if ( $unnamed ) {
			throw new Stopped( 'These classes have no row in the name table: ' . implode( ', ', array_keys( $unnamed ) ) . '. ' . ImportCheck::proposed( $this->tool, $unnamed ) . "\n\n" . self::OLDER_COMMITS );
		}
		$at_base = $this->trees->get( $base, $names );
		$history = $this->history( $base, $at_base );
		$start   = SourceCommit::read( $git, $base );
		$rules   = $this->bot_commit( $at_base->tree, $history, "Apply the WooPayments import rules\n\nMechanical commit: the files are what the tool makes from the extension\ncommit below. It moves no file.", "rules $base", $start );
		$line    = $rules;
		$last    = $start;
		foreach ( $commits as $commit ) {
			$last = SourceCommit::read( $git, $commit );
			$line = $this->trees->workshop->objects->commit( $this->trees->get( $commit, $names )->tree, $line, $this->message( $last->message, $commit, 'commit' ), $last->people );
		}
		$removed = $this->trees->removed( $this->trees->get( $tip, $names ) );
		$result  = $this->bot_commit( $this->tree( 'removals', $tip ), $line, ( $this->is_practice ? self::PRACTICE : '' ) . "Finish the WooPayments import\n\nMechanical commit: it removes the paths listed under \"removed_from_core\" and\n\"made_by_core\" in the port tool's layout.json. Files: " . count( $removed ) . '.', "removals $tip", $last );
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
			$this->trees->get( $tip, $names )->broken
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
			return $this->trees->get( $commit, $names )->tree;
		}
		if ( 'removals' === $part ) {
			return $this->trees->carried( $this->trees->get( $commit, $names ) );
		}
		if ( 'history' !== $part ) {
			throw new Stopped( "The commit says it is the part \"$part\" of the import, which does not exist." );
		}
		$base  = $this->tool->extension->text( 'import_base' );
		$paths = $this->paths( $base, $this->trees->get( $base, $names ) );
		$files = array();
		foreach ( $this->trees->workshop->git->files( $commit ) as $path => $file ) {
			if ( isset( $paths[ $path ] ) ) {
				$files[ $paths[ $path ] ] = $file;
			}
		}
		return $this->trees->workshop->objects->tree( $files );
	}

	/**
	 * Copies the extension's history with new paths and messages.
	 *
	 * @param string     $base    The import base.
	 * @param StoredTree $at_base The rewritten extension at the base.
	 * @return string The last commit.
	 */
	private function history( string $base, StoredTree $at_base ): string {
		$git = $this->trees->workshop->git;
		$git->run( array( 'update-ref', 'refs/import/source', $base ) );
		$exported = $git->run( array( 'fast-export', '--no-data', '--show-original-ids', '--reencode=no', 'refs/import/source' ) );
		$stream   = new HistoryStream( $this->paths( $base, $at_base ), fn( string $message, string $commit ): string => $this->message( $message, $commit, 'history' ) );
		$git->run( array( 'fast-import', '--quiet', '--force' ), $stream->edit( $exported, 'refs/import/history' ) );
		return (string) $git->id( 'refs/import/history' );
	}

	/**
	 * The core path of every file that ever existed in the extension up to the import base. Files that exist at the base get
	 * their final path through the whole history, so `git log` and `git blame` in core follow them without a rename. Older files
	 * get the path their folder moves to.
	 *
	 * @param string     $base    The import base.
	 * @param StoredTree $at_base The rewritten extension at the base.
	 * @return array<string, string> Keyed by extension path.
	 */
	private function paths( string $base, StoredTree $at_base ): array {
		$paths = $at_base->paths;
		foreach ( $this->trees->workshop->git->items( array( 'log', '-m', '--format=', '--name-only', '--no-renames', '-z', $base ), "\0" ) as $path ) {
			$path = trim( $path, "\n" );
			if ( '' !== $path && ! $this->tool->layout->is_left_out( $path ) ) {
				$paths[ $path ] ??= $this->tool->layout->moved( $path );
			}
		}
		$taken = array();
		foreach ( $paths as $path => $place ) {
			$other = $taken[ strtolower( $place ) ] ?? null;
			if ( null !== $other ) {
				throw new Stopped( "Two files of the history, $other and $path, would both go to $place." );
			}
			$taken[ strtolower( $place ) ] = $path;
		}
		return $paths;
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
	 * Writes one of the tool's own commits.
	 *
	 * @param string       $tree    Its tree.
	 * @param string       $onto  Its parent.
	 * @param string       $message Its message.
	 * @param string       $part    Value of the import trailer.
	 * @param SourceCommit $dated   The extension commit it takes its date from.
	 */
	private function bot_commit( string $tree, string $onto, string $message, string $part, SourceCommit $dated ): string {
		$who = array( ...self::BOT, $dated->people['GIT_COMMITTER_DATE'] );
		return $this->trees->workshop->objects->commit(
			$tree,
			$onto,
			Trailers::add(
				$message,
				array(
					Trailers::IMPORT => $part,
					Trailers::TOOL   => Toolkit::VERSION,
				)
			),
			SourceCommit::person( 'AUTHOR', ...$who ) + SourceCommit::person( 'COMMITTER', ...$who )
		);
	}
}
