<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

/**
 * What names mean in one namespace block after the rewrite: its new namespace, its imports, and the classes it declares.
 */
final class FileScope {

	/**
	 * New full names imported by the statements already there, keyed by lowercase alias.
	 *
	 * @var array<string, string>
	 */
	public array $imports = array();

	/**
	 * New full names the rewrite has to import as well, keyed by lowercase alias.
	 *
	 * @var array<string, string>
	 */
	public array $added = array();

	/**
	 * New full names of the classes the block declares, keyed by lowercase short name.
	 *
	 * @var array<string, string>
	 */
	public array $declared = array();

	/**
	 * Imports that must keep their old short name as an alias, because the new one is taken: old name => alias.
	 *
	 * @var array<string, string>
	 */
	public array $aliases = array();

	/**
	 * Starts the scope.
	 *
	 * @param NamespaceBlock $block The block in the source.
	 * @param string         $space Its new namespace.
	 */
	public function __construct( public readonly NamespaceBlock $block, public readonly string $space ) {
	}

	/**
	 * Whether a name written in the rewritten block would mean the given class.
	 *
	 * @param string $text A name.
	 * @param string $new_name  Full new name.
	 */
	public function means( string $text, string $new_name ): bool {
		$meaning = PhpName::resolve( $text, $this->space, $this->imports + $this->added );
		return null !== $meaning && PhpName::same( $meaning, $new_name );
	}

	/**
	 * Imports a class unless its short name is taken or it needs no import.
	 *
	 * @param string $new_name Full new name.
	 */
	public function import( string $new_name ): void {
		$short = strtolower( PhpName::short( $new_name ) );
		$known = $this->imports[ $short ] ?? $this->added[ $short ] ?? $this->declared[ $short ] ?? $new_name;
		if ( PhpName::same( $known, $new_name ) && ! isset( $this->imports[ $short ] ) && ! PhpName::same( PhpName::space( $new_name ), $this->space ) ) {
			$this->added[ $short ] = $new_name;
		}
	}
}
