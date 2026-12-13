<?php
/**
 * Tinker webhook controller.
 *
 * @package TinkerPaymentsWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles webhook route registration and processing.
 */
class Tinker_Webhook_Controller {

	/**
	 * Route namespace.
	 *
	 * @var string
	 */
	protected $namespace = 'tinker/v1';

	/**
	 * Initialize controller hooks.
	 */
	public function init() {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register REST routes.
	 */
	public function register_routes() {
		register_rest_route(
			$this->namespace,
			'/webhook',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_webhook' ),
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Process inbound webhook requests.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public function handle_webhook( WP_REST_Request $request ) {
		$gateway = new WC_Gateway_Tinker();
		$client  = $gateway->get_client();
		$secret  = $gateway->get_option( 'webhook_secret', '' );
		$payload = (string) $request->get_body();

		$decoded = json_decode( $payload, true );
		if ( ! is_array( $decoded ) || 'payment' !== ( $decoded['source'] ?? '' ) ) {
			return new WP_REST_Response(
				array(
					'ok'      => true,
					'ignored' => true,
				),
				202
			);
		}

		$event = $client->parse_webhook_payload( $payload );
		if ( is_wp_error( $event ) ) {
			return new WP_Error( 'tinker_invalid_payload', 'Invalid webhook payload.', array( 'status' => 400 ) );
		}

		$verified = $client->verify_webhook_signature( $payload, $secret );
		if ( is_wp_error( $verified ) || ! $verified ) {
			return new WP_Error( 'tinker_invalid_signature', 'Invalid webhook signature.', array( 'status' => 401 ) );
		}

		$event_id = isset( $event['id'] ) ? sanitize_text_field( (string) $event['id'] ) : '';
		if ( '' === $event_id ) {
			return new WP_Error( 'tinker_missing_event_id', 'Missing webhook event ID.', array( 'status' => 400 ) );
		}

		$order = $this->resolve_order( $event );
		if ( ! $order ) {
			return new WP_REST_Response(
				array(
					'ok'      => true,
					'ignored' => true,
				),
				202
			);
		}

		$lock = 'tinker_wc_evt_' . md5( $order->get_id() . '|' . $event_id );
		if ( ! $this->acquire_lock( $lock ) ) {
			return new WP_Error( 'tinker_event_in_progress', 'Event is being processed.', array( 'status' => 409 ) );
		}

		$order = wc_get_order( $order->get_id() );
		if ( $this->is_event_processed( $order, $event_id ) ) {
			$this->release_lock( $lock );
			return new WP_REST_Response(
				array(
					'ok'        => true,
					'duplicate' => true,
				),
				200
			);
		}

		$this->apply_event_to_order( $order, $event );
		$this->mark_event_processed( $order, $event_id );
		$this->release_lock( $lock );

		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * Take an atomic lock using the unique option_name index.
	 *
	 * @param string $name Lock name.
	 * @return bool
	 */
	protected function acquire_lock( $name ) {
		global $wpdb;

		$sql = $wpdb->prepare( "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %d, 'no')", $name, time() ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( $wpdb->query( $sql ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
			return true;
		}

		$taken = (int) $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $name ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		if ( $taken > 0 && time() - $taken > 60 ) {
			$this->release_lock( $name );
			return (bool) $wpdb->query( $sql ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		}

		return false;
	}

	/**
	 * Release a lock.
	 *
	 * @param string $name Lock name.
	 */
	protected function release_lock( $name ) {
		global $wpdb;

		$wpdb->delete( $wpdb->options, array( 'option_name' => $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
	}

	/**
	 * Resolve order from webhook payload.
	 *
	 * @param array $event Parsed event.
	 * @return WC_Order|false
	 */
	protected function resolve_order( array $event ) {
		$raw_data = isset( $event['raw_data'] ) && is_array( $event['raw_data'] ) ? $event['raw_data'] : array();
		$order_id = isset( $raw_data['metadata']['order_id'] ) ? absint( $raw_data['metadata']['order_id'] ) : 0;

		if ( $order_id > 0 ) {
			$order = wc_get_order( $order_id );
			if ( $order ) {
				return $order;
			}
		}

		$reference = isset( $raw_data['reference'] ) ? sanitize_text_field( (string) $raw_data['reference'] ) : '';
		if ( '' === $reference ) {
			return false;
		}

		$orders = wc_get_orders(
			array(
				'limit'      => 1,
				'meta_key'   => '_tinker_payment_reference',
				'meta_value' => $reference,
			)
		);

		if ( empty( $orders ) ) {
			return false;
		}

		return $orders[0];
	}

	/**
	 * Apply webhook event to order.
	 *
	 * @param WC_Order $order Order.
	 * @param array    $event Event.
	 */
	protected function apply_event_to_order( WC_Order $order, array $event ) {
		$source = isset( $event['source'] ) ? sanitize_text_field( (string) $event['source'] ) : '';
		$type   = isset( $event['type'] ) ? sanitize_text_field( (string) $event['type'] ) : '';
		$data   = isset( $event['data'] ) && is_array( $event['data'] ) ? $event['data'] : array();

		if ( 'payment' === $source ) {
			$status    = isset( $data['status'] ) ? sanitize_text_field( (string) $data['status'] ) : '';
			$reference = isset( $data['reference'] ) ? sanitize_text_field( (string) $data['reference'] ) : '';
			$payment   = isset( $data['id'] ) ? sanitize_text_field( (string) $data['id'] ) : '';

			if ( '' !== $reference ) {
				$order->update_meta_data( '_tinker_payment_reference', $reference );
			}
			if ( '' !== $payment ) {
				$order->update_meta_data( '_tinker_payment_id', $payment );
			}

			switch ( $status ) {
				case 'success':
					$order->payment_complete( $payment );
					$order->add_order_note( sprintf( 'Tinker event %s: payment successful.', $type ) );
					break;
				case 'failed':
					$order->update_status( 'failed', sprintf( 'Tinker event %s: payment failed.', $type ) );
					break;
				case 'cancelled':
				case 'expired':
					$order->update_status( 'cancelled', sprintf( 'Tinker event %s: payment %s.', $type, $status ) );
					break;
				case 'blocked':
				case 'reversed':
					$order->update_status( 'failed', sprintf( 'Tinker event %s: payment %s.', $type, $status ) );
					break;
				case 'refunded':
					$order->update_status( 'refunded', sprintf( 'Tinker event %s: payment refunded.', $type ) );
					break;
				case 'partially_refunded':
					$order->add_order_note( sprintf( 'Tinker event %s: payment partially refunded.', $type ) );
					break;
				default:
					if ( ! $order->has_status( 'on-hold' ) ) {
						$order->update_status( 'on-hold', sprintf( 'Tinker event %s: payment pending.', $type ) );
					}
			}
		} else {
			$order->add_order_note( sprintf( 'Tinker %s event received: %s', $source, $type ) );
		}

		$order->save();
	}

	/**
	 * Check if an event was already processed.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $event_id Event ID.
	 * @return bool
	 */
	protected function is_event_processed( WC_Order $order, $event_id ) {
		$processed = $order->get_meta( '_tinker_processed_events', true );
		if ( ! is_array( $processed ) ) {
			$processed = array();
		}

		return in_array( $event_id, $processed, true );
	}

	/**
	 * Persist processed event marker.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $event_id Event ID.
	 */
	protected function mark_event_processed( WC_Order $order, $event_id ) {
		$processed = $order->get_meta( '_tinker_processed_events', true );
		if ( ! is_array( $processed ) ) {
			$processed = array();
		}

		$processed[] = $event_id;
		$processed   = array_values( array_unique( $processed ) );
		$order->update_meta_data( '_tinker_processed_events', $processed );
		$order->save();
	}
}
