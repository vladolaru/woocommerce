<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

use PhpParser\Node\Stmt;

/**
 * The part of a file under one `namespace` line, or the whole file when it has none.
 */
final class NamespaceBlock {

	/**
	 * Imported full names, by kind (Use_::TYPE_*) and lowercase alias.
	 *
	 * @var array<int, array<string, string>>
	 */
	public readonly array $imports;

	/**
	 * The `use` statements.
	 *
	 * @var list<Stmt\Use_|Stmt\GroupUse>
	 */
	public readonly array $uses;

	/**
	 * Reads the block's imports.
	 *
	 * @param string               $name       The namespace, or nothing.
	 * @param Stmt\Namespace_|null $node       The namespace statement, if there is one.
	 * @param array<Stmt>          $statements The statements in the block.
	 * @param int                  $start      First byte of the block.
	 * @param int                  $end        Last byte of the block.
	 */
	public function __construct(
		public readonly string $name,
		public readonly ?Stmt\Namespace_ $node,
		public readonly array $statements,
		public readonly int $start,
		public readonly int $end,
	) {
		$uses    = array();
		$imports = array(
			Stmt\Use_::TYPE_NORMAL   => array(),
			Stmt\Use_::TYPE_FUNCTION => array(),
			Stmt\Use_::TYPE_CONSTANT => array(),
		);
		foreach ( $statements as $statement ) {
			if ( ! $statement instanceof Stmt\Use_ && ! $statement instanceof Stmt\GroupUse ) {
				continue;
			}
			$uses[] = $statement;
			$prefix = $statement instanceof Stmt\GroupUse ? $statement->prefix->toString() : '';
			foreach ( $statement->uses as $item ) {
				$kind = Stmt\Use_::TYPE_UNKNOWN === $statement->type ? $item->type : $statement->type;

				$imports[ $kind ][ $item->getAlias()->toLowerString() ] = PhpName::join( $prefix, $item->name->toString() );
			}
		}
		$this->uses    = $uses;
		$this->imports = $imports;
	}

	/**
	 * The full name that a class name written in this block means, or null for self, static and parent.
	 *
	 * @param string $text The name as written.
	 */
	public function class_name( string $text ): ?string {
		return PhpName::resolve( $text, $this->name, $this->imports[ Stmt\Use_::TYPE_NORMAL ] );
	}

	/**
	 * The full names that a function or constant written in this block can mean. PHP looks for a short name in the
	 * namespace first, and then outside all namespaces.
	 *
	 * @param string $text        The name as written.
	 * @param bool   $is_function Whether it is a function.
	 * @return list<string>
	 */
	public function function_or_constant( string $text, bool $is_function ): array {
		if ( str_contains( $text, '\\' ) ) {
			return array( (string) $this->class_name( $text ) );
		}
		$imports = array_change_key_case( $this->imports[ $is_function ? Stmt\Use_::TYPE_FUNCTION : Stmt\Use_::TYPE_CONSTANT ] );
		return isset( $imports[ strtolower( $text ) ] ) ? array( $imports[ strtolower( $text ) ] ) : array_values( array_unique( array( PhpName::join( $this->name, $text ), $text ) ) );
	}
}
