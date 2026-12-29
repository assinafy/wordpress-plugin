<?php
/**
 * Assinafy OAuth token exchange, storage, and rotation.
 *
 * @package Assinafy\WP
 */

declare(strict_types=1);

namespace Assinafy\WP;

defined( 'ABSPATH' ) || exit;

use Assinafy\SDK\AssinafyClient;
use Assinafy\SDK\Configuration;
use Assinafy\SDK\Exceptions\ApiException;
use Assinafy\SDK\Exceptions\NetworkException;
use Assinafy\SDK\Resources\OAuthResource;
use Assinafy\WP\Http\WpHttpClient;
use WP_Error;

/** Keeps an OAuth connection current and protects rotating refresh tokens. */
final class OAuthTokens {

	public const OPTION_REFRESH_LOCK = 'assinafy_oauth_refresh_lock';

	/** @param Credentials $credentials Encrypted credential store. */
	public function __construct( private readonly Credentials $credentials ) {
	}

	/**
	 * A current Bearer token, refreshing under a database lock when needed.
	 *
	 * There is no local connection deadline: every refresh returns a refresh token valid for a
	 * new 30 days, and Assinafy answers `invalid_grant` once one has gone unused for 30 days.
	 *
	 * @param string|null $rejected Access token the API just answered 401 for. It is refreshed
	 *                              once, unless another request has already replaced it.
	 * @return string|WP_Error Empty string when no OAuth connection exists.
	 */
	public function access_token( #[\SensitiveParameter] ?string $rejected = null ): string|WP_Error {
		$connection = $this->credentials->oauth_connection();
		if ( ! is_array( $connection ) ) {
			return $connection ?? '';
		}
		$usable = $rejected !== $connection['access_token'];
		if ( $usable && $connection['expires_at'] > time() + 120 ) {
			return $connection['access_token'];
		}

		$lock    = new RefreshLock( $this->credentials );
		$claimed = $lock->claim();
		if ( $claimed instanceof WP_Error ) {
			return $claimed;
		}
		if ( ! $claimed ) {
			return $usable && $connection['expires_at'] > time() + 15 ? $connection['access_token'] : self::busy();
		}

		try {
			return $this->refresh_under_lock( $rejected, $lock, $connection['account_id'] );
		} finally {
			$lock->release();
		}
	}

	/**
	 * Re-read after locking so a concurrent request cannot reuse a rotated refresh token.
	 *
	 * @param string|null $rejected Access token the API answered 401 for, if any.
	 * @param RefreshLock $lock     The lock this request holds.
	 * @param string $account_id Workspace selected before locking.
	 */
	private function refresh_under_lock( #[\SensitiveParameter] ?string $rejected, RefreshLock $lock, string $account_id ): string|WP_Error {
		$snapshot = $this->credentials->fresh_oauth_connection_snapshot();
		if ( ! is_array( $snapshot ) ) {
			return $snapshot ?? '';
		}
		$latest = $snapshot['connection'];
		if ( $account_id !== $latest['account_id'] ) {
			return self::changed();
		}
		if ( $rejected !== $latest['access_token'] && $latest['expires_at'] > time() + 120 ) {
			return $latest['access_token'];
		}
		// Mark the lock before the token leaves: a request that finds it expired never resends it.
		if ( ! $lock->mark( $latest['refresh_token'] ) ) {
			return self::busy();
		}

		try {
			$tokens  = $this->oauth()->refresh( $latest['refresh_token'] );
			$updated = self::updated_tokens( $latest, $tokens );
			if ( ! $this->credentials->replace_oauth_connection( $snapshot['ciphertext'], $updated ) ) {
				return self::changed();
			}

			return $updated['access_token'];
		} catch ( \Throwable $e ) {
			// Releasing the lock removes the mark, so an unspent token can be sent again later.
			if ( self::token_unspent( $e ) ) {
				return new WP_Error( 'assinafy_oauth_retry', __( 'Assinafy could not be reached. Try again shortly.', 'assinafy' ) );
			}

			// A timed-out refresh may have rotated the token. Never replay the old one.
			$lock->drop( $snapshot['ciphertext'] );

			return self::reconnect();
		}
	}

	/**
	 * Only a failure that proves the refresh token was not spent keeps it sendable: one that
	 * happened before the request left, such as DNS, a refused connection or a TLS handshake,
	 * or the token endpoint's 429, which rejects the call before the grant is processed.
	 *
	 * @param \Throwable $e Refresh failure.
	 */
	private static function token_unspent( \Throwable $e ): bool {
		if ( $e instanceof ApiException ) {
			return $e->isRateLimited();
		}

		return $e instanceof NetworkException && false === ( $e->getContext()['request_sent'] ?? null );
	}

	/** The original connection no longer owns the refresh. */
	private static function changed(): WP_Error {
		return new WP_Error( 'assinafy_oauth_changed', __( 'Assinafy was reconnected during renewal. Try again.', 'assinafy' ) );
	}

	/** Another request is refreshing or disconnecting. */
	private static function busy(): WP_Error {
		return new WP_Error( 'assinafy_oauth_refresh_busy', __( 'Assinafy is renewing the connection. Try again shortly.', 'assinafy' ) );
	}

	/** The refresh token may be spent, so only a new authorization can continue. */
	private static function reconnect(): WP_Error {
		return new WP_Error( 'assinafy_oauth_reconnect', __( 'Assinafy needs to be reconnected.', 'assinafy' ) );
	}

