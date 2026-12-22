<?php
/**
 * Bundled SDK resources over WordPress HTTP; all requests stay in FakeHttp.
 *
 * @package Assinafy\WP
 */

declare(strict_types=1);

namespace Assinafy\WP\Tests\Unit;

use Assinafy\SDK\AssinafyClient;
use Assinafy\SDK\Resources\AccountResource;
use Assinafy\SDK\Resources\AssignmentResource;
use Assinafy\SDK\Resources\ContractResource;
use Assinafy\SDK\Resources\DocumentRetentionResource;
use Assinafy\SDK\Resources\EmbeddedSigningResource;
use Assinafy\SDK\Resources\EnvelopeResource;
use Assinafy\SDK\Resources\SignerDocumentResource;
use Assinafy\SDK\Resources\SignerSessionResource;
use Assinafy\SDK\Resources\TeamResource;
use Assinafy\SDK\Resources\UserResource;
use Assinafy\WP\Http\WpHttpClient;
use Assinafy\WP\Tests\Unit\Support\FakeHttp;
use Assinafy\WP\Tests\Unit\Support\TransportTestCase;

/** @covers \Assinafy\WP\Http\WpHttpClient */
final class SdkTransportTest extends TransportTestCase {

	/** @return array<string, array> Resource, method, arguments, verb, path, body. */
	public static function workspace_operations(): array {
		$send_at  = time() + 2 * HOUR_IN_SECONDS;
		$document = array(
			'id'         => 'document-id',
			'signer_ids' => array( 'signer-id' ),
		);
		$envelope = array(
			'name'      => 'Agreement',
			'signers'   => array( array( 'id' => 'signer-id' ) ),
			'documents' => array( $document ),
		);
		return array(
			'retention period'           => array( 'retention', 'getPeriod', array(), 'GET', 'document-retention', null ),
			'set retention'              => array( 'retention', 'setPeriod', array( 'P12M' ), 'PUT', 'document-retention', array( 'period' => 'P12M' ) ),
			'disable retention'          => array( 'retention', 'setPeriod', array( null ), 'PUT', 'document-retention', array( 'period' => null ) ),
			'hidden documents'           => array( 'retention', 'hidden', array(), 'GET', 'document-retention/hidden?page=1&per-page=20', null ),
			'restore document'           => array( 'retention', 'restore', array( 'document-id' ), 'PUT', 'document-retention/hidden/document-id/restore', null ),
			'teams'                      => array( 'teams', 'list', array(), 'GET', 'teams', null ),
			'create team'                => array(
				'teams',
				'create',
				array( 'Legal', 'sender' ),
				'POST',
				'teams',
				array(
					'name'       => 'Legal',
					'visibility' => 'sender',
				),
			),
			'update team'                => array( 'teams', 'update', array( 'team-id', array( 'name' => 'Legal' ) ), 'PUT', 'teams/team-id', array( 'name' => 'Legal' ) ),
			'delete team'                => array( 'teams', 'delete', array( 'team-id', '' ), 'DELETE', 'teams/team-id?team_id=', null ),
			'add members'                => array( 'teams', 'addMembers', array( 'team-id', array( 'user-id' ) ), 'POST', 'teams/team-id/members', array( 'user_ids' => array( 'user-id' ) ) ),
			'remove member'              => array( 'teams', 'removeMember', array( 'team-id', 'user-id' ), 'DELETE', 'teams/team-id/members/user-id', null ),
			'move team contents'         => array( 'teams', 'moveContents', array( 'team-id', null ), 'PUT', 'teams/team-id/move', array( 'team_id' => null ) ),
			'template team'              => array( 'templates', 'moveToTeam', array( 'template-id', 'team-id' ), 'PUT', 'templates/template-id/team', array( 'team_id' => 'team-id' ) ),
			'envelope team'              => array( 'envelopes', 'moveToTeam', array( 'envelope-id', 'team-id' ), 'PUT', 'envelopes/envelope-id/team', array( 'team_id' => 'team-id' ) ),
			'identity'                   => array( 'accounts', 'identity', array(), 'GET', 'customer', null ),
			'update identity'            => array( 'accounts', 'updateIdentity', array( array( 'name' => 'Example' ) ), 'PUT', 'customer', array( 'name' => 'Example' ) ),
			'envelope list'              => array( 'envelopes', 'list', array(), 'GET', 'envelopes?page=1&per-page=20', null ),
			'envelope get'               => array( 'envelopes', 'get', array( 'envelope-id' ), 'GET', 'envelopes/envelope-id', null ),
			'envelope create'            => array( 'envelopes', 'create', array( $envelope, 'request-key' ), 'POST', 'envelopes', $envelope ),
			'envelope estimate'          => array( 'envelopes', 'estimateCost', array( $envelope ), 'POST', 'envelopes/estimate-cost', $envelope ),
			'envelope update'            => array( 'envelopes', 'update', array( 'envelope-id', array( 'message' => null ) ), 'PATCH', 'envelopes/envelope-id', array( 'message' => null ) ),
			'envelope delete'            => array( 'envelopes', 'delete', array( 'envelope-id' ), 'DELETE', 'envelopes/envelope-id', null ),
			'envelope activities'        => array( 'envelopes', 'activities', array( 'envelope-id' ), 'GET', 'envelopes/envelope-id/activities?page=1&per-page=20&sort=-id', null ),
			'envelope cancel'            => array( 'envelopes', 'cancel', array( 'envelope-id' ), 'PUT', 'envelopes/envelope-id/cancel', null ),
			'envelope resend'            => array( 'envelopes', 'resend', array( 'envelope-id', 'signer-id' ), 'PUT', 'envelopes/envelope-id/signers/signer-id/resend', null ),
			'envelope add document'      => array( 'envelopes', 'addDocument', array( 'envelope-id', $document ), 'POST', 'envelopes/envelope-id/documents', $document ),
			'envelope remove document'   => array( 'envelopes', 'removeDocument', array( 'envelope-id', 'document-id' ), 'DELETE', 'envelopes/envelope-id/documents/document-id', null ),
			'envelope reminder estimate' => array( 'envelopes', 'estimateResendCost', array( 'envelope-id', 'signer-id' ), 'POST', 'envelopes/envelope-id/signers/signer-id/estimate-resend-cost', null ),
			'envelope schedule'          => array( 'envelopes', 'schedule', array( $envelope, $send_at ), 'POST', 'scheduled-sends', $envelope + array( 'send_at' => $send_at ) ),
			'usage'                      => array( 'accounts', 'usage', array(), 'GET', 'usage', null ),
			'notification policy'        => array( 'accounts', 'notificationPolicy', array(), 'GET', 'notification-policy', null ),
			'update notification policy' => array( 'accounts', 'updateNotificationPolicy', array( array( 'owners_receive_all' => false ) ), 'PUT', 'notification-policy', array( 'owners_receive_all' => false ) ),
			'origins'                    => array( 'accounts', 'embedOrigins', array(), 'GET', 'embed-origins', null ),
			'add origin'                 => array( 'accounts', 'addEmbedOrigin', array( 'https://example.com' ), 'POST', 'embed-origins', array( 'origin' => 'https://example.com' ) ),
			'update origin'              => array( 'accounts', 'updateEmbedOrigin', array( 'origin-id', 'https://example.com' ), 'PUT', 'embed-origins/origin-id', array( 'origin' => 'https://example.com' ) ),
			'delete origin'              => array( 'accounts', 'deleteEmbedOrigin', array( 'origin-id' ), 'DELETE', 'embed-origins/origin-id', null ),
			'test webhook'               => array( 'webhooks', 'testEndpoint', array( 'endpoint-id' ), 'POST', 'webhooks/endpoints/endpoint-id/test', null ),
		);
	}

