<?php
/**
 * TLS requirements for one WordPress HTTP request.
 *
 * @package Assinafy\WP
 */

declare(strict_types=1);

namespace Assinafy\WP\Http;

defined( 'ABSPATH' ) || exit;

/**
 * Sends a request with TLS 1.2 or later and certificate verification, whatever site-wide
 * filters say. The hooks live for one request and leave every other URL alone.
 */
final class SecureTransport {

	/**
	 * Send the request.
	 *
	 * @param string               $url  Absolute HTTPS URL.
	 * @param array<string, mixed> $args Transport arguments.
	 * @return array<string, mixed>|\WP_Error Raw `wp_remote_request()` result.
	 */
	public static function request( string $url, #[\SensitiveParameter] array $args ): array|\WP_Error {
		$hooks = self::hooks( $url );
		foreach ( $hooks as $name => $callback ) {
			add_filter( $name, $callback, PHP_INT_MAX, 3 );
		}
		try {
			return wp_remote_request( $url, $args );
		} finally {
			foreach ( $hooks as $name => $callback ) {
				remove_filter( $name, $callback, PHP_INT_MAX );
			}
		}
	}

	/**
	 * The hooks that enforce the requirements on this URL.
	 *
	 * @param string $url Absolute HTTPS URL.
	 * @return array<string, \Closure> Callback by hook name.
	 */
	private static function hooks( string $url ): array {
		$socket_prefix = 'ssl://' . wp_parse_url( $url, PHP_URL_HOST ) . ':';

		return array(
			// `sslverify` is only a default: these two filters run later and can switch it off.
			'http_request_args'                => static fn( $args, $request_url = '' ) => $request_url === $url ? array( 'sslverify' => true ) + (array) $args : $args,
			'https_ssl_verify'                 => static fn( $verify, $request_url = '' ) => $request_url === $url && ! $verify ? ABSPATH . 'wp-includes/certificates/ca-bundle.crt' : $verify,
			// The HTTP API has no minimum-TLS argument.
			'http_api_curl'                    => static function ( $handle, $args, $request_url ) use ( $url ): void {
				if ( $request_url === $url ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.curl_curl_setopt -- `http_api_curl` hands over the raw cURL handle; there is no WordPress wrapper.
					curl_setopt( $handle, CURLOPT_SSLVERSION, CURL_SSLVERSION_TLSv1_2 );
				}
			},
			// Without cURL, the streams transport opens `ssl://host:port`, which PHP lets fall back
			// to TLS 1.0. Its only hook is the socket URI, and `tlsv1.2://` is the strictest one.
			// ponytail: pins exactly TLS 1.2 there (no 1.3); the context is unreachable for a range.
			'requests-fsockopen.remote_socket' => static function ( &$remote_socket ) use ( $socket_prefix ): void {
				if ( is_string( $remote_socket ) && str_starts_with( $remote_socket, $socket_prefix ) ) {
					$remote_socket = 'tlsv1.2://' . substr( $remote_socket, strlen( 'ssl://' ) );
				}
			},
		);
	}
}