	/** @return OAuthResource The SDK flow using WordPress HTTP, never Guzzle. */
	public function oauth(): OAuthResource {
		if ( '' === OAuthConnection::client_id() ) {
			throw new \RuntimeException( 'Assinafy WordPress OAuth client is not registered' );
		}

		$config = Configuration::forPublic();
		return new OAuthResource(
			new WpHttpClient( $config ),
			$config,
			null,
			OAuthConnection::client_id(),
			null,
			static fn( string $origin ): WpHttpClient => new WpHttpClient( Configuration::forPublic( $origin ) )
		);
	}

	/**
	 * Exchange a consent code and store its connection.
	 *
	 * A first connection that cannot be stored is revoked, so no unused grant stays on the account.
	 * A reconnect may share its grant with the stored connection and is left alone.
	 *
	 * @param OAuthResource         $oauth       OAuth client.
	 * @param string                $code        Authorization code.
	 * @param array<string, string> $transaction PKCE transaction.
	 * @throws \Throwable When the exchange or the storage fails.
	 */
	public function connect( OAuthResource $oauth, #[\SensitiveParameter] string $code, #[\SensitiveParameter] array $transaction ): void {
		$first  = null === $this->credentials->oauth_connection();
		$tokens = $oauth->exchangeCode( $code, $transaction );
		try {
			$this->save_tokens( $tokens );
		} catch ( \Throwable $e ) {
			if ( $first ) {
				OAuthConnection::revoke( $oauth, (string) ( $tokens['refresh_token'] ?? '' ), 'oauth_unsaved_grant_revoke_failed' );
			}
			throw $e;
		}
	}

	/** @param array<string, mixed> $tokens Validated exchange result. */
	public function save_tokens( array $tokens ): void {
		$access  = $tokens['access_token'] ?? null;
		$refresh = $tokens['refresh_token'] ?? null;
		$expiry  = $tokens['expires_in'] ?? null;
		$scope   = $tokens['scope'] ?? null;
		if ( ! self::valid_token_response( $tokens ) || ! is_string( $scope ) ) {
			throw new \RuntimeException( 'Assinafy returned incomplete OAuth credentials' );
		}
		self::require_scopes( $scope );
		/** @var string $access */
		/** @var string $refresh */
		/** @var int $expiry */

		$config     = Configuration::forPublic();
		$client     = new AssinafyClient( $config, new WpHttpClient( $config ) );
		$accounts   = $client->accounts()->list( $access );
		$authorized = $accounts['data'] ?? null;
		if ( ! is_array( $authorized ) || 1 !== count( $authorized ) || ! is_array( $authorized[0] ?? null ) ) {
			throw new \RuntimeException( 'Assinafy did not return exactly one authorized workspace' );
		}
		$account_id = $authorized[0]['id'] ?? null;
		if ( ! is_string( $account_id ) || '' === trim( $account_id ) ) {
			throw new \RuntimeException( 'Assinafy returned an invalid authorized workspace' );
		}
		$account_id = trim( $account_id );

		$this->credentials->set_oauth_connection(
			array(
				'account_id'    => $account_id,
				'access_token'  => $access,
				'refresh_token' => $refresh,
				'expires_at'    => time() + $expiry,
				'connected_at'  => time(),
				'scope'         => $scope,
			)
		);
	}

	/**
	 * @param array{account_id: string, access_token: string, refresh_token: string, expires_at: int, connected_at: int, scope: string} $current Stored connection.
	 * @param array<string, mixed> $tokens New token response.
	 * @return array{account_id: string, access_token: string, refresh_token: string, expires_at: int, connected_at: int, scope: string}
	 */
	private static function updated_tokens( array $current, array $tokens ): array {
		if ( ! self::valid_token_response( $tokens ) ) {
			throw new \RuntimeException( 'Assinafy returned incomplete refreshed tokens' );
		}
		/** @var array{access_token: string, refresh_token: string, expires_in: int, scope?: string} $tokens */
		$scope = is_string( $tokens['scope'] ?? null ) ? $tokens['scope'] : $current['scope'];
		self::require_scopes( $scope );

		$current['access_token']  = $tokens['access_token'];
		$current['refresh_token'] = $tokens['refresh_token'];
		$current['expires_at']    = time() + $tokens['expires_in'];
		$current['scope']         = $scope;

		return $current;
	}

	/** @param array<string, mixed> $tokens OAuth token endpoint response. */
	private static function valid_token_response( array $tokens ): bool {
		foreach ( array( 'access_token', 'refresh_token' ) as $field ) {
			if ( ! is_string( $tokens[ $field ] ?? null ) || '' === $tokens[ $field ] ) {
				return false;
			}
		}

		return is_int( $tokens['expires_in'] ?? null ) && $tokens['expires_in'] > 0
			&& is_string( $tokens['token_type'] ?? null ) && 'bearer' === strtolower( $tokens['token_type'] );
	}

	/** @param string $scope Granted access-token scopes, without offline_access. */
	private static function require_scopes( string $scope ): void {
		$required = array( 'account:read', 'documents:read', 'documents:write', 'webhooks:write' );
		if ( array_diff( $required, explode( ' ', trim( $scope ) ) ) ) {
			throw new \RuntimeException( 'Assinafy did not grant all WordPress permissions' );
		}
	}
}