	/** @return array<string, array> Resource, method, arguments, verb, path, body. */
	public static function document_operations(): array {
		$send_at = time() + 2 * HOUR_IN_SECONDS;
		return array(
			'document retention'           => array( 'retention', 'get', array( 'document-id' ), 'GET', 'documents/document-id/retention', null ),
			'keep document'                => array( 'retention', 'keep', array( 'document-id' ), 'PUT', 'documents/document-id/retention/keep', null ),
			'assignment reminder estimate' => array( 'assignments', 'estimateResendCost', array( 'document-id', 'assignment-id', 'signer-id' ), 'POST', 'documents/document-id/assignments/assignment-id/signers/signer-id/estimate-resend-cost', null ),
			'whatsapp history'             => array( 'assignments', 'whatsappNotifications', array( 'document-id', 'assignment-id' ), 'GET', 'documents/document-id/assignments/assignment-id/whatsapp-notifications', null ),
			'assignment schedule'          => array(
				'assignments',
				'schedule',
				array( 'document-id', array( array( 'id' => 'signer-id' ) ), $send_at ),
				'POST',
				'documents/document-id/scheduled-sends',
				array(
					'method'  => 'virtual',
					'signers' => array( array( 'id' => 'signer-id' ) ),
					'send_at' => $send_at,
				),
			),
			'signer capacities'            => array( 'assignments', 'signerCapacities', array( 'document-id' ), 'GET', 'documents/document-id/signer-capacities', null ),
			'notification history'         => array( 'assignments', 'notificationHistory', array( 'document-id' ), 'GET', 'documents/document-id/notification-history', null ),
		);
	}

