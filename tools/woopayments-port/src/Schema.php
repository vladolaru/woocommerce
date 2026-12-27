<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort;

use Automattic\WooCommerce\WooPaymentsPort\Import\ImportForms;
use Automattic\WooCommerce\WooPaymentsPort\Names\NameTable;

/**
 * The form of each file in config/ and data/, and of the examples in tests/. A file with a missing key, a key that is not listed
 * here or a value of another kind stops the tool, so a slip of the pen cannot turn off a check that reads it.
 */
final class Schema {

	/** One line of the extension that a person has judged. */
	private const LINE = array(
		'file'   => 'text',
		'line'   => 'text',
		'reason' => 'text',
	);

	/** Such lines. `in_core` is there when the line is wrong in core. `ImportCheck` reads it. */
	private const LINES = array( '[]' => self::LINE + array( 'in_core?' => 'wrong|repair' ) );

	/** Lines of the extension that follow each other, and what core has instead of them. */
	private const LEFT_OUT = array(
		'[]' => array(
			'file'    => 'text',
			'lines'   => array( '[]' => 'text or nothing' ),
			'instead' => array( '[]' => 'text or nothing' ),
			'reason'  => 'text',
		),
	);

	/** A path with a reason. */
	private const PATH = array(
		'[]' => array(
			'path'   => 'text',
			'reason' => 'text',
		),
	);

	/**
	 * What each file holds. An array says which keys an object has, and `?` marks one that can be missing. `[]` is a list and
	 * `{}` an object with any keys, both of one kind of value. Several words with `|` are the only values. The marks are never a
	 * part of a key: `keys()` takes them off, and a file that has one in a key is wrong.
	 */
	private const FILES = array(
		'extension.json'            => array(
			...ImportForms::EXTENSION, // Import only.
			'repository'       => 'text',
			'url'              => 'text',
			'branch'           => 'text',
			'import_tip'       => 'id',
			'known_result'     => array(
				'commit' => 'id',
				'tree'   => 'id',
			),
			'released_in_core' => 'true or false',
		),
		'layout.json'               => array(
			...ImportForms::LAYOUT, // Import only.
			'keep_folders'             => array( '[]' => 'text' ),
			'keep_files'               => array( '[]' => 'text' ),
			'leave_out_names'          => array( '[]' => 'text' ),
			'built_folders'            => array( '[]' => 'text' ),
			'class_folders'            => array( '[]' => 'text' ),
			'about_test_class_folders' => 'text',
			'test_class_folders'       => array( '[]' => 'text' ),
			'keep_test_classes'        => self::PATH,
			'about_moves'              => 'text',
			'moves'                    => array(
				'[]' => array(
					'from' => 'text or nothing',
					'to'   => 'text',
				),
			),
			'about_removed_from_core'  => 'text',
			'removed_from_core'        => self::PATH,
			'about_made_by_core'       => 'text',
			'made_by_core'             => self::PATH,
		),
		'names.json'                => array(
			'folder_namespaces' => array(
				'[]' => array(
					'folder'    => 'text',
					'namespace' => 'text',
					'reason'    => 'text',
				),
			),
			'words'             => array( '{}' => 'text' ),
			'joined_words'      => array(
				'[]' => array(
					'words' => array( '[]' => 'text' ),
					'as'    => 'text',
				),
			),
		),
		'rewriter.json'             => array(
			'namespace'                   => 'text',
			'class_folder'                => 'text',
			'test_namespace'              => 'text',
			'test_folder'                 => 'text',
			'core_test_classes'           => array( '{}' => 'text' ),
			'core_test_properties'        => array( '[]' => 'text' ),
			'old_namespaces'              => array( '[]' => 'text' ),
			'main_file'                   => 'text',
			'core_templates'              => 'text',
			'core_version_file'           => 'text',
			'header_class'                => 'text',
			'header_values'               => array( '{}' => 'text' ),
			'about_declared_by_the_start' => 'text',
			'declared_by_the_start'       => array( '[]' => 'text' ),
			'root_path_constants'         => array( '[]' => 'text' ),
			'asset_class'                 => 'text',
			'about_asset_places'          => 'text',
			'asset_places'                => array( '{}' => 'text' ),
			'asset_arguments'             => array( '{}' => 'text' ),
			'old_names_class'             => 'text',
			'old_names_runtime_constant'  => 'text',
		),
		'exceptions.json'           => array(
			'code_in_class_files'  => self::LINES,
			'includes'             => self::LINES,
			'paths'                => self::LINES,
			'class_names'          => self::LINES,
			'plain_texts'          => self::LINES,
			'hook_callbacks'       => self::LINES,
			'missing_names'        => self::LINES,
			'left_out_classes'     => self::LEFT_OUT,
			'text_domains'         => self::LINES,
			'test_code'            => self::LINES,
			'removable_conditions' => array(
				'[]' => array(
					'condition' => 'text',
					'reason'    => 'text',
				),
			),
			'leftover_comments'    => array( '[]' => self::LINE ), // These are gone in core.
		),
		'name-table'                => array(
			'root'    => 'text',
			'source'  => 'text or nothing',
			'classes' => array(
				'{}' => array(
					'name?'     => 'text', // A class that core leaves out has none.
					'file'      => 'text',
					'how'       => 'rules|by hand|' . NameTable::LEFT_OUT,
					'why?'      => 'text',
					'approved?' => 'true',
				),
			),
		),
		'reference-exceptions.json' => array(
			'[]' => array(
				'commit'      => 'text',
				'text'        => 'text',
				'replacement' => 'text',
				'reason'      => 'text',
			),
		),
		'case.json'                 => array(
			'path'              => 'text',
			'shows'             => 'text',
			'names?'            => array( '{}' => 'text' ),
			'left_out_classes?' => self::LEFT_OUT,
		),
	);

