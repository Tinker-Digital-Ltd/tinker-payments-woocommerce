<?php
/**
 * Tinker SDK client wrapper.
 *
 * @package TinkerPaymentsWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Thin client abstraction for Tinker SDK calls.
 */
class Tinker_Client {

	/**
	 * API environment.
	 *
	 * @var string
	 */
	protected $environment;

	/**
	 * Public key.
	 *
	 * @var string
	 */
	protected $public_key;

	/**
	 * Secret key.
	 *
	 * @var string
	 */
	protected $secret_key;

	/**
	 * Logger.
	 *
	 * @var Tinker_Logger
	 */
	protected $logger;

	/**
	 * SDK instance override.
	 *
	 * @var \Tinker\TinkerPayments|null
	 */
	protected $sdk;

	/**
	 * Constructor.
	 *
	 * @param string                      $environment Environment.
	 * @param string                      $public_key  Public key.
	 * @param string                      $secret_key  Secret key.
	 * @param Tinker_Logger               $logger      Logger.
	 * @param \Tinker\TinkerPayments|null $sdk         Optional SDK instance.
	 */
	public function __construct( $environment, $public_key, $secret_key, Tinker_Logger $logger, $sdk = null ) {
		$this->sdk         = $sdk;
		$this->environment = ( 'live' === $environment ) ? 'live' : 'sandbox';
		$this->public_key  = (string) $public_key;
		$this->secret_key  = (string) $secret_key;
		$this->logger      = $logger;
	}

	/**
	 * List supported gateway identifiers.
	 *
	 * @return string[]
	 */
	public function get_supported_gateways() {
		return array( 'mpesa', 'paystack', 'stripe' );
	}

	/**
	 * Validate and normalize gateway value.
	 *
	 * @param string $gateway Gateway.
	 * @return string
	 */
	public function normalize_gateway( $gateway ) {
		$normalized = strtolower( sanitize_text_field( (string) $gateway ) );
		return in_array( $normalized, $this->get_supported_gateways(), true ) ? $normalized : 'paystack';
	}

	/**
	 * Initiate a payment.
	 *
	 * @param array $payload Payment payload.
	 * @return array|WP_Error
	 */
	public function initiate_payment( array $payload ) {
		$sdk = $this->build_sdk();
		if ( is_wp_error( $sdk ) ) {
			return $sdk;
		}

		try {
			$request = new \Tinker\Model\DTO\InitiatePaymentRequest(
				(float) $payload['amount'],
				strtoupper( (string) $payload['currency'] ),
				$this->normalize_gateway( $payload['gateway'] ),
				(string) $payload['merchant_reference'],
				esc_url_raw( (string) $payload['return_url'] ),
				isset( $payload['customer_phone'] ) ? sanitize_text_field( (string) $payload['customer_phone'] ) : null,
				isset( $payload['customer_email'] ) ? sanitize_email( (string) $payload['customer_email'] ) : null,
				isset( $payload['transaction_desc'] ) ? sanitize_text_field( (string) $payload['transaction_desc'] ) : null,
				isset( $payload['metadata'] ) && is_array( $payload['metadata'] ) ? $payload['metadata'] : null
			);

			$transaction = $sdk->transactions()->initiate( $request );
			$data        = $transaction->getInitiationData();

			if ( null === $data ) {
				return new WP_Error( 'tinker_invalid_initiate_response', 'Missing initiation data in SDK response.' );
			}

			$initiation_data = $data->toArray();

			return array(
				'payment_reference' => isset( $initiation_data['paymentReference'] ) ? sanitize_text_field( (string) $initiation_data['paymentReference'] ) : '',
				'status'            => \Tinker\Enum\PaymentStatus::text( $data->status ),
				'authorization_url' => isset( $initiation_data['authorizationUrl'] ) ? esc_url_raw( (string) $initiation_data['authorizationUrl'] ) : '',
				'meta'              => $this->extract_api_meta( $sdk->transactions()->getLastMeta() ),
				'auth_meta'         => $this->extract_api_meta( $sdk->getLastAuthMeta() ),
			);
		} catch ( \Throwable $e ) {
			$this->logger->error( 'Tinker initiate payment failed: ' . $e->getMessage() );
			return new WP_Error( 'tinker_initiate_failed', 'Failed to initiate payment with Tinker.' );
		}
	}

