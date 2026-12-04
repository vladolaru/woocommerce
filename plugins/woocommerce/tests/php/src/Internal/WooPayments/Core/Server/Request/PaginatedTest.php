<?php
/**
 * Class Paginated_Test
 *
 * @package WooCommerce\Payments\Tests
 */

namespace Automattic\WooCommerce\Tests\Internal\WooPayments\Core\Server\Request;

use Automattic\WooCommerce\Internal\WooPayments\Core\Server\Request\ListAuthorizations;
use Automattic\WooCommerce\Tests\Internal\WooPayments\WooPaymentsUnitTestCase;
use WP_REST_Request;

/**
 * REST pagination mapping for the authorization reports request.
 */
class PaginatedTest extends WooPaymentsUnitTestCase {

	public function test_create_from_rest_request() {
		$page      = 2;
		$page_size = 50;
		$direction = 'asc';
		$sort      = 'created';

		$rest_request = new WP_REST_Request( 'GET' );
		$rest_request->set_param( 'page', $page );
		$rest_request->set_param( 'pagesize', $page_size );
		$rest_request->set_param( 'sort', $sort );
		$rest_request->set_param( 'direction', $direction );

		$request = ListAuthorizations::from_rest_request( $rest_request );

		$params = $request->get_params();

		$this->assertIsArray( $params );
		$this->assertSame( 2, $params['page'] );
		$this->assertSame( 50, $params['pagesize'] );
		$this->assertSame( 'created', $params['sort'] );
		$this->assertSame( 'asc', $params['direction'] );
	}
}