	/**
	 * Stops unless a file has its form. The message lists everything that is wrong with it.
	 *
	 * @param string       $file Name of the file, without folders. All name tables have one form.
	 * @param array<mixed> $data What it holds.
	 */
	public static function check( string $file, array $data ): void {
		$form  = self::FILES[ NameTable::is_part( $file ) ? 'name-table' : $file ] ?? throw new Stopped( "$file: the tool does not know a file with this name." );
		$wrong = self::problems( $form, $data, '' );
		if ( $wrong ) {
			throw new Stopped( "$file does not have the form that the tool knows, so a check could miss something. Correct it:\n  " . implode( "\n  ", $wrong ) );
		}
	}

	/**
	 * What is wrong with a value.
	 *
	 * @param string|array<mixed> $form  What it must be, as in FILES.
	 * @param mixed               $value The value.
	 * @param string              $place Where it is, for the message.
	 * @return list<string>
	 */
	private static function problems( string|array $form, mixed $value, string $place ): array {
		$at = '' === $place ? 'the file' : $place;
		if ( is_string( $form ) ) {
			$is_right = match ( $form ) {
				'text'            => is_string( $value ) && '' !== trim( $value ),
				'text or nothing' => is_string( $value ),
				'true or false'   => is_bool( $value ),
				'true'            => true === $value,
				'number'          => is_int( $value ),
				'id'              => is_string( $value ) && 1 === preg_match( '/^[0-9a-f]{40}$/D', $value ),
				default           => in_array( $value, explode( '|', $form ), true ),
			};
			return $is_right ? array() : array( "$at is " . json_encode( $value, JSON_UNESCAPED_SLASHES ) . ', and must be ' . ( 'id' === $form ? 'a full commit or tree id' : str_replace( '|', ' or ', $form ) ) . '.' );
		}
		if ( ! is_array( $value ) || ( isset( $form['[]'] ) && ! array_is_list( $value ) ) ) {
			return array( "$at must be " . ( isset( $form['[]'] ) ? 'a list.' : 'an object.' ) );
		}
		$wrong = array();
		$each  = $form['[]'] ?? $form['{}'] ?? null;
		$known = null === $each ? self::keys( $form ) : array();
		foreach ( $value as $key => $item ) {
			$inner = $each ?? $known[ $key ]['form'] ?? null;
			$here  = ltrim( isset( $form['[]'] ) ? "$place row " . ( (int) $key + 1 ) : "$place \"$key\"" );
			array_push( $wrong, ...( is_string( $inner ) || is_array( $inner ) ? self::problems( $inner, $item, $here ) : array( "$here: there is no such key here. Is it a typing error?" ) ) );
		}
		foreach ( $known as $key => $about ) {
			if ( $about['is_needed'] && ! array_key_exists( $key, $value ) ) {
				$wrong[] = ltrim( "$place \"$key\" is missing." );
			}
		}
		return $wrong;
	}

	/**
	 * The keys that an object has, without the mark for those that can be missing.
	 *
	 * @param array<mixed> $form The object's form.
	 * @return array<string, array{form: mixed, is_needed: bool}>
	 */
	private static function keys( array $form ): array {
		$keys = array();
		foreach ( $form as $key => $inner ) {
			$keys[ rtrim( (string) $key, '?' ) ] = array(
				'form'      => $inner,
				'is_needed' => ! str_ends_with( (string) $key, '?' ),
			);
		}
		return $keys;
	}
}
