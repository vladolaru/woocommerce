<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

use Automattic\WooCommerce\WooPaymentsPort\Config;
use Automattic\WooCommerce\WooPaymentsPort\Names\NameProposer;
use Automattic\WooCommerce\WooPaymentsPort\Names\NameTable;
use Automattic\WooCommerce\WooPaymentsPort\Names\TestNameProposer;
use Automattic\WooCommerce\WooPaymentsPort\Scripts\ScriptParser;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use PhpParser\Error;
use PhpParser\ParserFactory;

/**
 * Turns the extension at one commit into its core form. The same input always gives the same output: the result depends
 * only on the tree, the name table and the config folder.
 */
final class Rewriter {

	/** The rules, in the order they run. Each one sees the original source, so the order only decides who comes first at one spot. */
	public const RULES = array(
		Rules\LeftOutClasses::class,
		Rules\TestAddresses::class, // Before Imports, because it can add an import, and that rule writes those.
		Rules\HookCallbacks::class,
		Rules\NamespaceLines::class,
		Rules\Imports::class,
		Rules\ClassDeclarations::class,
		Rules\TestClasses::class,
		Rules\ClassNames::class,
		Rules\DocCommentNames::class,
		Rules\NamesInStrings::class,
		Rules\PathLiterals::class,
		Rules\AssetPlaces::class,
		Rules\StylesheetAddresses::class,
		Rules\TextDomains::class,
		Rules\OldNameAliases::class,
		Rules\ClassFileIncludes::class,
	);

	/**
	 * Takes the settings.
	 *
	 * @param Config       $config    The config/rewriter.json file.
	 * @param Layout       $layout    The folders.
	 * @param string       $templates The templates folder.
	 * @param NameProposer $proposer  Names the classes that have no row in the table yet.
	 * @param ScriptParser $scripts   The parser for scripts.
	 */
	public function __construct( private readonly Config $config, private readonly Layout $layout, private readonly string $templates, private readonly NameProposer $proposer, private readonly ScriptParser $scripts ) {
	}

	/**
	 * Rewrites a parsed tree. It stops when the code has places that no rule covers.
	 *
	 * @param ExtensionTree $tree  The extension.
	 * @param NameTable     $table The reviewed names.
	 */
	public function rewrite( ExtensionTree $tree, NameTable $table ): Rewritten {
		$table->must_agree( $tree );
		$root      = $this->config->text( 'namespace' );
		$proposed  = $this->proposer->propose( $table->missing( $tree ), $table );
		$table     = $table->with( $proposed );
		$tests     = ( new TestNameProposer( $this->config->text( 'test_namespace' ) ) )->propose( $tree, $table );
		$table     = $table->with( $tests );
		$proposed += $tests;
		$old_names = new OldNamesFile( $this->config, $this->templates );
		$header    = new ExtensionHeaderFile( $this->config, $this->templates );
		$names     = new RenameMap( $tree, $table, $root, $this->config->texts( 'old_namespaces' ), $this->config->map( 'core_test_classes' ) );
		$folders   = array(
			$root                                   => $this->config->text( 'class_folder' ),
			$this->config->text( 'test_namespace' ) => $this->config->text( 'test_folder' ),
		);
		$placement = new Placement( $tree, $names, $this->layout, $folders, array( $old_names->path(), $header->path() ) );
		$context   = new Context( $tree, $names, $placement, $this->layout, $this->config );
		$missing   = new MissingNames( $context );
		$left      = array();
		$rules     = array_map( static fn( string $rule ): Rules\Rule => new $rule(), self::RULES );
		$kept      = array();
		$written   = array();
		$sources   = array();
		$edits     = array();
		foreach ( $tree->files as $path => $file ) {
			$place  = $placement->paths[ $path ];
			$source = $tree->sources[ $path ] ?? null;
			$found  = array();
			if ( $this->layout->is_removed( $path ) ) {
				$kept[ $place ] = $file;
				continue;
			}
			if ( $source ) {
				$file_names = new FileReferences( $source, $names, null !== $this->layout->class_folder( $path ), $tree->unclear );
				$found      = Edit::in_order( Edit::without_covered( array_merge( ...array_map( static fn( Rules\Rule $rule ): array => $rule->edits( $source, $file_names, $context ), $rules ) ) ) );
				$missing->note( $source, $file_names, $found );
				array_push( $left, ...NamesInHeredocs::in( $source, $names ), ...NamesInDocTags::in( $source, $names ), ...Rules\TestAddresses::left( $source, $context ), ...Rules\LeftOutClasses::left( $source, $found, $context ) );
			}
			if ( isset( $tree->other_code[ $path ] ) ) {
				$found = 1 === preg_match( ScriptFile::PATHS, $path )
					? Rules\TextDomains::in_script( new ScriptFile( $path, $tree->other_code[ $path ] ), $this->scripts, $tree->unclear )
					: Rules\StylesheetAddresses::in_stylesheet( $path, $tree->other_code[ $path ], $context );
			}
			if ( ! $found ) {
				$kept[ $place ] = $file;
				continue;
			}
			$edits[ $path ]    = $found;
			$written[ $place ] = array(
				'mode' => $file['mode'],
				'text' => Edit::apply( $source->code ?? $tree->other_code[ $path ], $found, $path ),
			);
			$sources[ $place ] = $path;
		}
		$tree->unclear->stop_if_any();
		$placement->stop_if_homeless();
		foreach ( array(
			$old_names->path() => $old_names->text( $names ),
			$header->path()    => $header->text( $tree->sources[ $this->config->text( 'main_file' ) ] ),
		) as $place => $text ) {
			$written[ $place ] = array(
				'mode' => '100644',
				'text' => $text,
			);
		}
		$this->require_valid_php( $written, $sources );
		$other = new OtherFiles( $context );
		return new Rewritten( $placement->paths, $kept, $written, $edits, array_column( array_merge( array_values( $tree->classes ), ...array_values( $tree->tests ) ), 'name' ), $proposed, array( ...$other->broken, ...$left ) );
	}

	/**
	 * Parses every PHP file the rules changed or generated. The edits are changes to text, so nothing else shows that together
	 * they still make PHP code.
	 *
	 * @param array<string, array{mode: string, text: string}> $written The files, keyed by core path.
	 * @param array<string, string>                            $sources Extension paths, keyed by core path.
	 */
	private function require_valid_php( array $written, array $sources ): void {
		$parser = ( new ParserFactory() )->createForNewestSupportedVersion();
		foreach ( array_filter( $written, static fn( string $place ): bool => str_ends_with( $place, '.php' ), ARRAY_FILTER_USE_KEY ) as $place => $file ) {
			try {
				$parser->parse( $file['text'] );
			} catch ( Error $e ) {
				throw new Stopped( 'The rules turn ' . ( $sources[ $place ] ?? 'a template' ) . " into code that is not valid PHP: {$e->getMessage()}. The tool has no rule for the way this file is written. Write it in the usual form in the extension, with the opening tag, the namespace and each statement on lines of their own." );
			}
		}
	}
}
