<?php
/**
 * The account.
 *
 * @class WC_Payments_Account
 */
class WC_Payments_Account {
	/**
	 * Fires in an email.
	 *
	 * @hooked WC_Payments_Account::country() Shows what WC_Payments_Account knows.
	 * @hooked WC_Emails::email_header() Shows the header.
	 */
	public function show() {}
}
