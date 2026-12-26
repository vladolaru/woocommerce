<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Import;

use Automattic\WooCommerce\WooPaymentsPort\Git\Git;

/**
 * An extension commit as the import copies it: its message, and who made it when.
 */
final class SourceCommit {

	/**
	 * Holds the facts.
	 *
	 * @param string                $message Commit message, exactly as stored.
	 * @param array<string, string> $people  The GIT_AUTHOR_* and GIT_COMMITTER_* variables.
	 */
	private function __construct( public readonly string $message, public readonly array $people ) {
	}

	/**
	 * Reads a commit.
	 *
	 * @param Git    $git    A repository that has it.
	 * @param string $commit Full commit id.
	 */
	public static function read( Git $git, string $commit ): self {
		$fields = explode( "\0", trim( $git->run( array( 'log', '-1', '--date=raw', '--format=%an%x00%ae%x00%ad%x00%cn%x00%ce%x00%cd', $commit ) ) ) );
		return new self(
			explode( "\n\n", $git->run( array( 'cat-file', 'commit', $commit ) ), 2 )[1] ?? '',
			self::person( 'AUTHOR', $fields[0], $fields[1], $fields[2] ) + self::person( 'COMMITTER', $fields[3], $fields[4], $fields[5] )
		);
	}

	/**
	 * The variables that tell git who made a commit, and when.
	 *
	 * @param string $role  AUTHOR or COMMITTER.
	 * @param string $name  The name.
	 * @param string $email The address.
	 * @param string $date  The date, as git stores it.
	 * @return array<string, string>
	 */
	public static function person( string $role, string $name, string $email, string $date ): array {
		return array_combine( array( "GIT_{$role}_NAME", "GIT_{$role}_EMAIL", "GIT_{$role}_DATE" ), array( $name, $email, $date ) );
	}
}
