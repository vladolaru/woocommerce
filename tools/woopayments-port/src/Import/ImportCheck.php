<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Import;

use Automattic\WooCommerce\WooPaymentsPort\Config;
use Automattic\WooCommerce\WooPaymentsPort\Line;
use Automattic\WooCommerce\WooPaymentsPort\Names\NameTable;
use Automattic\WooCommerce\WooPaymentsPort\Rewrite\UnclearCode;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * What must be true before the import can run. The tool cannot see whether the imported code works, but it can see these
 * reasons why it would not.
 */
final class ImportCheck {

	/** What to say above the list of lines that known_to_be_wrong() finds. */
	public const REPAIRS = 'Repair these lines, which are known to be wrong in core:';

	/**
	 * The converted extension commits, and the workshop.
	 *
	 * @var TreeStore
	 */
	private readonly TreeStore $trees;

	/**
	 * Takes the tool's parts.
	 *
	 * @param Toolkit $tool The tool's parts.
	 */
	public function __construct( private readonly Toolkit $tool ) {
		$this->trees = new TreeStore( $tool );
	}

	/**
	 * Everything that stops the import, each with what to do about it. Nothing when it can run.
	 *
	 * @param NameTable $names The name table at the commit that the import goes on top of.
	 */
	public function problems( NameTable $names ): string {
		$tip = $this->tool->clone_of_the_extension()->commit( $this->tool->extension->text( 'import_tip' ) );
		return implode( "\n\n", array_filter( array( $this->unmerged( $tip ), $this->open_places(), $this->missing_changes( $tip ), $this->wrong_traces( $tip, 'must_be_there' ), $this->wrong_traces( $tip, 'must_be_gone' ), self::names_to_approve( $names ), $this->wrong_in_a_store( $tip ), $this->unknown_numbers( $tip ), ...$this->found_by_the_rules( $tip ) ) ) );
	}