	/**
	 * @dataProvider workspace_operations
	 * @dataProvider document_operations
	 * @param array<mixed> $arguments SDK arguments.
	 * @param array<mixed>|null $body Expected JSON body.
	 */
	public function test_resource_operation( string $accessor, string $method, array $arguments, string $verb, string $path, ?array $body ): void {
		foreach ( array( null, 'test-workspace-token' ) as $token ) {
			$config = $this->config( $token );
			$client = new AssinafyClient( $config, new WpHttpClient( $config ) );
			FakeHttp::queue( 200, '{"status":200,"message":"","data":[]}' );
			$client->$accessor()->$method( ...$arguments );
			$request = FakeHttp::last();
			$this->assertSame( $verb, $request['args']['method'] );
			$prefix = str_starts_with( $path, 'documents/' ) ? '/' : '/accounts/' . self::ACCOUNT_ID . '/';
			$this->assertSame( $config->getBaseUrl() . $prefix . $path, $request['url'] );
			$this->assertSame( $body, json_decode( (string) ( $request['args']['body'] ?? '' ), true ) );
			$headers = FakeHttp::last_headers();
			$this->assertSame( null === $token ? self::API_KEY : 'Bearer ' . $token, $headers[ null === $token ? 'x-api-key' : 'authorization' ] );
			if ( 'envelopes' === $accessor && 'create' === $method ) {
				$this->assertSame( 'request-key', $headers['idempotency-key'] );
			}
		}
	}

	/** Assignment creation forwards the current reminder and copy-recipient field names unchanged. */
	public function test_assignment_creation_uses_current_request_fields(): void {
		$config = $this->config();
		$client = new AssinafyClient( $config, new WpHttpClient( $config ) );
		FakeHttp::queue( 200, '{"status":200,"message":"","data":{"id":"assignment-id"}}' );

		$client->assignments()->create(
			'document-id',
			array( array( 'id' => 'signer-id' ) ),
			AssignmentResource::METHOD_VIRTUAL,
			array(
				'copy_receiver_ids'     => array( 'copy-signer-id' ),
				'reminder'              => 'weekly',
				'require_scroll_to_end' => true,
			)
		);

		$this->assertSame(
			array(
				'method'                => 'virtual',
				'signers'               => array( array( 'id' => 'signer-id' ) ),
				'copy_receiver_ids'     => array( 'copy-signer-id' ),
				'reminder'              => 'weekly',
				'require_scroll_to_end' => true,
			),
			json_decode( (string) FakeHttp::last()['args']['body'], true )
		);
	}

	/** Team uploads and transfers use multipart and JSON respectively. */
	public function test_document_team_and_guarded_deletion(): void {
		$config = $this->config();
		$client = new AssinafyClient( $config, new WpHttpClient( $config ) );
		$url    = $config->getBaseUrl() . '/documents/document-id';
		FakeHttp::queue( 200, '{"status":200,"data":{"id":"document-id"}}' );
		$client->documents()->upload( dirname( __DIR__ ) . '/fixtures/sample.pdf', 'team-id' );
		$this->assertStringContainsString( "name=\"team_id\"\r\n\r\nteam-id\r\n", FakeHttp::last()['args']['body'] );

		FakeHttp::queue( 200, '{"status":200,"data":{"team_id":null}}' );
		$client->documents()->moveToTeam( 'document-id', null );
		$this->assertSame( 'PUT', FakeHttp::last()['args']['method'] );
		$this->assertSame( $url . '/team', FakeHttp::last()['url'] );
		$this->assertSame( '{"team_id":null}', FakeHttp::last()['args']['body'] );

		FakeHttp::queue( 200, '{"status":200,"data":{"deleted":true}}' );
		$client->documents()->delete( 'document-id', true );
		$this->assertSame( 'DELETE', FakeHttp::last()['args']['method'] );
		$this->assertSame( $url . '?unassigned_only=true', FakeHttp::last()['url'] );
	}

