<?php
/**
 * Class file for WCPay\Core\Server\Request\List_Authorizations.
 *
 * @package WooCommerce Payments
 */

namespace Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request;

use Automattic\WooCommerce\Internal\WooPayments\PaymentApi\ApiClient;

/**
 * Request class for listing authorizations.
 */
class ListAuthorizations extends Paginated {

	/**
	 * Specifies the WordPress hook name that will be triggered upon calling the send() method.
	 *
	 * @var string
	 */
	protected $hook = 'wcpay_list_authorizations_request';

	/**
	 * Returns the request's API.
	 *
	 * @return string
	 */
	public function get_api(): string {
		return ApiClient::AUTHORIZATIONS_API;
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WCPay\\Core\\Server\\Request\\List_Authorizations', false ) || \class_alias( ListAuthorizations::class, 'WCPay\\Core\\Server\\Request\\List_Authorizations', false );
