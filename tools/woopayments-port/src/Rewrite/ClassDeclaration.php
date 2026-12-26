<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

use PhpParser\Node\Identifier;
use PhpParser\Node\Stmt;

/**
 * A class, interface or trait the extension declares.
 */
final class ClassDeclaration {

	/**
	 * Holds the declaration.
	 *
	 * @param string         $name       Full name in the extension.
	 * @param string         $path       File that declares it.
	 * @param Stmt\ClassLike $node       The class node.
	 * @param Identifier     $identifier The node of its short name.
	 * @param Stmt           $statement  The top-level statement it is in: itself, or an `if` around it.
	 */
	public function __construct(
		public readonly string $name,
		public readonly string $path,
		public readonly Stmt\ClassLike $node,
		public readonly Identifier $identifier,
		public readonly Stmt $statement,
	) {
	}

	/**
	 * The PHP function that tells whether a class of this kind exists.
	 */
	public function exists_function(): string {
		return match ( true ) {
			$this->node instanceof Stmt\Interface_ => 'interface_exists',
			$this->node instanceof Stmt\Trait_     => 'trait_exists',
			default                                => 'class_exists',
		};
	}
}
