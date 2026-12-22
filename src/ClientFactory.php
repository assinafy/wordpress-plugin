<?php
/**
 * Assinafy API client construction.
 *
 * @package Assinafy\WP
 */

declare(strict_types=1);

namespace Assinafy\WP;

defined( 'ABSPATH' ) || exit;

use Assinafy\SDK\AssinafyClient;
use Assinafy\SDK\Configuration;
use Assinafy\WP\Http\WpHttpClient;
use WP_Error;

/**
 * Builds and memoises the SDK client.
 *
 * This is the plugin's only construction site for `AssinafyClient`. The SDK's static
 * factories (`create()`, `fromArray()`, `forAuth()`, `forBearer()`) all fall back to the
 * bundled Guzzle transport, and Guzzle is not installed — the plugin replaces it with
 * `WpHttpClient`. Calling one of them is therefore a fatal error, not a style choice.
 *
 * The base URL is derived from the environment setting and never from user input:
 * `Configuration` rejects a non-HTTPS base URL outright unless the host is loopback, and a
 * free-text field is an invitation to point a credentialled request at another origin.
 */
final class ClientFactory {

	/**
	 * Memoised client for this request.
	 */
	private ?AssinafyClient $client = null;

	/**
	 * Why the last `client()` call returned null, when that reason is worth showing.
	 */
	private ?WP_Error $error = null;

	/**
	 * @param Credentials $credentials Credential store.
	 * @param Log         $log         Plugin event log.
	 */
	public function __construct(
		private readonly Credentials $credentials,
		private readonly Log $log
	) {
	}

	/**
	 * The configured client, or null when the plugin has no usable credentials.
	 *
	 * Callers must handle null. Missing credentials are an ordinary state — the plugin is
	 * installed but not yet set up — and must not fatal a page load.
	 */
	public function client(): ?AssinafyClient {
		if ( null !== $this->client ) {
			return $this->client;
		}

		$this->error = null;

		$oauth_mode = $this->credentials->uses_oauth();
		$credential = $this->credential();
		if ( $credential instanceof WP_Error ) {
			$this->error = $credential;

			return null;
		}

		$account_id = $this->credentials->account_id();
		if ( '' === $credential || '' === $account_id ) {
			return null;
		}
		try {
			$config = $oauth_mode
				? Configuration::forBearer( $credential, $account_id, $this->base_url(), 30, 10 )
				: new Configuration( $credential, $account_id, $this->base_url(), 30, 10 );

			$this->client = new AssinafyClient( $config, new WpHttpClient( $config, null, $oauth_mode ? $this->renewal( $credential, $account_id ) : null ) );
		} catch ( \Throwable $e ) {
			$this->error = new WP_Error( 'assinafy_client_unavailable', $e->getMessage() );

			$this->log->add(
				'client_unavailable',
				array(
					'error' => $e->getMessage(),
					'type'  => get_debug_type( $e ),
				)
			);

			return null;
		}

		return $this->client;
	}

	/** @return string|WP_Error Active credential. */
	private function credential(): string|WP_Error {
		if ( ! $this->credentials->uses_oauth() ) {
			return $this->credentials->api_key();
		}

		return ( new OAuthTokens( $this->credentials ) )->access_token();
	}

	/**
	 * OAuth: when the API answers 401, refresh once. Later calls in this request build a new
	 * client with the result.
	 *
	 * @param string $rejected Access token this client sends.
	 * @param string $account_id Workspace that originated the request.
	 * @return \Closure(): (string|WP_Error)
	 */
	private function renewal( #[\SensitiveParameter] string $rejected, string $account_id ): \Closure {
		return function () use ( $rejected, $account_id ): string|WP_Error {
			$this->reset();
			if ( ! $this->credentials->uses_oauth() || $this->credentials->account_id() !== $account_id ) {
				return '';
			}

			return ( new OAuthTokens( $this->credentials ) )->access_token( $rejected );
		};
	}

	/**
	 * The reason the last `client()` call failed, or null when it simply is not configured.
	 */
	public function error(): ?WP_Error {
		return $this->error;
	}

	/**
	 * The API base URL for the selected environment.
	 */
	public function base_url(): string {
		return 'sandbox' === (string) Settings::get( Settings::OPTION_ENVIRONMENT )
			? Configuration::SANDBOX_BASE_URL
			: Configuration::DEFAULT_BASE_URL;
	}

	/**
	 * Drop the memoised client so a credential or environment change takes effect
	 * within the same request that saved it.
	 */
	public function reset(): void {
		$this->client = null;
		$this->error  = null;
	}
}
