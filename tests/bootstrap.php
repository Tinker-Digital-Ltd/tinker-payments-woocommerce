<?php

define( 'ABSPATH', __DIR__ . '/' );

if ( ! function_exists( 'sanitize_text_field' ) ) {
	function sanitize_text_field( $value ) {
		return is_string( $value ) ? trim( $value ) : $value;
	}
}

if ( ! function_exists( 'sanitize_email' ) ) {
	function sanitize_email( $value ) {
		return is_string( $value ) ? trim( $value ) : $value;
	}
}

if ( ! function_exists( 'esc_url_raw' ) ) {
	function esc_url_raw( $value ) {
		return is_string( $value ) ? trim( $value ) : $value;
	}
}

if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $value ) {
		return $value;
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $value ) {
		return json_encode( $value );
	}
}

if ( ! function_exists( 'is_wp_error' ) ) {
	function is_wp_error( $thing ) {
		return $thing instanceof WP_Error;
	}
}

if ( ! class_exists( 'WP_Error' ) ) {
	class WP_Error {
		private $code;
		private $message;

		public function __construct( $code = '', $message = '', $data = null ) {
			$this->code    = $code;
			$this->message = $message;
		}

		public function get_error_code() {
			return $this->code;
		}

		public function get_error_message() {
			return $this->message;
		}
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value ) {
		return $value;
	}
}

if ( ! function_exists( '__' ) ) {
	function __( $text ) {
		return $text;
	}
}

if ( ! function_exists( 'add_action' ) ) {
	function add_action() {}
}

if ( ! function_exists( 'wc_get_order' ) ) {
	function wc_get_order( $id ) {
		return $GLOBALS['tinker_test_orders'][ $id ] ?? false;
	}
}

if ( ! class_exists( 'WC_Payment_Gateway' ) ) {
	class WC_Payment_Gateway {
		public $id;
		public $plugin_id = 'woocommerce_';
		public $settings  = array();
		public $icon;
		public $method_title;
		public $method_description;
		public $has_fields;
		public $supports;
		public $form_fields;
		public $title;
		public $description;
		public $enabled;

		public function init_settings() {}

		public function get_option( $key, $default = '' ) {
			return $this->settings[ $key ] ?? $default;
		}
	}
}

class FakeOrder {
	public $meta = array();
	public $notes = array();
	public $saved = 0;

	public function __construct( private int $id, private int $refunds = 0 ) {}

	public function get_id() {
		return $this->id;
	}

	public function get_refunds() {
		return array_fill( 0, $this->refunds, 'refund' );
	}

	public function get_meta( $key ) {
		return $this->meta[ $key ] ?? '';
	}

	public function update_meta_data( $key, $value ) {
		$this->meta[ $key ] = $value;
	}

	public function save() {
		++$this->saved;
	}

	public function add_order_note( $note ) {
		$this->notes[] = $note;
	}
}

require_once dirname( __DIR__ ) . '/includes/class-tinker-logger.php';
require_once dirname( __DIR__ ) . '/includes/class-tinker-client.php';
require_once dirname( __DIR__ ) . '/includes/class-wc-gateway-tinker.php';
