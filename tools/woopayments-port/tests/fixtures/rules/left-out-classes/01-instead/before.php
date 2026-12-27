<?php
class WC_Payments {
	/**
	 * Adds a link to the list.
	 *
	 * @deprecated 11.5.0 Use WC_Payments_Retired::add_link() instead.
	 *
	 * @param array $links The links.
	 * @return array The links, with ours first.
	 */
	public function add_link( $links ) {
		wc_deprecated_function( __METHOD__, '11.5.0', 'WC_Payments_Retired::add_link' );

		return ( new WC_Payments_Retired() )->add_link( $links );
	}
}