	/**
	 * Query payment status.
	 *
	 * @param string $reference Payment reference.
	 * @param string $gateway   Gateway.
	 * @return array|WP_Error
	 */
	public function query_payment( $reference, $gateway ) {
		$sdk = $this->build_sdk();
		if ( is_wp_error( $sdk ) ) {
			return $sdk;
		}

		try {
			$request = new \Tinker\Model\DTO\QueryPaymentRequest(
				sanitize_text_field( (string) $reference ),
				$this->normalize_gateway( $gateway )
			);

			$transaction = $sdk->transactions()->query( $request );
			$data        = $transaction->getQueryData();

			if ( null === $data ) {
				return new WP_Error( 'tinker_invalid_query_response', 'Missing query data in SDK response.' );
			}

			$query_data = $data->toArray();

			return array(
				'id'        => $data->id,
				'reference' => $data->reference,
				'status'    => \Tinker\Enum\PaymentStatus::text( $data->status ),
				'amount'    => $data->amount,
				'currency'  => $data->currency,
				'channel'   => $data->channel,
				'paid_at'   => isset( $query_data['paid_at'] ) ? sanitize_text_field( (string) $query_data['paid_at'] ) : '',
				'meta'      => $this->extract_api_meta( $sdk->transactions()->getLastMeta() ),
				'auth_meta' => $this->extract_api_meta( $sdk->getLastAuthMeta() ),
			);
		} catch ( \Throwable $e ) {
			$this->logger->error( 'Tinker query payment failed: ' . $e->getMessage() );
			return new WP_Error( 'tinker_query_failed', 'Failed to query payment in Tinker.' );
		}
	}

	/**
	 * Refund a payment.
	 *
	 * @param string     $payment_id      Tinker payment ID.
	 * @param float|null $amount          Amount, or null for the full remaining amount.
	 * @param string     $reason          Reason.
	 * @param string     $idempotency_key Key reused when retrying the same refund.
	 * @return array|WP_Error
	 */
	public function refund_payment( $payment_id, $amount, $reason, $idempotency_key ) {
		$sdk = $this->build_sdk();
		if ( is_wp_error( $sdk ) ) {
			return $sdk;
		}

		try {
			$result = $sdk->transactions()->refund(
				sanitize_text_field( (string) $payment_id ),
				new \Tinker\Model\DTO\RefundRequest(
					'' !== $reason ? sanitize_text_field( (string) $reason ) : 'requested_by_customer',
					null !== $amount ? (float) $amount : null
				),
				(string) $idempotency_key
			);

			return array(
				'id'       => $result->refund->getId(),
				'status'   => $result->refund->getStatus(),
				'replayed' => $result->replayed,
			);
		} catch ( \Throwable $e ) {
			$this->logger->error( 'Tinker refund failed: ' . $e->getMessage() );
			return new WP_Error( 'tinker_refund_failed', 'Failed to refund payment with Tinker.' );
		}
	}

	/**
	 * Create a subscription plan.
	 *
	 * @param array $payload Plan payload.
	 * @return array|WP_Error
	 */
	public function create_subscription_plan( array $payload ) {
		$sdk = $this->build_sdk();
		if ( is_wp_error( $sdk ) ) {
			return $sdk;
		}

		$intervals = array();
		if ( isset( $payload['intervals'] ) && is_array( $payload['intervals'] ) ) {
			foreach ( $payload['intervals'] as $interval ) {
				$clean = sanitize_text_field( (string) $interval );
				if ( '' !== $clean ) {
					$intervals[] = $clean;
				}
			}
		}

		try {
			$request = new \Tinker\Model\DTO\CreateSubscriptionPlanRequest(
				sanitize_text_field( (string) $payload['name'] ),
				(float) $payload['amount'],
				strtoupper( sanitize_text_field( (string) $payload['currency'] ) ),
				$intervals,
				isset( $payload['description'] ) ? sanitize_text_field( (string) $payload['description'] ) : '',
				! isset( $payload['is_active'] ) || (bool) $payload['is_active']
			);

			$result = $sdk->subscriptions()->createPlan( $request );
			return array(
				'item'      => $result,
				'meta'      => $this->extract_api_meta( $sdk->subscriptions()->getLastMeta() ),
				'auth_meta' => $this->extract_api_meta( $sdk->getLastAuthMeta() ),
			);
		} catch ( \Throwable $e ) {
			$this->logger->error( 'Tinker create plan failed: ' . $e->getMessage() );
			return new WP_Error( 'tinker_subscription_plan_failed', 'Failed to create subscription plan.' );
		}
	}

