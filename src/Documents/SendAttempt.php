<?php
/**
 * A recoverable upload and assignment attempt.
 *
 * @package Assinafy\WP
 */

declare(strict_types=1);

namespace Assinafy\WP\Documents;

defined( 'ABSPATH' ) || exit;

use Assinafy\SDK\AssinafyClient;
use Assinafy\SDK\Exceptions\ApiException;
use Assinafy\SDK\Exceptions\NetworkException;
use Assinafy\SDK\Resources\AssignmentResource;
use Assinafy\WP\Log;
use WP_Error;

/**
 * Records each irreversible step before moving on to the next one.
 *
 * The SDK composite cannot return the uploaded document when assignment creation throws.
 * Using its public resource methods keeps that document recoverable on this site. A retry
 * re-reads the saved document and only creates an assignment when none exists yet.
 */
final class SendAttempt {

	/**
	 * @param DocumentRecord $records Local mirror.
	 * @param Log $log Plugin log.
	 * @param CostEstimate $cost Affordability check, addressed to the uploaded document.
	 */
	public function __construct( private readonly DocumentRecord $records, private readonly Log $log, private readonly CostEstimate $cost ) {
	}

	/**
	 * Resolve signers, reserve a record, upload, price and assign; resume a saved upload on retry.
	 *
	 * Uses GET/POST /accounts/{id}/signers, POST /accounts/{id}/documents,
	 * POST /documents/{id}/assignments/estimate-cost and POST /documents/{id}/assignments
	 * with the payloads documented on SendService::send(). A retry starts with
	 * GET /documents/{id}; its embedded assignment is authoritative.
	 *
	 * The estimate sits between the upload and the assignment because it is the only place
	 * it can: the route must be addressed to a document that has not been assigned yet, and
	 * the assignment is what spends the allowance, so a refusal here still costs nothing.
	 *
	 * @param AssinafyClient $client Configured client.
	 * @param array{file: string, signers: array<int, array<string, mixed>>, lock: string} $prepared Validated inputs.
	 * @param array<string, mixed> $args Send arguments with resolved message and expiry.
	 * @param int $existing Previously reserved record for this send key, or zero.
	 * @return int|WP_Error Completed record, or an error carrying its recovery post id.
	 */
	public function run( AssinafyClient $client, array $prepared, array $args, int $existing ): int|WP_Error {
		$post_id  = $existing;
		$document = array();
		if ( $existing > 0 && '' !== $this->records->assignment_id( $existing ) ) {
			return $existing;
		}
		try {
			if ( $existing > 0 ) {
				$document = $this->resume( $client, $existing, $prepared['file'] );
			}
			if ( 0 === $existing ) {
				$signers  = $this->resolve_signers( $client, $prepared['signers'] );
				$post_id  = $this->reserve(
					$args,
					$prepared['file'],
					$prepared['lock'],
					$client->getConfig()->getAccountId(),
					$client->getConfig()->getBaseUrl()
				);
				$document = $this->upload( $client, $post_id, $prepared['file'] );
			}

			if ( empty( $document['assignment']['id'] ) ) {
				$refusal = $this->cost->refusal( $prepared['signers'], (string) $document['id'] );
				if ( null !== $refusal ) {
					$this->records->set_last_error( $post_id, $refusal->get_error_message() );
					$refusal->add_data( array( 'post_id' => $post_id ) );
					return $refusal;
				}
				$signers              ??= $this->resolve_signers( $client, $prepared['signers'] );
				$document['assignment'] = $this->assign( $client, (string) $document['id'], $signers, $args, $prepared['lock'] );
			}

			$this->save( $post_id, $document );
			$this->log->add(
				'sent',
				array(
					'post_id'     => $post_id,
					'document_id' => $document['id'],
					'signers'     => count( $prepared['signers'] ),
				)
			);
			return $post_id;
		} catch ( \Throwable $e ) {
			if ( $post_id > 0 ) {
				$this->records->set_last_error( $post_id, $e->getMessage() );
			}
			$this->log->add(
				'send_failed',
				array(
					'post_id' => $post_id,
					'error'   => $e->getMessage(),
					'type'    => get_debug_type( $e ),
				)
			);
			return new WP_Error( 'assinafy_send_failed', $e->getMessage(), array( 'post_id' => $post_id ) );
		}
	}

	/**
	 * Whether a failure proves that no document was created: the API refused the request, or it
	 * never left this server. Timeouts and server errors leave the outcome unknown.
	 */
	private static function was_refused( ApiException|NetworkException $e ): bool {
		return $e instanceof ApiException
			? 4 === intdiv( $e->getStatusCode(), 100 ) && 408 !== $e->getStatusCode()
			: false === ( $e->getContext()['request_sent'] ?? null );
	}

