<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Rewrite;

use Automattic\WooCommerce\WooPaymentsPort\Config;

/**
 * Answers questions about extension paths from config/layout.json: what comes into core, and under which folder.
 */
final class Layout {

	/**
	 * Folders at the top of the extension that come into core.
	 *
	 * @var list<string>
	 */
	private readonly array $keep_folders;

	/**
	 * Files at the top of the extension that come into core.
	 *
	 * @var list<string>
	 */
	private readonly array $keep_files;

	/**
	 * File names that stay out wherever they are.
	 *
	 * @var list<string>
	 */
	private readonly array $leave_out_names;

	/**
	 * Folders whose PHP files are product code.
	 *
	 * @var list<string>
	 */
	private readonly array $class_folders;

	/**
	 * Path beginnings and their place in core, most specific first.
	 *
	 * @var array<string, string>
	 */
	private readonly array $moves;

	/**
	 * Paths the built-in has removed; a path that ends in a slash is a folder.
	 *
	 * @var list<string>
	 */
	private readonly array $removed;

	/**
	 * Why each of them is removed, keyed by path.
	 *
	 * @var array<string, string>
	 */
	public readonly array $reasons;

	/**
	 * Folders that a build makes. They are not in the extension's repository, so a path into one cannot be checked.
	 *
	 * @var list<string>
	 */
	private readonly array $built_folders;

	/**
	 * Reads the layout.
	 *
	 * @param Config $config The config/layout.json file.
	 */
	public function __construct( Config $config ) {
		$this->keep_folders    = $config->texts( 'keep_folders' );
		$this->keep_files      = $config->texts( 'keep_files' );
		$this->leave_out_names = $config->texts( 'leave_out_names' );
		$this->class_folders   = $config->texts( 'class_folders' );
		$this->built_folders   = $config->texts( 'built_folders' );
		$moves                 = array();
		foreach ( $config->rows( 'moves' ) as $row ) {
			$moves[ $row->text( 'from' ) ] = $row->text( 'to' );
		}
		$this->moves   = $moves;
		$this->reasons = array_column( array_map( static fn( Config $row ): array => array( $row->text( 'path' ), $row->text( 'reason' ) ), $config->rows( 'removed_from_core' ) ), 1, 0 );
		$this->removed = array_keys( $this->reasons );
	}

	/**
	 * Whether a path stays out of core: repository plumbing, and dependency manifests at any depth.
	 *
	 * @param string $path Extension path.
	 */
	public function is_left_out( string $path ): bool {
		$parts = explode( '/', $path );
		if ( 1 === count( $parts ) ) {
			return ! in_array( $path, $this->keep_files, true );
		}
		return ! in_array( $parts[0], $this->keep_folders, true ) || $this->is_manifest( $path );
	}

	/**
	 * Whether a path is a dependency manifest or lock file.
	 *
	 * @param string $path Extension path.
	 */
	public function is_manifest( string $path ): bool {
		return in_array( basename( $path ), $this->leave_out_names, true );
	}

	/**
	 * Whether a path is on the list of files that core does not carry on purpose. They come in with the history and go again.
	 *
	 * @param string $path Extension path.
	 */
	public function is_removed( string $path ): bool {
		foreach ( $this->removed as $removed ) {
			if ( $path === $removed || ( str_ends_with( $removed, '/' ) && str_starts_with( $path, $removed ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a path is in a folder that a build makes.
	 *
	 * @param string $path Extension path.
	 */
	public function is_built( string $path ): bool {
		return in_array( explode( '/', $path )[0] . '/', $this->built_folders, true );
	}

	/**
	 * The product folder a PHP file is in, or null for tests, templates and anything that is not PHP.
	 *
	 * @param string $path Extension path.
	 */
	public function class_folder( string $path ): ?string {
		foreach ( $this->class_folders as $folder ) {
			if ( str_starts_with( $path, $folder ) && str_ends_with( $path, '.php' ) ) {
				return $folder;
			}
		}
		return null;
	}

	/**
	 * The place in core of a file that is not a class file: its folder changes, the rest of its path stays.
	 *
	 * @param string $path Extension path.
	 */
	public function moved( string $path ): string {
		foreach ( $this->moves as $from => $to ) {
			if ( '' === $from || str_starts_with( $path, $from ) ) {
				return $to . substr( $path, strlen( $from ) );
			}
		}
		return $path;
	}
}
