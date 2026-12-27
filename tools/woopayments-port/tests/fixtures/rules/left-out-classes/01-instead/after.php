<?php
class WC_Payments {
	/**
	 * Does nothing.
	 *
	 * @deprecated 11.5.0 There is no such list in WooCommerce.
	 *
	 * @param array $links The links.
	 * @return array The same links.
	 */
	public function add_link( $links ) {
		wc_deprecated_function( __METHOD__, '11.5.0' );

		return $links;
	}
}