	/** The signer chooses a language independently of the workspace. */
	public function test_signer_language(): void {
		foreach ( array( null, 'test-workspace-token' ) as $token ) {
			$config = $this->config( $token );
			$client = new AssinafyClient( $config, new WpHttpClient( $config ) );
			FakeHttp::queue( 200, '{"status":200,"data":{"language":"en"}}' );
			$this->assertSame( array( 'language' => 'en' ), $client->signerSession()->setLanguage( 'test-code', 'en-US' ) );
			$this->assertSame( 'PUT', FakeHttp::last()['args']['method'] );
			$this->assertSame( $config->getBaseUrl() . '/signers/language?signer-access-code=test-code', FakeHttp::last()['url'] );
			$this->assertSame( '{"language":"en-US"}', FakeHttp::last()['args']['body'] );
			$this->assertArrayNotHasKey( 'x-api-key', FakeHttp::last_headers() );
			$this->assertArrayNotHasKey( 'authorization', FakeHttp::last_headers() );
		}
	}

	/** Signers can stop automatic reminders without exposing workspace credentials. */
	public function test_signer_reminder_opt_out_is_isolated_from_the_workspace(): void {
		$config = $this->config();
		$client = new AssinafyClient( $config, new WpHttpClient( $config ) );
		FakeHttp::queue( 200, '{"status":200,"message":"","data":[]}' );

		$this->assertSame( array(), $client->signerSession()->stopReminders( 'test-code' ) );
		$this->assertSame( 'PUT', FakeHttp::last()['args']['method'] );
		$this->assertSame( $config->getBaseUrl() . '/signers/stop-reminders?signer-access-code=test-code', FakeHttp::last()['url'] );
		$this->assertArrayNotHasKey( 'x-api-key', FakeHttp::last_headers() );
		$this->assertArrayNotHasKey( 'authorization', FakeHttp::last_headers() );
	}

	/** Personal notification settings keep an explicit user token separate from workspace credentials. */
	public function test_user_notification_and_push_preferences_authentication(): void {
		$config = $this->config();
		$client = new AssinafyClient( $config, new WpHttpClient( $config ) );
		foreach ( array(
			array( 'notificationPreferences', array(), 'GET', 'notification-preferences', null ),
			array(
				'updateNotificationPreferences',
				array(
					array(
						'DocumentCompleted' => false,
						'PlanLimitNear'     => true,
						'PlanLimitReached'  => false,
					),
				),
				'PUT',
				'notification-preferences',
				array(
					'DocumentCompleted' => false,
					'PlanLimitNear'     => true,
					'PlanLimitReached'  => false,
				),
			),
			array( 'pushPreferences', array(), 'GET', 'push-preferences', null ),
			array( 'updatePushPreferences', array( array( 'SignerViewed' => false ) ), 'PUT', 'push-preferences', array( 'SignerViewed' => false ) ),
		) as [ $method, $arguments, $verb, $path, $body ] ) {
			foreach ( array( null, 'explicit-user-token' ) as $token ) {
				FakeHttp::queue( 200, '{"status":200,"message":"","data":[]}' );
				$client->users()->$method( ...array_merge( $arguments, array( $token ) ) );
				$request = FakeHttp::last();
				$this->assertSame( $verb, $request['args']['method'] );
				$this->assertSame( $config->getBaseUrl() . '/users/self/' . $path, $request['url'] );
				$this->assertSame( $body, json_decode( (string) ( $request['args']['body'] ?? '' ), true ) );
				$headers = FakeHttp::last_headers();
				$this->assertSame( null === $token ? self::API_KEY : 'Bearer ' . $token, $headers[ null === $token ? 'x-api-key' : 'authorization' ] );
				$this->assertArrayNotHasKey( null === $token ? 'authorization' : 'x-api-key', $headers );
			}
		}
	}

