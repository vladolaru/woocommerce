<?php
/**
 * The account.
 *
 * @class Account
 */
class WC_Payments_Account {
	/**
	 * Fires in an email.
	 *
	 * @hooked Account::country() Shows what WC_Payments_Account knows.
	 * @hooked WC_Emails::email_header() Shows the header.
	 */
	public function show() {}
}
