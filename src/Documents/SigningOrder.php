<?php
/**
 * Signing capacities, embedding and signing order for virtual assignments.
 *
 * @package Assinafy\WP
 */

declare(strict_types=1);

namespace Assinafy\WP\Documents;

defined( 'ABSPATH' ) || exit;

use Assinafy\SDK\Resources\AssignmentResource;
use WP_Error;

/** Validate each capacity and count each participant only once per step. */
final class SigningOrder {

	/**
	 * @param array<string, mixed> $signer Submitted row.
	 * @param array<string, mixed> $row Normalized contact and methods.
	 * @return array<string, mixed>|WP_Error
	 */
	public static function options( array $signer, array $row ): array|WP_Error {
		if ( isset( $signer['sign_as'] ) ) {
			if ( ! in_array( $signer['sign_as'], AssignmentResource::SIGNER_CAPACITIES, true ) ) {
				return new WP_Error( 'assinafy_signer_incomplete', __( 'Choose a supported signer capacity.', 'assinafy' ) );
			}
			$row['sign_as'] = $signer['sign_as'];
		}

		if ( isset( $signer['embedded'] ) ) {
			if ( ! is_bool( $signer['embedded'] ) || ( $signer['embedded'] && IdentitySigner::required( $row['verification_method'] ) ) ) {
				return new WP_Error( 'assinafy_signer_incomplete', __( 'Use a boolean for embedded signing and enable it only for Email or Whatsapp verification.', 'assinafy' ) );
			}
			$row['embedded'] = $signer['embedded'];
		}

		if ( isset( $signer['step'] ) ) {
			$step = self::step( $signer['step'] );
			if ( false === $step ) {
				return new WP_Error( 'assinafy_signer_incomplete', __( 'Signer steps must be positive whole numbers.', 'assinafy' ) );
			}
			$row['step'] = $step;
		}

		return $row;
	}

	private static function step( mixed $step ): int|false {
		if ( ! is_int( $step ) && ! is_string( $step ) ) {
			return false;
		}
		return filter_var( $step, FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
	}

	/**
	 * Reject duplicate participants and invalid signing order before consuming an upload.
	 *
	 * @param array<int, array<string, mixed>> $signers Normalized rows.
	 * @return WP_Error|null A refusal or null when the sequence is usable.
	 */
	public static function problem( array $signers ): ?WP_Error {
		$participants = array();
		foreach ( $signers as $row ) {
			$key = strtolower( $row['id'] ?? $row['email'] ?? $row['whatsapp_phone_number'] );
			if ( ! isset( $participants[ $key ] ) ) {
				$participants[ $key ] = $row;
				continue;
			}
			if ( ! self::second_capacity( $participants[ $key ], $row ) ) {
				return new WP_Error( 'assinafy_signer_incomplete', __( 'Repeat a signer only for two distinct capacities with the same signer ID, verification, notification, signing step and embedding.', 'assinafy' ) );
			}
			// A third occurrence must fail even with a different capacity.
			unset( $participants[ $key ]['sign_as'] );
		}
		return self::steps_problem( $signers, $participants );
	}

	/**
	 * @param array<int, array<string, mixed>> $signers All capacities.
	 * @param array<int|string, array<string, mixed>> $participants One row per contact.
	 */
	private static function steps_problem( array $signers, array $participants ): ?WP_Error {
		$steps  = array_column( $signers, 'step' );
		$unique = array_unique( $steps );
		sort( $unique );
		if ( array() !== $steps && ( count( $steps ) !== count( $signers ) || $unique !== range( 1, count( $unique ) ) ) ) {
			return new WP_Error( 'assinafy_signer_incomplete', __( 'Set a step for every signer, starting at 1 without gaps.', 'assinafy' ) );
		}
		$counts = array_count_values( array_map( static fn( array $row ): int => (int) ( $row['step'] ?? 1 ), $participants ) );
		foreach ( $participants as $row ) {
			if ( AssignmentResource::VERIFICATION_DIGITAL_CERTIFICATE === $row['verification_method'] && $counts[ (int) ( $row['step'] ?? 1 ) ] > 1 ) {
				return new WP_Error( 'assinafy_signer_incomplete', __( 'A digital certificate signer must have a signing step of their own.', 'assinafy' ) );
			}
		}
		return null;
	}

	/**
	 * @param array<string, mixed> $first First occurrence of this contact.
	 * @param array<string, mixed> $next Repeated contact.
	 */
	private static function second_capacity( array $first, array $next ): bool {
		return isset( $first['id'], $next['id'], $first['sign_as'], $next['sign_as'] )
			&& $first['id'] === $next['id']
			&& $first['sign_as'] !== $next['sign_as']
			&& $first['verification_method'] === $next['verification_method']
			&& $first['notification_methods'] === $next['notification_methods']
			&& ( $first['step'] ?? 1 ) === ( $next['step'] ?? 1 )
			&& ( $first['embedded'] ?? false ) === ( $next['embedded'] ?? false );
	}
}