	/** A bundled SDK upgrade cannot add an unreviewed method to a sensitive resource. */
	public function test_sensitive_sdk_resource_surface_is_explicit(): void {
		$approved = array(
			AccountResource::class           => array( 'addEmbedOrigin', 'create', 'delete', 'deleteEmbedOrigin', 'deleteLogo', 'downloadLogo', 'embedOrigins', 'get', 'identity', 'list', 'notificationPolicy', 'stats', 'theme', 'update', 'updateEmbedOrigin', 'updateIdentity', 'updateNotificationPolicy', 'uploadLogo', 'usage' ),
			AssignmentResource::class        => array( 'create', 'estimateCost', 'estimateResendCost', 'identityVerification', 'identityVerificationImage', 'list', 'notificationHistory', 'previewReplacement', 'replaceSigner', 'resend', 'resetExpiration', 'reviewIdentityVerification', 'schedule', 'signerCapacities', 'whatsappNotifications' ),
			ContractResource::class          => array( 'get', 'list', 'related', 'renew', 'terminate', 'update' ),
			DocumentRetentionResource::class => array( 'get', 'getPeriod', 'hidden', 'keep', 'restore', 'setPeriod' ),
			EmbeddedSigningResource::class   => array( 'createSession', 'exchangeSession' ),
			EnvelopeResource::class          => array( 'activities', 'addDocument', 'cancel', 'create', 'delete', 'download', 'estimateCost', 'estimateResendCost', 'get', 'list', 'moveToTeam', 'removeDocument', 'resend', 'schedule', 'update' ),
			SignerDocumentResource::class    => array( 'current', 'declineMultiple', 'download', 'downloadFromToken', 'downloadOriginal', 'downloadPage', 'downloadThumbnail', 'get', 'list', 'listAsWorkspace', 'resendDownload', 'search', 'searchAsWorkspace', 'signMultiple' ),
			SignerSessionResource::class     => array( 'acceptTerms', 'approve', 'confirmData', 'currentDocument', 'decline', 'downloadSignature', 'handoff', 'identityVerification', 'logo', 'self', 'sendCertifiedCopy', 'setLanguage', 'sign', 'startIdentityVerification', 'stopReminders', 'theme', 'uploadSignature', 'verifyCode', 'workflow' ),
			TeamResource::class              => array( 'addMembers', 'create', 'delete', 'list', 'moveContents', 'removeMember', 'update' ),
			UserResource::class              => array( 'get', 'notificationPreferences', 'pushPreferences', 'stats', 'updateNotificationPreferences', 'updatePushPreferences' ),
		);

		foreach ( $approved as $class => $expected ) {
			$actual = array_map(
				static fn( \ReflectionMethod $method ): string => $method->getName(),
				array_filter(
					( new \ReflectionClass( $class ) )->getMethods( \ReflectionMethod::IS_PUBLIC ),
					static fn( \ReflectionMethod $method ): bool => $method->getDeclaringClass()->getName() === $class
				)
			);
			sort( $actual );
			sort( $expected );
			$this->assertSame( $expected, $actual, $class . ' changed; classify and regression-test every new public method.' );
		}
	}

	/** The bundled SDK must not regain user login, MFA, password or API-key management. */
	public function test_removed_credential_management_surface_stays_absent(): void {
		$this->assertFalse( method_exists( AssinafyClient::class, 'auth' ) );
		$this->assertFalse( class_exists( 'Assinafy\\SDK\\Resources\\AuthResource' ) );
		foreach ( array( 'apiKeys', 'createApiKey', 'revokeApiKey', 'mfaMethods', 'startTotpEnrollment', 'confirmTotpEnrollment', 'regenerateRecoveryCodes', 'removeMfaMethod' ) as $method ) {
			$this->assertFalse( method_exists( UserResource::class, $method ), $method . ' must remain managed in the Assinafy app.' );
		}
	}

	/** ZIP artifacts must remain bytes, including NULs, through the native transport. */
	public function test_envelope_download_preserves_binary(): void {
		$config = $this->config();
		$client = new AssinafyClient( $config, new WpHttpClient( $config ) );
		$bytes  = "PK\x03\x04\x00fixture";
		FakeHttp::queue( 200, $bytes, array( 'Content-Type' => 'application/zip' ) );
		$this->assertSame( $bytes, $client->envelopes()->download( 'envelope-id', 'original' ) );
		$this->assertSame( self::API_KEY, FakeHttp::last_headers()['x-api-key'] );
	}

