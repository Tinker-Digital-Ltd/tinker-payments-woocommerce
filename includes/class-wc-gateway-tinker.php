<?php
/**
 * WooCommerce gateway implementation.
 *
 * @package TinkerPaymentsWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Tinker WooCommerce gateway.
 */
class WC_Gateway_Tinker extends WC_Payment_Gateway {

	/**
	 * Logger.
	 *
	 * @var Tinker_Logger
	 */
	protected $logger;

	/**
	 * Selected API environment.
	 *
	 * @var string
	 */
	protected $environment;

	/**
	 * Configured public key.
	 *
	 * @var string
	 */
	protected $public_key;

	/**
	 * Configured secret key.
	 *
	 * @var string
	 */
	protected $secret_key;

	/**
	 * Selected transaction gateway.
	 *
	 * @var string
	 */
	protected $gateway;

	/**
	 * Debug logging flag.
	 *
	 * @var string
	 */
	protected $debug;

	/**
	 * Constructor.
	 */
	public function __construct() {
		$this->id                 = 'tinker';
		$this->icon               = '';
		$this->method_title       = __( 'Tinker Payments', 'tinker-payments-woocommerce' );
		$this->method_description = __( 'Accept payments through Tinker Payments.', 'tinker-payments-woocommerce' );
		$this->has_fields         = false;
		$this->supports           = array( 'products', 'refunds' );

		$this->init_form_fields();
		$this->init_settings();

		$this->title       = $this->get_option( 'title', __( 'Credit card', 'tinker-payments-woocommerce' ) );
		$this->description = $this->get_option( 'description', '' );
		$this->enabled     = $this->get_option( 'enabled', 'no' );
		$this->environment = $this->get_option( 'environment', 'sandbox' );
		$this->public_key  = $this->get_option( 'public_key', '' );
		$this->secret_key  = $this->get_option( 'secret_key', '' );
		$this->gateway     = $this->get_option( 'gateway', 'paystack' );
		$this->debug       = $this->get_option( 'debug', 'no' );
		$this->logger      = new Tinker_Logger();

		add_action( 'woocommerce_update_options_payment_gateways_' . $this->id, array( $this, 'update_gateway_settings' ) );
	}

	/**
	 * Action callback wrapper for settings save.
	 *
	 * @return void
	 */
	public function update_gateway_settings() {
		$this->process_admin_options();
	}

	/**
	 * Create settings fields.
	 */
	public function init_form_fields() {
		$this->form_fields = array(
			'enabled'        => array(
				'title'   => __( 'Enable/Disable', 'tinker-payments-woocommerce' ),
				'type'    => 'checkbox',
				'label'   => __( 'Enable Tinker Payments', 'tinker-payments-woocommerce' ),
				'default' => 'no',
			),
			'title'          => array(
				'title'       => __( 'Title', 'tinker-payments-woocommerce' ),
				'type'        => 'text',
				'description' => __( 'Controls the title during checkout.', 'tinker-payments-woocommerce' ),
				'default'     => __( 'Tinker Payments', 'tinker-payments-woocommerce' ),
				'desc_tip'    => true,
			),
			'description'    => array(
				'title'       => __( 'Description', 'tinker-payments-woocommerce' ),
				'type'        => 'textarea',
				'description' => __( 'Shown at checkout.', 'tinker-payments-woocommerce' ),
				'default'     => '',
			),
			'environment'    => array(
				'title'       => __( 'Environment', 'tinker-payments-woocommerce' ),
				'type'        => 'select',
				'description' => __( 'Choose the API environment.', 'tinker-payments-woocommerce' ),
				'default'     => 'sandbox',
				'options'     => array(
					'sandbox' => __( 'Sandbox', 'tinker-payments-woocommerce' ),
					'live'    => __( 'Live', 'tinker-payments-woocommerce' ),
				),
			),
			'gateway'        => array(
				'title'       => __( 'Gateway', 'tinker-payments-woocommerce' ),
				'type'        => 'select',
				'description' => __( 'Preferred Tinker gateway.', 'tinker-payments-woocommerce' ),
				'default'     => 'paystack',
				'options'     => array(
					'mpesa'    => __( 'M-Pesa', 'tinker-payments-woocommerce' ),
					'paystack' => __( 'Paystack', 'tinker-payments-woocommerce' ),
					'stripe'   => __( 'Stripe', 'tinker-payments-woocommerce' ),
				),
			),
			'public_key'     => array(
				'title' => __( 'Public Key', 'tinker-payments-woocommerce' ),
				'type'  => 'text',
			),
			'secret_key'     => array(
				'title' => __( 'Secret Key', 'tinker-payments-woocommerce' ),
				'type'  => 'password',
			),
			'webhook_secret' => array(
				'title' => __( 'Webhook Signing Secret', 'tinker-payments-woocommerce' ),
				'type'  => 'password',
			),
			'debug'          => array(
				'title'       => __( 'Debug Log', 'tinker-payments-woocommerce' ),
				'type'        => 'checkbox',
				'label'       => __( 'Enable logging', 'tinker-payments-woocommerce' ),
				'default'     => 'no',
				'description' => __( 'Logs events to WooCommerce logs without secrets.', 'tinker-payments-woocommerce' ),
			),
		);
	}

