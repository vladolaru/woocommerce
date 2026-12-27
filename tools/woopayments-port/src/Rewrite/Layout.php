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
	 * Folders and files of tests whose classes get a new name, and the files in them that keep theirs.
	 *
	 * @var array{list<string>, list<string>}
	 */
	private readonly array $test_classes;

	/**
	 * Path beginnings and their place in core. The first one that fits a path counts.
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
	 * Files that core's build makes itself.
	 *
	 * @var list<string>
	 */
	private readonly array $made_by_core;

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
		$this->test_classes    = array( $config->texts( 'test_class_folders' ), array_map( static fn( Config $row ): string => $row->text( 'path' ), $config->rows( 'keep_test_classes' ) ) );
		$moves                 = array();
		foreach ( $config->rows( 'moves' ) as $row ) {
			$moves[ $row->text( 'from' ) ] = $row->text( 'to' );
		}
		$this->moves        = $moves;
		$this->removed      = array_map( static fn( Config $row ): string => $row->text( 'path' ), $config->rows( 'removed_from_core' ) );
		$this->made_by_core = array_map( static fn( Config $row ): string => $row->text( 'path' ), $config->rows( 'made_by_core' ) );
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
		if ( $this->is_made_by_core( $path ) ) {
			return true;
		}
		foreach ( $this->removed as $removed ) {
			if ( $path === $removed || ( str_ends_with( $removed, '/' ) && str_starts_with( $path, $removed ) ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether core's build makes this file itself, so core does not carry the extension's.
	 *
	 * @param string $path Extension path.
	 */
	public function is_made_by_core( string $path ): bool {
		return in_array( $path, $this->made_by_core, true );
	}

	/**
	 * Whether no row says where a file goes in core. The history keeps such a file in a folder that core does not have at the end.
	 *
	 * @param string $path Extension path.
	 */
	public function has_no_place( string $path ): bool {
		return ! array_filter( array_keys( $this->moves ), static fn( string $from ): bool => '' !== $from && str_starts_with( $path, $from ) );
	}

	/**
	 * Whether core carries a file. A change that touches no such file brings nothing to core: `port` refuses it and `list` does
	 * not wait for it. Any other change is ported, also when nothing is left of it.
	 *
	 * @param string $path Extension path.
	 */
	public function is_carried( string $path ): bool {
		return ! $this->is_left_out( $path ) && ! $this->is_removed( $path );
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
	 * Whether a path is one of the extension's tests, or something they use.
	 *
	 * @param string $path Extension path.
	 */
	public function is_test( string $path ): bool {
		return str_starts_with( $path, 'tests/' );
	}

	/**
	 * Whether the classes of a PHP file are test code that gets a new name and place.
	 *
	 * @param string $path Extension path.
	 */
	public function has_test_classes( string $path ): bool {
		return ! in_array( $path, $this->test_classes[1], true ) && str_ends_with( $path, '.php' )
			&& array() !== array_filter( $this->test_classes[0], static fn( string $folder ): bool => str_starts_with( $path, $folder ) );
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
