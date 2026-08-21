<?php
/**
 * Class file for WCPay\Core\Server\Request\Get_Account_Capital_Link.
 *
 * @package WooCommerce Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request;

use Automattic\WooCommerce\Internal\WooPayments\Core\Exceptions\Server\Request\InvalidRequestParameterException;
use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request;
use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;

/**
 * Request class for getting a one-time capital link.
 * Expected response is an account link object with create, expires_at, and url fields.
 */
class GetAccountCapitalLink extends Request {
	const REQUIRED_PARAMS = [
		'type',
		'return_url',
		'refresh_url',
	];

	/**
	 * Specifies the WordPress hook name that will be triggered upon calling the send() method.
	 *
	 * @var string
	 */
	protected $hook = 'wcpay_get_account_capital_link';

	/**
	 * Returns the request's API.
	 *
	 * @return string
	 */
	public function get_api(): string {
		return ApiClient::ACCOUNTS_API . '/capital_links';
	}

	/**
	 * Returns the request's HTTP method.
	 */
	public function get_method(): string {
		return 'POST';
	}

	/**
	 * If true, the request will be signed with the user token rather than blog token.
	 *
	 * @return bool
	 */
	public function should_use_user_token(): bool {
		return true;
	}

	/**
	 * Sets the type of capital link.
	 *
	 * @param  string $type The type of link to be requested.
	 *
	 * @return void
	 */
	public function set_type( string $type ) {
		$this->set_param( 'type', $type );
	}

	/**
	 * Sets the redirect URL.
	 *
	 * @param  string $return_url URL to navigate back to from the dashboard.
	 *
	 * @return void
	 * @throws InvalidRequestParameterException
	 */
	public function set_return_url( string $return_url ) {
		$this->validate_redirect_url( $return_url );
		$this->set_param( 'return_url', $return_url );
	}

	/**
	 * Sets the refresh URL.
	 *
	 * @param  string $refresh_url URL to navigate to if the link expired, has been previously-visited, or is otherwise invalid.
	 *
	 * @return void
	 * @throws InvalidRequestParameterException
	 */
	public function set_refresh_url( string $refresh_url ) {
		$this->validate_redirect_url( $refresh_url );
		$this->set_param( 'refresh_url', $refresh_url );
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Core\\Server\\Request\\Get_Account_Capital_Link', false ) || \class_alias( GetAccountCapitalLink::class, 'WCPay\\Core\\Server\\Request\\Get_Account_Capital_Link', false );