	/**
	 * Sanitize and save settings.
	 *
	 * @return bool
	 */
	public function process_admin_options() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return false;
		}

		if ( ! isset( $_POST['_wpnonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['_wpnonce'] ) ), 'woocommerce-settings' ) ) {
			return false;
		}

		$clean_keys = array( 'enabled', 'title', 'description', 'environment', 'gateway', 'public_key', 'secret_key', 'webhook_secret', 'debug' );
		foreach ( $clean_keys as $field ) {
			$posted_key = $this->plugin_id . $this->id . '_' . $field;
			if ( isset( $_POST[ $posted_key ] ) ) {
				$value = wp_unslash( $_POST[ $posted_key ] );
				if ( in_array( $field, array( 'title', 'description' ), true ) ) {
					$_POST[ $posted_key ] = sanitize_text_field( $value );
				} elseif ( in_array( $field, array( 'enabled', 'debug' ), true ) ) {
					$_POST[ $posted_key ] = ( '1' === $value || 'yes' === $value ) ? 'yes' : 'no';
				} elseif ( 'environment' === $field ) {
					$_POST[ $posted_key ] = ( 'live' === $value ) ? 'live' : 'sandbox';
				} elseif ( 'gateway' === $field ) {
					$_POST[ $posted_key ] = $this->get_client()->normalize_gateway( $value );
				} else {
					$_POST[ $posted_key ] = sanitize_text_field( $value );
				}
			}
		}

		return parent::process_admin_options();
	}

	/**
	 * Process payment request.
	 *
	 * @param int $order_id Order ID.
	 * @return array
	 */
	public function process_payment( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			wc_add_notice( __( 'Invalid order.', 'tinker-payments-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}

		$payload = array(
			'amount'             => (float) $order->get_total(),
			'currency'           => $order->get_currency(),
			'gateway'            => $this->gateway,
			'merchant_reference' => 'wc-order-' . $order->get_order_number(),
			'return_url'         => $this->get_return_url( $order ),
			'customer_phone'     => $order->get_billing_phone(),
			'customer_email'     => $order->get_billing_email(),
			'transaction_desc'   => sprintf( 'Payment for order %s', $order->get_order_number() ),
			'metadata'           => array(
				'order_id' => $order->get_id(),
			),
		);

		$payment = $this->get_client()->initiate_payment( $payload );
		if ( is_wp_error( $payment ) ) {
			$this->logger->error( 'Payment initiation failed for order ' . $order->get_id() );
			wc_add_notice( __( 'Payment could not be initiated. Please try again.', 'tinker-payments-woocommerce' ), 'error' );
			return array( 'result' => 'failure' );
		}

		$payment_reference = isset( $payment['payment_reference'] ) ? sanitize_text_field( (string) $payment['payment_reference'] ) : '';
		$redirect_url      = isset( $payment['authorization_url'] ) ? esc_url_raw( (string) $payment['authorization_url'] ) : '';

		if ( '' !== $payment_reference ) {
			$order->update_meta_data( '_tinker_payment_reference', $payment_reference );
			$order->update_meta_data( '_tinker_gateway', $this->gateway );
		}

		$order->update_status( 'on-hold', __( 'Awaiting Tinker payment confirmation.', 'tinker-payments-woocommerce' ) );
		$order->save();

		return array(
			'result'   => 'success',
			'redirect' => '' !== $redirect_url ? $redirect_url : $this->get_return_url( $order ),
		);
	}

	/**
	 * Process refund.
	 *
	 * @param int    $order_id Order ID.
	 * @param float  $amount Refund amount.
	 * @param string $reason Reason.
	 * @return bool|WP_Error
	 */
	public function process_refund( $order_id, $amount = null, $reason = '' ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return new WP_Error( 'tinker_refund_invalid_order', __( 'Invalid order.', 'tinker-payments-woocommerce' ) );
		}

		$client     = $this->get_client();
		$payment_id = (string) $order->get_meta( '_tinker_payment_id', true );
		if ( '' === $payment_id ) {
			$payment = $client->query_payment( (string) $order->get_meta( '_tinker_payment_reference', true ), (string) $order->get_meta( '_tinker_gateway', true ) );
			if ( is_wp_error( $payment ) ) {
				return $payment;
			}
			$payment_id = (string) $payment['id'];
			$order->update_meta_data( '_tinker_payment_id', $payment_id );
			$order->save();
		}

		$key    = sprintf( 'wc-refund-%d-%d-%s', $order->get_id(), count( $order->get_refunds() ), (string) $amount );
		$refund = $client->refund_payment( $payment_id, null !== $amount ? (float) $amount : null, (string) $reason, $key );
		if ( is_wp_error( $refund ) ) {
			return $refund;
		}

		$order->add_order_note(
			sprintf(
				/* translators: 1: refund ID, 2: refund status. */
				__( 'Tinker refund %1$s: %2$s.', 'tinker-payments-woocommerce' ),
				$refund['id'],
				$refund['status']
			)
		);

		return true;
	}

	/**
	 * Build a client instance.
	 *
	 * @return Tinker_Client
	 */
	public function get_client() {
		return new Tinker_Client(
			$this->get_option( 'environment', 'sandbox' ),
			$this->get_option( 'public_key', '' ),
			$this->get_option( 'secret_key', '' ),
			$this->logger
		);
	}
}
