<?php
/**
 * Class WC_REST_Payments_Timeline_Controller
 *
 * @package WooCommerce\Payments\Admin
 */

namespace Automattic\WooCommerce\Internal\WooPayments\RestApi;

use WP_REST_Request;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * REST controller for the timeline, which includes all events related to an intention.
 */
class TimelineRestController extends BaseRestController {
	/**
	 * Endpoint path.
	 *
	 * @var string
	 */
	protected $rest_base = 'payments/timeline';

	/**
	 * Configure REST API routes.
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/' . $this->rest_base . '/(?P<intention_id>\w+)',
			[
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => [ $this, 'get_timeline' ],
				'permission_callback' => [ $this, 'check_permission' ],
			]
		);
	}

	/**
	 * Retrieve timeline to respond with via API.
	 *
	 * @see \Automattic\WooCommerce\Internal\WooPayments\Abilities\Domain\GetTimeline
	 *
	 * @param WP_REST_Request $request Full data about the request.
	 */
	public function get_timeline( $request ) {
		$intention_id = $request->get_param( 'intention_id' );
		return $this->forward_request( 'get_timeline', [ $intention_id ] );
	}
}

! \defined( 'WCPAY_BUILTIN_RUNTIME' ) || \class_exists( 'WC_REST_Payments_Timeline_Controller', false ) || \class_alias( TimelineRestController::class, 'WC_REST_Payments_Timeline_Controller', false );