	/**
	 * List subscription plans.
	 *
	 * @return array|WP_Error
	 */
	public function list_subscription_plans() {
		$sdk = $this->build_sdk();
		if ( is_wp_error( $sdk ) ) {
			return $sdk;
		}

		try {
			$result = $sdk->subscriptions()->listPlans();
			return array(
				'items'     => $result,
				'meta'      => $this->extract_api_meta( $sdk->subscriptions()->getLastMeta() ),
				'auth_meta' => $this->extract_api_meta( $sdk->getLastAuthMeta() ),
			);
		} catch ( \Throwable $e ) {
			$this->logger->error( 'Tinker list plans failed: ' . $e->getMessage() );
			return new WP_Error( 'tinker_subscription_plan_list_failed', 'Failed to list subscription plans.' );
		}
	}

	/**
	 * Create a subscription.
	 *
	 * @param array $payload Subscription payload.
	 * @return array|WP_Error
	 */
	public function create_subscription( array $payload ) {
		$sdk = $this->build_sdk();
		if ( is_wp_error( $sdk ) ) {
			return $sdk;
		}

		$customer_payload = isset( $payload['customer'] ) && is_array( $payload['customer'] ) ? $payload['customer'] : array();

		try {
			$customer = new \Tinker\Model\DTO\SubscriptionCustomer(
				sanitize_text_field( (string) $customer_payload['external_customer_id'] ),
				sanitize_text_field( (string) $customer_payload['name'] ),
				isset( $customer_payload['email'] ) ? sanitize_email( (string) $customer_payload['email'] ) : null,
				isset( $customer_payload['phone'] ) ? sanitize_text_field( (string) $customer_payload['phone'] ) : null,
				isset( $customer_payload['metadata'] ) && is_array( $customer_payload['metadata'] ) ? $customer_payload['metadata'] : null
			);

			$request = new \Tinker\Model\DTO\CreateSubscriptionRequest(
				sanitize_text_field( (string) $payload['plan_id'] ),
				$this->normalize_gateway( $payload['gateway'] ),
				$customer,
				isset( $payload['payment_method_id'] ) ? sanitize_text_field( (string) $payload['payment_method_id'] ) : null,
				isset( $payload['billing_period'] ) ? sanitize_text_field( (string) $payload['billing_period'] ) : null
			);

			$result = $sdk->subscriptions()->create( $request );
			return array(
				'item'      => $result,
				'meta'      => $this->extract_api_meta( $sdk->subscriptions()->getLastMeta() ),
				'auth_meta' => $this->extract_api_meta( $sdk->getLastAuthMeta() ),
			);
		} catch ( \Throwable $e ) {
			$this->logger->error( 'Tinker create subscription failed: ' . $e->getMessage() );
			return new WP_Error( 'tinker_subscription_create_failed', 'Failed to create subscription.' );
		}
	}

	/**
	 * List subscriptions.
	 *
	 * @param string|null $plan_id Plan ID filter.
	 * @param string|null $external_customer_id Customer filter.
	 * @return array|WP_Error
	 */
	public function list_subscriptions( $plan_id = null, $external_customer_id = null ) {
		$sdk = $this->build_sdk();
		if ( is_wp_error( $sdk ) ) {
			return $sdk;
		}

		try {
			$result = $sdk->subscriptions()->list(
				null !== $plan_id ? sanitize_text_field( (string) $plan_id ) : null,
				null !== $external_customer_id ? sanitize_text_field( (string) $external_customer_id ) : null
			);
			return array(
				'items'     => $result,
				'meta'      => $this->extract_api_meta( $sdk->subscriptions()->getLastMeta() ),
				'auth_meta' => $this->extract_api_meta( $sdk->getLastAuthMeta() ),
			);
		} catch ( \Throwable $e ) {
			$this->logger->error( 'Tinker list subscriptions failed: ' . $e->getMessage() );
			return new WP_Error( 'tinker_subscription_list_failed', 'Failed to list subscriptions.' );
		}
	}

	/**
	 * Cancel a subscription.
	 *
	 * @param string $subscription_id Subscription ID.
	 * @return array|WP_Error
	 */
	public function cancel_subscription( $subscription_id ) {
		$sdk = $this->build_sdk();
		if ( is_wp_error( $sdk ) ) {
			return $sdk;
		}

		try {
			$result = $sdk->subscriptions()->cancel( sanitize_text_field( (string) $subscription_id ) );
			return array(
				'item'      => $result,
				'meta'      => $this->extract_api_meta( $sdk->subscriptions()->getLastMeta() ),
				'auth_meta' => $this->extract_api_meta( $sdk->getLastAuthMeta() ),
			);
		} catch ( \Throwable $e ) {
			$this->logger->error( 'Tinker cancel subscription failed: ' . $e->getMessage() );
			return new WP_Error( 'tinker_subscription_cancel_failed', 'Failed to cancel subscription.' );
		}
	}

