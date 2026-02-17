<?php
/**
 * Minimal WordPress stubs for static analysis.
 */

if ( ! function_exists( 'add_action' ) ) {
	/**
	 * @param string   $hook_name Hook name.
	 * @param callable $callback Callback.
	 * @param int      $priority Priority.
	 * @param int      $accepted_args Accepted args.
	 * @return true
	 */
	function add_action( $hook_name, $callback, $priority = 10, $accepted_args = 1 ) {
		return true;
	}
}

if ( ! function_exists( 'register_rest_route' ) ) {
	/**
	 * @param string $route_namespace Namespace.
	 * @param string $route Route.
	 * @param array  $args Args.
	 * @param bool   $override Override.
	 * @return true
	 */
	function register_rest_route( $route_namespace, $route, $args = array(), $override = false ) {
		return true;
	}
}

if ( ! class_exists( 'WP_REST_Server' ) ) {
	class WP_REST_Server {
		const CREATABLE = 'POST';
		const READABLE  = 'GET';
	}
}
