<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Import;

use Automattic\WooCommerce\WooPaymentsPort\Config;
use Automattic\WooCommerce\WooPaymentsPort\Git\Git;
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
	 * Git in the clone of the extension, for reading.
	 *
	 * @var Git
	 */
	private readonly Git $git;

	/**
	 * What missing_rows() found.
	 *
	 * @var string|null
	 */
	private ?string $missing = null;

	/**
	 * Takes the tool's parts.
	 *
	 * @param Toolkit $tool The tool's parts.
	 */
	public function __construct( private readonly Toolkit $tool ) {
		$this->git = $tool->clone_of_the_extension()->git;
	}

	/**
	 * Everything that stops the import, each with what to do about it. Nothing when it can run.
	 *
	 * @param NameTable $names The name table at the commit that the import goes on top of.
	 */
	public function problems( NameTable $names ): string {
		$tip = $this->tool->clone_of_the_extension()->commit( $this->tool->extension->text( 'import_tip' ) );
		return implode( "\n\n", array_filter( array( $this->unmerged( $tip ), $this->open_places(), $this->missing_changes( $tip ), $this->wrong_traces( $tip, 'must_be_there' ), $this->wrong_traces( $tip, 'must_be_gone' ), self::names_to_approve( $names ), $this->wrong_in_a_store( $tip ), $this->unsafe_message( $tip ), $this->missing_rows() ) ) );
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
		$rows = array_merge( ...array_map( $this->tool->exceptions->rows( ... ), array_keys( UnclearCode::LISTS ) ) );
		return $this->still_there( $tip, array_filter( $rows, self::is_marked( ... ) ) );
	}

	/**
	 * The lines whose names core does not have and that a person accepted, if the extension still has them. The ones that
	 * known_to_be_wrong() finds are not among them.
	 *
	 * @param string $tip The import tip.
	 * @return list<Config> The rows.
	 */
	public function accepted_names( string $tip ): array {
		return $this->still_there( $tip, array_filter( $this->tool->exceptions->rows( 'missing_names' ), static fn( Config $row ): bool => ! self::is_marked( $row ) ) );
	}

	/**
	 * Whether a person has marked a row's line as wrong in core.
	 *
	 * @param Config $row A row of config/exceptions.json.
	 */
	private static function is_marked( Config $row ): bool {
		return $row->is( 'in_core', 'wrong' ) || $row->is( 'in_core', 'repair' );
	}

	/**
	 * The rows whose lines the extension has. Some are only for older commits.
	 *
	 * @param string        $tip  The import tip.
	 * @param array<Config> $rows Rows of config/exceptions.json.
	 * @return list<Config>
	 */
	private function still_there( string $tip, array $rows ): array {
		return array_values( array_filter( $rows, fn( Config $row ): bool => Line::is_in( (string) $this->git->show( $tip, $row->text( 'file' ) ), $row->text( 'line' ) ) ) );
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
	 * The first commit message that would still leave a mark on GitHub.
	 *
	 * @param string $tip The import tip.
	 */
	private function unsafe_message( string $tip ): string {
		$references = $this->tool->references();
		foreach ( $this->git->messages( $tip ) as $commit => $message ) {
			try {
				$references->rewrite( $message, $commit );
			} catch ( Stopped $e ) {
				return $e->getMessage();
			}
		}
		return '';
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
			$content = $this->git->show( $commit, $row->text( 'file' ) );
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
	 * The rows that config/ and data/ lack for the extension at the import tip: for code that no rule covers, or for classes
	 * without a name. No import can be made without them, not even one for practice.
	 */
	public function missing_rows(): string {
		return $this->missing ??= $this->look_for_missing_rows();
	}

	/**
	 * Converts the import tip, writes nothing, and says what stops that.
	 */
	private function look_for_missing_rows(): string {
		try {
			$proposed = $this->tool->converter()->rewrite( $this->tool->clone_of_the_extension()->commit( $this->tool->extension->text( 'import_tip' ) ), $this->tool->names() )->proposed;
		} catch ( Stopped $e ) {
			return $e->getMessage();
		}
		return ! $proposed ? '' : 'At the import tip, these classes have no row in the name table: ' . implode( ', ', array_keys( $proposed ) ) . '. ' . self::proposed( $this->tool, $proposed );
	}

	/**
	 * The rows that the rules propose, each in the form of the file that it belongs in.
	 *
	 * @param Toolkit                                                       $tool The tool's parts.
	 * @param array<string, array{name: string, file: string, how: string}> $rows The rows, keyed by old name.
	 */
	public static function proposed( Toolkit $tool, array $rows ): string {
		$tests = '\\' . $tool->settings->text( 'test_namespace' ) . '\\';
		$text  = 'The rules propose the rows below. Review them, add them to the files and commit those.';
		foreach ( array(
			'data/name-table.json'       => false,
			'data/name-table-tests.json' => true,
		) as $file => $is_for_tests ) {
			$here  = array_filter( $rows, static fn( array $row ): bool => str_starts_with( $row['name'], $tests ) === $is_for_tests );
			$text .= ! $here ? '' : "\n\nFor $file:\n" . rtrim( NameTable::file( $tool->settings->text( 'namespace' ), 'proposed', $here ) );
		}
		return $text;
	}

	/**
	 * Whether a commit already has the change of a patch: the patch can be taken back from it. Git needs an index for that, and
	 * gets one outside the clone.
	 *
	 * @param string $commit Extension commit.
	 * @param string $patch  The patch file.
	 */
	private function has_change( string $commit, string $patch ): bool {
		$index = sys_get_temp_dir() . '/woopayments-port-' . bin2hex( random_bytes( 6 ) );
		$git   = new Git(
			$this->git->directory,
			array( 'read-tree', 'apply' ),
			array(
				'GIT_INDEX_FILE'      => $index,
				'GIT_CONFIG_GLOBAL'   => '/dev/null',
				'GIT_CONFIG_NOSYSTEM' => '1',
			)
		);
		try {
			$git->run( array( 'read-tree', $commit ) );
			return 0 === $git->attempt( array( 'apply', '--cached', '--check', '--reverse', $patch ), array( 0, 1 ) )[0];
		} finally {
			is_file( $index ) && unlink( $index );
		}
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