	/**
	 * The import takes only commits that were merged in the extension, from the base to the tip.
	 *
	 * @param string $tip The import tip.
	 */
	private function unmerged( string $tip ): string {
		$line = array_keys( $this->tool->clone_of_the_extension()->main_line() );
		$base = array_search( $this->tool->extension->text( 'import_base' ), $line, true );
		return false !== $base && in_array( $tip, array_slice( $line, 0, $base + 1 ), true ) ? '' : 'The import base and tip in config/extension.json must both be commits of the extension\'s main branch, the base first. They are not, on ' . $this->tool->clone_of_the_extension()->name . '.';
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
	 * The lines that a person has marked in config/exceptions.json as wrong in core, if the extension still has them. With
	 * `"in_core": "wrong"` the extension must change the line. With `"repair"` it cannot, and people change it in core.
	 *
	 * @param string $tip The import tip.
	 * @return list<Config> The rows.
	 */
	public function known_to_be_wrong( string $tip ): array {
		$rows   = array_merge( ...array_map( $this->tool->exceptions->rows( ... ), array_keys( UnclearCode::LISTS ) ) );
		$marked = array_filter( $rows, static fn( Config $row ): bool => $row->is( 'in_core', 'wrong' ) || $row->is( 'in_core', 'repair' ) );
		return array_values( array_filter( $marked, fn( Config $row ): bool => Line::is_in( (string) $this->trees->workshop->git->show( $tip, $row->text( 'file' ) ), $row->text( 'line' ) ) ) );
	}

	/**
	 * Those of them in product code. The ones in tests do not stop the import: they do not run in a store.
	 *
	 * @param string $tip The import tip.
	 */
	private function wrong_in_a_store( string $tip ): string {
		$rows  = array_filter( $this->known_to_be_wrong( $tip ), fn( Config $row ): bool => $row->is( 'in_core', 'wrong' ) && null !== $this->tool->layout->class_folder( $row->text( 'file' ) ) );
		$wrong = array_map( static fn( Config $row ): string => "  {$row->text( 'file' )}: {$row->text( 'line' )}\n    {$row->text( 'reason' )}", $rows );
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
		foreach ( $this->trees->workshop->git->messages( $tip ) as $commit => $message ) {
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
	 * The traces of a change of the extension that are not as they must be at the import tip. Each is a row of config/extension.json:
	 * a text in a file, or the whole file when the text is empty. The import base must have it the other way around: a row that
	 * is right there already would always pass, so it stops the import too. What must be there must be code: a comment or a
	 * string that says the same is not enough. What must be gone must be gone from those too.
	 *
	 * @param string $tip  The import tip.
	 * @param string $kind `must_be_there` or `must_be_gone`.
	 */
	private function wrong_traces( string $tip, string $kind ): string {
		$is_wanted = 'must_be_there' === $kind;
		$has       = function ( string $commit, Config $row ) use ( $is_wanted ): bool {
			$content = $this->trees->workshop->git->show( $commit, $row->text( 'file' ) );
			return null !== $content && ( $is_wanted ? self::has_code( $content, $row->text( 'text' ) ) : str_contains( $content, $row->text( 'text' ) ) );
		};
		$found     = array();
		foreach ( $this->tool->extension->rows( $kind ) as $row ) {
			$place = "  {$row->text( 'file' )}" . ( '' === $row->text( 'text' ) ? '' : ": {$row->text( 'text' )}" ) . "\n    ";
			if ( $has( $tip, $row ) !== $is_wanted ) {
				$found[] = $place . $row->text( 'reason' );
			} elseif ( $has( $this->tool->extension->text( 'import_base' ), $row ) === $is_wanted ) {
				$found[] = "{$place}The import base " . ( $is_wanted ? 'has this already' : 'does not have this either' ) . ', so the row checks nothing. Correct it in config/extension.json.';
			}
		}
		return ! $found ? '' : 'These must be ' . ( $is_wanted ? 'in' : 'gone from' ) . " the extension at the import tip $tip:\n" . implode( "\n", $found )
			. "\nMerge the change that does this in the extension's repository, then set \"import_tip\" in config/extension.json to a commit that has it.";
	}

	/**
	 * Whether a PHP file has some code, however it is spaced.
	 *
	 * @param string $content The file.
	 * @param string $code    The code, without an opening tag.
	 */
	private static function has_code( string $content, string $code ): bool {
		$words = static fn( string $php ): string => "\0" . implode( "\0", array_map( static fn( \PhpToken $token ): string => $token->text, array_filter( \PhpToken::tokenize( $php ), static fn( \PhpToken $token ): bool => ! $token->isIgnorable() ) ) ) . "\0";
		return str_contains( $words( $content ), $words( "<?php $code" ) );
	}

	/**
	 * Classes whose new name nobody has approved. A name cannot change after a release.
	 *
	 * @param NameTable $names The name table.
	 */
	private static function names_to_approve( NameTable $names ): string {
		$waiting = $names->waiting;
		$more    = count( $waiting ) - 10;
		return ! $waiting ? '' : 'Names that wait for approval: ' . count( $waiting ) . '. Read each one, change it if needed, and write `"approved": true` into its row in data/name-table*.json. They are ' . implode( ', ', array_slice( $waiting, 0, 10 ) ) . ( $more > 0 ? " and $more more" : '' ) . '.';
	}

	/**
	 * What the rules find at the import tip: classes without a reviewed name, or code that they do
	 * not know.
	 *
	 * @param string $tip The import tip.
	 * @return list<string>
	 */
	private function found_by_the_rules( string $tip ): array {
		try {
			$stored = $this->trees->get( $tip, $this->tool->names() );
		} catch ( Stopped $e ) {
			return array( $e->getMessage() );
		}
		return array(
			! $stored->proposed ? '' : 'At the import tip, these classes have no row in the name table: ' . implode( ', ', array_keys( $stored->proposed ) ) . '. `import --dry-run` prints the rows that the rules propose. Review them and add them to data/name-table.json.',
		);
	}

	/**
	 * Whether a commit already has the change of a patch: the patch can be taken back from it.
	 *
	 * @param string $commit Extension commit.
	 * @param string $patch  The patch file.
	 */
	private function has_change( string $commit, string $patch ): bool {
		$workshop = $this->trees->workshop;
		$index    = array( 'GIT_INDEX_FILE' => "$workshop->folder/index-" . bin2hex( random_bytes( 6 ) ) );
		$workshop->git->run( array( 'read-tree', $commit ), '', $index );
		$has = 0 === $workshop->git->attempt( array( 'apply', '--cached', '--check', '--reverse', $patch ), array( 0, 1 ), '', $index )[0];
		unlink( $index['GIT_INDEX_FILE'] );
		return $has;
	}

	/**
	 * Rows of config/exceptions.json as list items.
	 *
	 * @param array<Config> $rows The rows.
	 */
	public static function lines( array $rows ): string {
		return implode( '', array_map( static fn( Config $row ): string => "  - `{$row->text( 'file' )}`: `{$row->text( 'line' )}` {$row->text( 'reason' )}\n", $rows ) );
	}
}
