<?php
/**
 * Tinker admin REST controller.
 *
 * @package TinkerPaymentsWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Exposes authenticated admin routes for all SDK operations.
 */
class Tinker_Admin_REST_Controller {

	/**
	 * Route namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'tinker/v1';

	/**
	 * Register hooks.
	 */
	public function init() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register admin SDK routes.
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/admin/health-check',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'health_check' ),
				'permission_callback' => array( $this, 'can_manage_gateway' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/admin/payment/query',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'query_payment' ),
				'permission_callback' => array( $this, 'can_manage_gateway' ),
			)
		);

		register_rest_route(
			$this->namespace,
			'/admin/subscriptions/plans',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_plans' ),
					'permission_callback' => array( $this, 'can_manage_gateway' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_plan' ),
					'permission_callback' => array( $this, 'can_manage_gateway' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/admin/subscriptions',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( $this, 'list_subscriptions' ),
					'permission_callback' => array( $this, 'can_manage_gateway' ),
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( $this, 'create_subscription' ),
					'permission_callback' => array( $this, 'can_manage_gateway' ),
				),
			)
		);

		register_rest_route(
			$this->namespace,
			'/admin/subscriptions/(?P<subscription_id>[A-Za-z0-9_-]+)/cancel',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'cancel_subscription' ),
				'permission_callback' => array( $this, 'can_manage_gateway' ),
			)
		);
	}

	/**
	 * Permission callback.
	 *
	 * @return bool
	 */
	public function can_manage_gateway() {
		return current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Health check endpoint.
	 *
	 * @return WP_REST_Response
	 */
	public function health_check() {
		$result = $this->get_client()->list_subscriptions( $plan_id, $external_id );
		return $this->response_from_result( $result );
	}

	/**
	 * Query payment endpoint.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function query_payment( WP_REST_Request $request ) {
		$reference = sanitize_text_field( (string) $request->get_param( 'reference' ) );
		$gateway   = sanitize_text_field( (string) $request->get_param( 'gateway' ) );
		$result    = $this->get_client()->query_payment( $reference, $gateway );
		return $this->response_from_result( $result );
	}

	/**
	 * Create subscription plan endpoint.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function create_plan( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		$result = $this->get_client()->create_subscription_plan( is_array( $params ) ? $params : array() );
		return $this->response_from_result( $result );
	}

	/**
	 * List subscription plans endpoint.
	 *
	 * @return WP_REST_Response
	 */
	public function list_plans() {
		$result = $this->get_client()->list_subscription_plans();
		return $this->response_from_result( $result );
	}

	/**
	 * Create subscription endpoint.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function create_subscription( WP_REST_Request $request ) {
		$params = $request->get_json_params();
		$result = $this->get_client()->create_subscription( is_array( $params ) ? $params : array() );
		return $this->response_from_result( $result );
	}

	/**
	 * List subscriptions endpoint.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function list_subscriptions( WP_REST_Request $request ) {
			$plan_id     = $request->get_param( 'plan_id' );
			$external_id = $request->get_param( 'external_customer_id' );
			$result      = $this->get_client()->list_subscriptions( $plan_id, $external_id );
		return $this->response_from_result( $result );
	}

	/**
	 * Cancel subscription endpoint.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function cancel_subscription( WP_REST_Request $request ) {
		$subscription_id = sanitize_text_field( (string) $request->get_param( 'subscription_id' ) );
		$result          = $this->get_client()->cancel_subscription( $subscription_id );
		return $this->response_from_result( $result );
	}

	/**
	 * Translate result to REST response.
	 *
	 * @param array|WP_Error $result Result.
	 * @return WP_REST_Response
	 */
	protected function response_from_result( $result ) {
		if ( is_wp_error( $result ) ) {
			return new WP_REST_Response(
				array(
					'ok'    => false,
					'code'  => $result->get_error_code(),
					'error' => $result->get_error_message(),
				),
				400
			);
		}

		return new WP_REST_Response(
			array(
				'ok'   => true,
				'data' => $result,
			),
			200
		);
	}

	/**
	 * Build client instance from current gateway settings.
	 *
	 * @return Tinker_Client
	 */
	protected function get_client() {
		$gateway = new WC_Gateway_Tinker();
		return $gateway->get_client();
	}
}