	/** Embedded session creation is private; exchange forwards only the one-use token. */
	public function test_embedded_session_authentication_boundary(): void {
		$config = $this->config();
		$client = new AssinafyClient( $config, new WpHttpClient( $config ) );
		FakeHttp::queue( 200, '{"status":200,"data":{"url":"https://example.com/embed/token"}}' );
		$this->assertArrayHasKey( 'url', $client->embeddedSigning()->createSession( 'document-id', 'assignment-id', 'signer-id' ) );
		$this->assertSame( self::API_KEY, FakeHttp::last_headers()['x-api-key'] );
		FakeHttp::queue( 200, '{"status":200,"data":{"signer_access_code":"test-code"}}' );
		$result = $client->embeddedSigning()->exchangeSession( 'one-use-token', 'https://example.com' );
		$this->assertSame( 'test-code', $result['signer_access_code'] );
		$this->assertArrayNotHasKey( 'x-api-key', FakeHttp::last_headers() );
		$this->assertArrayNotHasKey( 'authorization', FakeHttp::last_headers() );
		$this->assertSame( array( 'parent_origin' => 'https://example.com' ), json_decode( FakeHttp::last()['args']['body'], true ) );
	}

	/** Continue the public signer flow without adding workspace credentials. */
	public function test_scroll_confirmation_and_pades_delivery(): void {
		$config = $this->config();
		$client = new AssinafyClient( $config, new WpHttpClient( $config ) );
		$base   = $config->getBaseUrl() . '/';
		$query  = '?signer-access-code=test-code&scrolled_to_end=true';
		FakeHttp::queue( 200, '{"status":200,"data":[]}' );
		$client->signerSession()->sign( 'document-id', 'assignment-id', 'test-code', array(), true );
		$this->assertSame( $base . 'documents/document-id/assignments/assignment-id' . $query, FakeHttp::last()['url'] );
		$this->assertArrayNotHasKey( 'x-api-key', FakeHttp::last_headers() );

		FakeHttp::queue( 200, '{"status":200,"data":[]}' );
		$client->signerDocuments()->signMultiple( 'test-code', array( 'document-id' ), true );
		$this->assertSame( $base . 'signers/documents/sign-multiple' . $query, FakeHttp::last()['url'] );
		$this->assertArrayNotHasKey( 'x-api-key', FakeHttp::last_headers() );

		FakeHttp::queue( 200, '%PDF-fixture', array( 'Content-Type' => 'application/pdf' ) );
		$this->assertSame( '%PDF-fixture', $client->signerDocuments()->downloadFromToken( 'copy-token', true ) );
		$this->assertSame( $base . 'signers/downloads/copy-token/pades', FakeHttp::last()['url'] );
		$this->assertArrayNotHasKey( 'x-api-key', FakeHttp::last_headers() );
	}

	/** Signer document reads use the access code without workspace credentials. */
	public function test_signer_document_read_and_renders_are_isolated_from_the_workspace(): void {
		$config = $this->config();
		$client = new AssinafyClient( $config, new WpHttpClient( $config ) );
		$base   = $config->getBaseUrl() . '/';
		$query  = '?signer-access-code=test-code';

		FakeHttp::queue( 200, '{"status":200,"message":"","data":{"id":"document-id"}}' );
		$this->assertSame( 'document-id', $client->signerDocuments()->get( 'document-id', 'test-code' )['id'] );
		$this->assertSame( $base . 'documents/document-id' . $query, FakeHttp::last()['url'] );
		$this->assertArrayNotHasKey( 'x-api-key', FakeHttp::last_headers() );
		$this->assertArrayNotHasKey( 'authorization', FakeHttp::last_headers() );

		foreach (
			array(
				array( 'downloadOriginal', array( 'document-id', 'test-code' ), 'documents/document-id/download/original', '%PDF-fixture', 'application/pdf' ),
				array( 'downloadThumbnail', array( 'document-id', 'test-code' ), 'documents/document-id/thumbnail', 'thumbnail-bytes', 'image/png' ),
				array( 'downloadPage', array( 'document-id', 'page-id', 'test-code' ), 'documents/document-id/pages/page-id/download', 'page-bytes', 'image/png' ),
			) as $operation
		) {
			list( $method, $arguments, $path, $bytes, $content_type ) = $operation;
			FakeHttp::queue( 200, $bytes, array( 'Content-Type' => $content_type ) );
			$this->assertSame( $bytes, $client->signerDocuments()->$method( ...$arguments ) );
			$this->assertSame( $base . $path . $query, FakeHttp::last()['url'] );
			$this->assertArrayNotHasKey( 'x-api-key', FakeHttp::last_headers() );
			$this->assertArrayNotHasKey( 'authorization', FakeHttp::last_headers() );
		}
	}
}
