<?php
/**
 * Multipart upload memory guard.
 *
 * @package Assinafy\WP
 */

declare(strict_types=1);

namespace Assinafy\WP\Http;

use Assinafy\SDK\Exceptions\NetworkException;

defined( 'ABSPATH' ) || exit;

/** Refuses a buffered upload before PHP exhausts the request memory limit. */
final class UploadMemory {

	/**
	 * Account for the file string, multipart body, concatenation temporary and fixed headroom.
	 *
	 * @throws NetworkException When the bounded request cannot assemble the upload safely.
	 */
	public static function assert_available( int $file_size ): void {
		$memory_limit = wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) );

		if ( $memory_limit <= 0 || memory_get_usage( true ) + ( 3 * $file_size ) + ( 8 * 1024 * 1024 ) <= $memory_limit ) {
			return;
		}

		throw new NetworkException(
			__( 'This PDF cannot be uploaded safely within the current PHP memory limit. Increase the site memory limit or use a smaller PDF.', 'assinafy' ), // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Consumers escape this plain-text exception at display boundaries.
			0,
			null,
			array( 'request_sent' => false )
		);
	}
}