	/**
	 * Parse webhook payload through SDK parser.
	 *
	 * @param string|array $payload Payload.
	 * @return array|WP_Error
	 */
	public function parse_webhook_payload( $payload ) {
		$sdk = $this->build_sdk();
		if ( is_wp_error( $sdk ) ) {
			return $sdk;
		}

		try {
			$event       = $sdk->webhooks()->handle( $payload );
			$data        = is_object( $event->data ) && method_exists( $event->data, 'toArray' ) ? $event->data->toArray() : array();
			$raw_payload = is_array( $payload ) ? $payload : json_decode( (string) $payload, true );

			if ( ! is_array( $raw_payload ) ) {
				$raw_payload = array();
			}

			return array(
				'id'        => $event->id,
				'type'      => $event->type,
				'source'    => $event->source,
				'timestamp' => $event->timestamp,
				'data'      => $data,
				'raw_data'  => isset( $raw_payload['data'] ) && is_array( $raw_payload['data'] ) ? $raw_payload['data'] : array(),
				'raw_meta'  => isset( $raw_payload['meta'] ) && is_array( $raw_payload['meta'] ) ? $raw_payload['meta'] : array(),
				'security'  => array(
					'signature' => $event->security->signature,
					'algorithm' => $event->security->algorithm,
				),
			);
		} catch ( \Throwable $e ) {
			$this->logger->error( 'Tinker webhook parse failed: ' . $e->getMessage() );
			return new WP_Error( 'tinker_webhook_parse_failed', 'Failed to parse webhook payload.' );
		}
	}

	/**
	 * Verify webhook signature through SDK verifier.
	 *
	 * @param array|string $payload Payload.
	 * @param string       $secret Webhook secret.
	 * @return bool|WP_Error
	 */
	public function verify_webhook_signature( $payload, $secret ) {
		$sdk = $this->build_sdk();
		if ( is_wp_error( $sdk ) ) {
			return $sdk;
		}

		try {
			return (bool) $sdk->webhooks()->verifySignature( $payload, (string) $secret );
		} catch ( \Throwable $e ) {
			$this->logger->error( 'Tinker webhook signature verification failed: ' . $e->getMessage() );
			return new WP_Error( 'tinker_webhook_verify_failed', 'Failed to verify webhook signature.' );
		}
	}

	/**
	 * Run a lightweight health check against subscriptions list endpoint.
	 *
	 * @return array|WP_Error
	 */
	public function health_check() {
		$plans = $this->list_subscription_plans();
		if ( is_wp_error( $plans ) ) {
			return $plans;
		}

		return array(
			'ok'         => true,
			'plan_count' => isset( $plans['items'] ) && is_array( $plans['items'] ) ? count( $plans['items'] ) : 0,
			'meta'       => isset( $plans['meta'] ) ? $plans['meta'] : array(),
			'auth_meta'  => isset( $plans['auth_meta'] ) ? $plans['auth_meta'] : array(),
		);
	}

	/**
	 * Build SDK instance.
	 *
	 * @return \Tinker\TinkerPayments|WP_Error
	 */
	protected function build_sdk() {
		if ( null !== $this->sdk ) {
			return $this->sdk;
		}

		if ( ! class_exists( '\\Tinker\\TinkerPayments' ) ) {
			return new WP_Error( 'tinker_sdk_missing', 'Tinker SDK is not installed. Run composer install.' );
		}

		if ( '' === $this->public_key || '' === $this->secret_key ) {
			return new WP_Error( 'tinker_missing_keys', 'Missing Tinker API keys.' );
		}

		$base_url = apply_filters( 'tinker_api_base_url', ( 'live' === $this->environment ) ? 'https://api.tinkerpayments.com/v1' : 'https://sandbox-api.tinkerpayments.com/v1', $this->environment );
		return new \Tinker\TinkerPayments(
			$this->public_key,
			$this->secret_key,
			null,
			null,
			$base_url
		);
	}

	/**
	 * Convert SDK metadata object to array.
	 *
	 * @param object|null $meta Meta object.
	 * @return array
	 */
	protected function extract_api_meta( $meta ) {
		if ( is_object( $meta ) && method_exists( $meta, 'toArray' ) ) {
			return $meta->toArray();
		}

		return array();
	}
}
