<?php
/**
 * Tinker logger wrapper.
 *
 * @package TinkerPaymentsWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Handles plugin logging with secret redaction.
 */
class Tinker_Logger {

	/**
	 * Logger source.
	 *
	 * @var string
	 */
	protected $source = 'tinker-payments';

	/**
	 * Log a debug message.
	 *
	 * @param string $message Message.
	 * @param bool   $enabled Whether debug logging is enabled.
	 */
	public function debug( $message, $enabled ) {
		if ( ! $enabled ) {
			return;
		}

		$this->log( 'debug', $message );
	}

	/**
	 * Log an info message.
	 *
	 * @param string $message Message.
	 */
	public function info( $message ) {
		$this->log( 'info', $message );
	}

	/**
	 * Log an error message.
	 *
	 * @param string $message Message.
	 */
	public function error( $message ) {
		$this->log( 'error', $message );
	}

	/**
	 * Emit a sanitized log line.
	 *
	 * @param string $level   Log level.
	 * @param string $message Message.
	 */
	protected function log( $level, $message ) {
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}

		$sanitized = preg_replace( '/(secret|key|token|signature|credentials|authorization)["\']?\\s*[:=]\\s*["\']?(Bearer\\s+)?[^\\s"\',&]+/i', '$1=[REDACTED]', (string) $message );
		wc_get_logger()->log( $level, $sanitized, array( 'source' => $this->source ) );
	}
}
