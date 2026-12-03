<?php
/**
 * Identity-signing eligibility checks.
 *
 * @package Assinafy\WP
 */

declare(strict_types=1);

namespace Assinafy\WP\Documents;

defined( 'ABSPATH' ) || exit;

use Assinafy\SDK\AssinafyClient;
use Assinafy\SDK\Resources\AssignmentResource;

/** Refuses certificate and biometric sends that the signer cannot complete. */
final class IdentitySigner {

	/** @param array<string, mixed> $assignment_signer Normalized assignment row. */
	public static function assert_eligible( AssinafyClient $client, array $assignment_signer, string $signer_id ): void {
		if ( ! in_array( $assignment_signer['verification_method'], array( AssignmentResource::VERIFICATION_DIGITAL_CERTIFICATE, AssignmentResource::VERIFICATION_ID_DOCUMENT_FACE_MATCH_BASIC ), true ) ) {
			return;
		}

		$signer = $client->signers()->get( $signer_id );
		if ( ( $signer['id'] ?? null ) !== $signer_id ) {
			throw new \UnexpectedValueException( __( 'Assinafy returned a different signer. Reload the signer before sending.', 'assinafy' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Consumers escape this plain-text exception at display boundaries.
		}
		// shortcut: omitted or masked government IDs remain API-authoritative; use an eligibility flag when the API exposes one.
		if ( array_key_exists( 'government_id', $signer ) && ( ! is_string( $signer['government_id'] ) || '' === trim( $signer['government_id'] ) ) ) {
			throw new \UnexpectedValueException( __( 'Digital certificate signers need a CPF or CNPJ, and biometric signers need a CPF configured in Assinafy.', 'assinafy' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Consumers escape this plain-text exception at display boundaries.
		}
	}
}
