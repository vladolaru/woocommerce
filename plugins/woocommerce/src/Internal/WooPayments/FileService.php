<?php
/**
 * WC_Payments_File_Service class
 *
 * @package WooCommerce\Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments;

defined( 'ABSPATH' ) || exit;

/**
 * Class which handles files.
 */
class FileService {


	const FILE_PURPOSE_PUBLIC = [
		'business_logo',
		'business_icon',
	];

	const CACHE_KEY_PREFIX_PURPOSE = 'file_purpose_';
	const CACHE_PERIOD             = 86400;  // 24 h


	/**
	 * Check if a file purpose is public or needs permissions.
	 *
	 * @param string $purpose - file purpose.
	 *
	 * @return bool
	 */
	public function is_file_public( string $purpose ): bool {
		return in_array( $purpose, static::FILE_PURPOSE_PUBLIC, true );
	}

	/**
	 * Check if a file ID is the saved WooPay store logo, the only file logged-out shoppers may load.
	 *
	 * @param string $file_id - file ID.
	 *
	 * @return bool
	 */
	public function is_saved_store_logo( string $file_id ): bool {
		return '' !== $file_id && WooPayments::get_gateway()->get_option( 'platform_checkout_store_logo' ) === $file_id;
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WC_Payments_File_Service', false ) || \class_alias( FileService::class, 'WC_Payments_File_Service', false );
