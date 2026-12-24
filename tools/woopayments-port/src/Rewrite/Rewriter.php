<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

use Automattic\WooCommerce\WooPaymentsPort\Config;
use Automattic\WooCommerce\WooPaymentsPort\Names\NameProposer;
use Automattic\WooCommerce\WooPaymentsPort\Names\NameTable;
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
		Rules\HookCallbacks::class,
		Rules\NamespaceLines::class,
		Rules\Imports::class,
		Rules\ClassDeclarations::class,
		Rules\ClassNames::class,
		Rules\DocCommentNames::class,
		Rules\NamesInStrings::class,
		Rules\PathLiterals::class,
		Rules\OldNameAliases::class,
		Rules\OldNameLoader::class,
		Rules\ClassFileIncludes::class,
	);

	/**
	 * Takes the settings.
	 *
	 * @param Config       $config    The config/rewriter.json file.
	 * @param Layout       $layout    The folders.
	 * @param string       $templates The templates folder.
	 * @param NameProposer $proposer  Names the classes that have no row in the table yet.
	 */
	public function __construct( private readonly Config $config, private readonly Layout $layout, private readonly string $templates, private readonly NameProposer $proposer ) {
	}

	/**
	 * Rewrites a parsed tree. It stops when the code has places that no rule covers.
	 *
	 * @param ExtensionTree $tree  The extension.
	 * @param NameTable     $table The reviewed names.
	 */
	public function rewrite( ExtensionTree $tree, NameTable $table ): Rewritten {
		$root      = $this->config->text( 'namespace' );
		$proposed  = $this->proposer->propose( $table->missing( $tree ), $table );
		$table     = $table->with( $proposed );
		$generated = new GeneratedFiles( $this->config, $this->templates );
		$names     = new RenameMap( $tree, $table, $root, $this->config->texts( 'old_namespaces' ) );
		$placement = new Placement( $tree, $names, $this->layout, $root, $this->config->text( 'class_folder' ), $generated->paths() );
		$context   = new Context( $tree, $names, $placement, $this->layout, $this->config );
		$removed   = new RemovedCode( $context );
		$uses      = array();
		$heredocs  = array();
		$rules     = array_map( static fn( string $rule ): Rules\Rule => new $rule(), self::RULES );
		$kept      = array();
		$written   = array();
		$sources   = array();
		$edits     = array();
		foreach ( $tree->files as $path => $file ) {
			$place  = $placement->paths[ $path ];
			$source = $tree->sources[ $path ] ?? null;
			$found  = array();
			if ( $source ) {
				$file_names = new FileReferences( $source, $names, null !== $this->layout->class_folder( $path ), $tree->unclear );
				$found      = Edit::without_deleted( array_merge( ...array_map( static fn( Rules\Rule $rule ): array => $rule->edits( $source, $file_names, $context ), $rules ) ) );
				$found      = Edit::in_order( $found );
				if ( ! $this->layout->is_removed( $path ) ) {
					array_push( $uses, ...$removed->uses( $source, $file_names, $found ) );
					array_push( $heredocs, ...NamesInHeredocs::in( $source, $names ) );
				}
			}
			if ( ! $source || ! $found ) {
				$kept[ $place ] = $file;
				continue;
			}
			$edits[ $path ]    = $found;
			$written[ $place ] = array(
				'mode' => $file['mode'],
				'text' => Edit::apply( $source->code, $found, $path ),
			);
			$sources[ $place ] = $path;
		}
		$tree->unclear->stop_if_any();
		foreach ( $generated->contents( $names ) as $place => $text ) {
			$written[ $place ] = array(
				'mode' => '100644',
				'text' => $text,
			);
		}
		$this->require_valid_php( $written, $sources );
		$other = new OtherFiles( $context );
		return new Rewritten( $placement->paths, $kept, $written, $edits, $proposed, array( ...$uses, ...$other->uses_removed ), array( ...$other->broken, ...$heredocs ) );
	}

	/**
	 * Parses every file the rules changed or generated. The edits are changes to text, so nothing else shows that together
	 * they still make PHP code.
	 *
	 * @param array<string, array{mode: string, text: string}> $written The files, keyed by core path.
	 * @param array<string, string>                            $sources Extension paths, keyed by core path.
	 */
	private function require_valid_php( array $written, array $sources ): void {
		$parser = ( new ParserFactory() )->createForNewestSupportedVersion();
		foreach ( $written as $place => $file ) {
			try {
				$parser->parse( $file['text'] );
			} catch ( Error $e ) {
				throw new Stopped( 'The rules turn ' . ( $sources[ $place ] ?? 'a template' ) . " into code that is not valid PHP: {$e->getMessage()}. The tool has no rule for the way this file is written. Write it in the usual form in the extension, with the opening tag, the namespace and each statement on lines of their own." );
			}
		}
	}
}