	/**
	 * Store the assigned document, even after a refresh saved a newer unassigned copy of it.
	 *
	 * @param int $post_id Reserved mirror.
	 * @param array<string, mixed> $document Document with its assignment.
	 */
	private function save( int $post_id, array $document ): void {
		$this->records->hydrate_from_api( $post_id, $document );
		if ( '' === $this->records->assignment_id( $post_id ) ) {
			unset( $document['updated_at'] );
			$this->records->hydrate_from_api( $post_id, $document );
		}
		$this->records->set_last_error( $post_id, '' );
	}

	/**
	 * Upload once and save its identity before requesting any signatures.
	 *
	 * @param AssinafyClient $client Configured client.
	 * @param int $post_id Reserved mirror.
	 * @param string $file Validated PDF path.
	 * @return array<string, mixed> Uploaded document.
	 * @throws \RuntimeException When the remote id cannot be preserved.
	 */
	private function upload( AssinafyClient $client, int $post_id, string $file ): array {
		$this->records->set_upload_refused( $post_id, false );
		try {
			$document = $client->documents()->upload( $file );
		} catch ( ApiException | NetworkException $e ) {
			$this->records->set_upload_refused( $post_id, self::was_refused( $e ) );
			throw $e;
		}
		$this->assert_uploaded( $document );
		StatusSync::assert_document( $document, $document['id'], $client->getConfig()->getAccountId() );
		$this->records->hydrate_from_api( $post_id, $document );
		if ( $this->records->document_id( $post_id ) !== $document['id'] ) {
			$this->log->add(
				'send_orphaned',
				array(
					'post_id'     => $post_id,
					'document_id' => $document['id'],
				)
			);
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Translate the user-facing error here; consumers escape it when displaying HTML.
			throw new \RuntimeException( __( 'The uploaded document id could not be saved. Check the Assinafy account before retrying.', 'assinafy' ) );
		}
		return $document;
	}

	/**
	 * Create the document's single virtual assignment and verify its receipt.
	 *
	 * The durable send key travels as `Idempotency-Key`, so repeating a request whose response
	 * was lost returns the assignment already created and charges nothing.
	 *
	 * @param AssinafyClient $client Configured client.
	 * @param string $document_id Saved document id.
	 * @param array<int, array<string, mixed>> $signers Resolved assignment signers.
	 * @param array<string, mixed> $args Send arguments.
	 * @param string $key Durable send key.
	 * @return array<string, mixed> Created assignment.
	 * @throws \UnexpectedValueException When the assignment cannot be matched to this upload.
	 */
	private function assign( AssinafyClient $client, string $document_id, array $signers, array $args, string $key ): array {
		$assignment = $client->assignments()->create(
			$document_id,
			$signers,
			AssignmentResource::METHOD_VIRTUAL,
			array_filter( array_intersect_key( $args, array_flip( array( 'message', 'expires_at' ) ) ), static fn( $value ): bool => null !== $value ),
			$key
		);
		StatusSync::assert_assignment( $assignment, $document_id );
		return $assignment;
	}

	/**
	 * Find an exact email match or create a new workspace contact.
	 *
	 * @param array<string, mixed> $signer Normalized signer.
	 * @return array<string, mixed> Workspace contact.
	 * @throws \UnexpectedValueException When the requested WhatsApp number differs.
	 */
	private function contact( AssinafyClient $client, array $signer ): array {
		$email = $signer['email'] ?? null;
		$phone = $signer['whatsapp_phone_number'] ?? null;
		$found = null === $email ? null : $client->signers()->findByEmail( $email );
		if ( null === $found ) {
			$found = $client->signers()->create( $signer['full_name'], $email, $phone );
		} elseif ( AssignmentResource::VERIFICATION_WHATSAPP === $signer['verification_method']
			&& ( $found['whatsapp_phone_number'] ?? null ) !== $phone ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Consumers escape the translated message at display time.
			throw new \UnexpectedValueException( __( 'The WhatsApp number does not match the signer found by email. Check the contact in Assinafy before sending.', 'assinafy' ) );
		}
		return $found;
	}

