<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Git;

use Automattic\WooCommerce\WooPaymentsPort\Stopped;

/**
 * The engineer's core clone, which the tool sits in.
 */
final class Core {

	/**
	 * What the tool may run here. The first ones only read. The next ones write objects that nobody sees, see `Objects`; `merge-tree`
	 * and `merge-file` write their result as such an object too. `cherry-pick` is the only one that changes the checkout.
	 */
	private const ALLOWED = array(
		'diff',
		'diff-tree',
		'log',
		'ls-tree',
		'rev-parse',
		'status',
		...Objects::COMMANDS,
		'merge-tree',
		'merge-file',
		'cherry-pick',
	);

	/**
	 * Git in this clone.
	 *
	 * @var Git
	 */
	public readonly Git $git;

	/**
	 * Writes objects into this clone.
	 *
	 * @var Objects
	 */
	public readonly Objects $objects;

	/**
	 * Opens the clone.
	 *
	 * @param string $folder Its folder.
	 */
	public function __construct( public readonly string $folder ) {
		if ( ! file_exists( "$folder/.git" ) ) {
			throw new Stopped( "$folder is not a git checkout. The tool works on the core checkout it sits in, as tools/woopayments-port." );
		}
		$this->git     = new Git( $folder, self::ALLOWED );
		$this->objects = new Objects( $this->git );
	}

	/**
	 * The commit that is checked out.
	 */
	public function head(): string {
		return $this->git->id( 'HEAD' ) ?? throw new Stopped( "$this->folder has no commit checked out." );
	}

	/**
	 * Tracked files with changes that are not committed, in the words of `git status`.
	 *
	 * @return list<string>
	 */
	public function uncommitted(): array {
		return $this->git->items( array( 'status', '--porcelain', '--untracked-files=no' ) );
	}

	/**
	 * The commits that ported or imported an extension commit, read from the trailers in a commit's history.
	 *
	 * @param string $head Core commit to look back from.
	 * @return array<string, list<string>> Core commits keyed by extension commit.
	 */
	public function ported( string $head ): array {
		if ( 'true' === trim( $this->git->run( array( 'rev-parse', '--is-shallow-repository' ) ) ) ) {
			throw new Stopped( 'This checkout has only the newest part of core\'s history (git clone --depth), so earlier ports cannot be seen. Run: git fetch --unshallow' );
		}
		$ported = array();
		// Git only narrows the search down, by the name alone. What counts as a trailer is decided in one place.
		foreach ( $this->git->messages( '--regexp-ignore-case', '--grep=' . Trailers::COMMIT, $head ) as $core => $message ) {
			foreach ( Trailers::values( $message, Trailers::COMMIT ) as $source ) {
				$ported[ $source ][] = $core;
			}
		}
		return $ported;
	}
}
