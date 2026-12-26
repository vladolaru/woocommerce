<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Import;

use Automattic\WooCommerce\WooPaymentsPort\Files;
use Automattic\WooCommerce\WooPaymentsPort\Git\Git;
use Automattic\WooCommerce\WooPaymentsPort\Git\Objects;
use Automattic\WooCommerce\WooPaymentsPort\Stopped;
use Automattic\WooCommerce\WooPaymentsPort\Toolkit;

/**
 * A private bare repository, outside the core checkout, where the import is made and kept until it is whole.
 *
 * It borrows the objects of core and of the engineer's clone of the extension (git alternates), so it can read every commit of
 * both without copying any. Deleting the folder only costs the next run some time.
 * When an object is there already, git may give its file in the clone a new modification time. The content stays the same.
 */
final class Workshop {

	private const ALLOWED = array(
		'diff',
		'diff-tree',
		'fast-export',
		'fast-import',
		'grep',
		'init',
		'log',
		'ls-tree',
		'merge-tree',
		'rev-list',
		'rev-parse',
		'update-ref',
		...Objects::COMMANDS,
	);

	/**
	 * Git in the workshop. The engineer's own git settings are not read here.
	 *
	 * @var Git
	 */
	public readonly Git $git;

	/**
	 * Writes objects into the workshop.
	 *
	 * @var Objects
	 */
	public readonly Objects $objects;

	/**
	 * Where the workshop is: one for each checkout, in the user's cache folder.
	 *
	 * @var string
	 */
	public readonly string $folder;

	/**
	 * Opens the workshop, creating it on first use.
	 *
	 * @param Toolkit $tool The tool's parts.
	 */
	public function __construct( Toolkit $tool ) {
		$cache = (string) getenv( 'WOOPAYMENTS_PORT_WORKSHOP' );
		if ( '' === $cache ) {
			$home  = (string) getenv( 'XDG_CACHE_HOME' );
			$cache = ( '' !== $home ? $home : getenv( 'HOME' ) . '/.cache' ) . '/woopayments-port';
		}
		if ( ! str_starts_with( $cache, '/' ) ) {
			throw new Stopped( "The work folder of the import must be given as a full path, and WOOPAYMENTS_PORT_WORKSHOP or XDG_CACHE_HOME says $cache." );
		}
		$folder = $cache . '/' . substr( hash( 'sha256', $tool->core->folder ), 0, 12 );
		if ( ! is_dir( $folder ) && ! mkdir( $folder, 0777, true ) ) {
			throw new Stopped( "Cannot create the work folder $folder." );
		}
		$this->folder = $folder;
		$this->git    = new Git(
			$folder,
			self::ALLOWED,
			array(
				'GIT_DIR'             => $folder,
				'GIT_CONFIG_GLOBAL'   => '/dev/null',
				'GIT_CONFIG_NOSYSTEM' => '1',
			)
		);
		if ( ! is_file( "$folder/HEAD" ) ) {
			$this->git->run( array( 'init', '--quiet', '--bare' ) );
		}
		$this->objects = new Objects( $this->git );
		$objects_of    = static fn( Git $git ): string => $git->run( array( 'rev-parse', '--path-format=absolute', '--git-path', 'objects' ) );
		Files::write( "$folder/objects/info/alternates", $objects_of( $tool->core->git ) . $objects_of( $tool->clone_of_the_extension()->git ) );
	}
}