	/**
	 * Resolve identities before uploading, using the SDK's exact paginated email lookup.
	 *
	 * GET /accounts/{id}/signers?search={email} returns a list of signer objects; if absent,
	 * POST /accounts/{id}/signers receives {full_name,email?,whatsapp_phone_number?} and
	 * returns the created signer. Assignment rows retain id and signing options only.
	 *
	 * @param AssinafyClient $client Configured client.
	 * @param array<int, array<string, mixed>> $signers Normalized rows.
	 * @return array<int, array<string, mixed>> Assignment signers.
	 * @throws \UnexpectedValueException When a signer response carries no usable id.
	 */
	private function resolve_signers( AssinafyClient $client, array $signers ): array {
		$resolved = array();
		$seen     = array();
		foreach ( $signers as $signer ) {
			$id = $signer['id'] ?? $this->contact( $client, $signer )['id'] ?? null;
			if ( ! is_string( $id ) || ! DocumentRecord::is_valid_id( $id ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Consumers escape the translated message at display time.
				throw new \UnexpectedValueException( __( 'Assinafy returned no valid signer id.', 'assinafy' ) );
			}
			$key = strtolower( $id );
			if ( isset( $seen[ $key ] ) && ( ! $seen[ $key ] || ! isset( $signer['id'] ) ) ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- The eventual UI consumer escapes this translated failure.
				throw new \UnexpectedValueException( __( 'Signers must resolve to unique Assinafy contacts.', 'assinafy' ) );
			}
			if ( ! isset( $seen[ $key ] ) ) {
				IdentitySigner::assert_eligible( $client, $signer, $id );
				$seen[ $key ] = isset( $signer['id'] );
			}
			$resolved[] = array( 'id' => $id ) + array_intersect_key( $signer, array_flip( array( 'verification_method', 'notification_methods', 'step', 'sign_as', 'embedded' ) ) );
		}
		return $resolved;
	}

	/**
	 * A saved upload is reused even after the transient expires or was evicted. One known to have
	 * created no document runs again.
	 *
	 * @param AssinafyClient $client Configured client.
	 * @param int $post_id Reserved local record.
	 * @param string $file Validated PDF path.
	 * @return array<string, mixed> Authoritative document, with its assignment when present.
	 * @throws \RuntimeException When the upload outcome is unknown.
	 */
	private function resume( AssinafyClient $client, int $post_id, string $file ): array {
		if ( $this->records->is_upload_refused( $post_id ) ) {
			return $this->upload( $client, $post_id, $file );
		}
		$document_id = $this->records->document_id( $post_id );
		if ( '' === $document_id ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Translate the user-facing error here; consumers escape it when displaying HTML.
			throw new \RuntimeException( __( 'The previous upload outcome is unknown. Check the Assinafy account before starting a new send with a new idempotency key.', 'assinafy' ) );
		}
		$document = $client->documents()->get( $document_id );
		StatusSync::assert_document( $document, $document_id, $client->getConfig()->getAccountId() );
		return $document;
	}

	/**
	 * Save the reservation before the API can consume a document allowance.
	 *
	 * @param array<string, mixed> $args Send arguments.
	 * @param string $file PDF path.
	 * @param string $key Durable idempotency key.
	 * @param string $account_id Workspace that will own the upload.
	 * @param string $environment API root receiving it.
	 * @return int The reserved record.
	 * @throws \RuntimeException When the reservation cannot be written.
	 */
	private function reserve( array $args, string $file, string $key, string $account_id, string $environment ): int {
		$post_id = (int) ( $args['post_id'] ?? 0 );
		if ( $post_id > 0 && '' !== $this->records->document_id( $post_id ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Translate the user-facing error here; consumers escape it when displaying HTML.
			throw new \RuntimeException( __( 'This record already mirrors a document. Start a new send without post_id to keep its signature history.', 'assinafy' ) );
		}
		if ( DocumentPostType::POST_TYPE !== get_post_type( $post_id ) ) {
			$inserted = wp_insert_post(
				array(
					'post_type'   => DocumentPostType::POST_TYPE,
					'post_status' => 'publish',
					'post_title'  => basename( $file ),
					'post_author' => get_current_user_id(),
				),
				true
			);
			if ( $inserted instanceof WP_Error || $inserted < 1 ) {
				// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Translate the user-facing error here; consumers escape it when displaying HTML.
				throw new \RuntimeException( __( 'The local document record could not be created. Nothing was uploaded.', 'assinafy' ) );
			}
			$post_id = $inserted;
		}
		if ( isset( $args['source'] ) && ! $this->records->set_source( $post_id, $args['source'] ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Translate the user-facing error here; consumers escape it when displaying HTML.
			throw new \RuntimeException( __( 'The integration source could not be saved. Nothing was uploaded.', 'assinafy' ) );
		}
		DocumentContext::bind_or_fail( $post_id, $account_id, $environment );
		$this->records->set_send_key( $post_id, $key );
		if ( ( new DocumentIndex() )->find_by_send_key( $key ) !== $post_id ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Translate the user-facing error here; consumers escape it when displaying HTML.
			throw new \RuntimeException( __( 'The send reservation could not be saved. Nothing was uploaded.', 'assinafy' ) );
		}
		return $post_id;
	}

	/**
	 * Reject a malformed upload response before recording a success.
	 *
	 * @param array<string, mixed> $document Upload response.
	 * @throws \UnexpectedValueException When the upload did not identify the document.
	 */
	private function assert_uploaded( array $document ): void {
		if ( ! is_string( $document['id'] ?? null ) || ! DocumentRecord::is_valid_id( $document['id'] ) ) {
			// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Translate the user-facing error here; consumers escape it when displaying HTML.
			throw new \UnexpectedValueException( __( 'Upload returned no valid document id. Check the Assinafy account before retrying.', 'assinafy' ) );
		}
	}
}
