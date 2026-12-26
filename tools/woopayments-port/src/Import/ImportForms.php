<?php
declare( strict_types=1 );

namespace Automattic\WooCommerce\WooPaymentsPort\Import;

/**
 * The form of what only the import reads in config/. `Schema` says how to read it.
 */
final class ImportForms {

	/** Something the extension must have, or must not have any more. */
	private const TRACE = array(
		'file'   => 'text',
		'text'   => 'text',
		'reason' => 'text',
	);

	/** In config/extension.json. A row of `must_be_gone` without a text means the whole file. */
	public const EXTENSION = array(
		'import_base'   => 'id',
		'prerequisites' => array( '[]' => 'text' ),
		'must_be_there' => array( '[]' => self::TRACE ),
		'must_be_gone'  => array(
			'[]' => array(
				...self::TRACE,
				'text' => 'text or nothing',
			),
		),
	);

	/** In config/layout.json: the places that are not settled. */
	public const LAYOUT = array(
		'about_open' => 'text',
		'open'       => array(
			'[]' => array(
				'what'       => 'text',
				'state'      => 'text',
				'settled_by' => 'text',
			),
		),
	);
}
