<?php
/**
 * `Idempotency-Key` of one record's upload.
 *
 * @package Assinafy\WP
 */

declare(strict_types=1);

namespace Assinafy\WP\Documents;

defined( 'ABSPATH' ) || exit;

/**
 * Each record has a random key of its own. Sites that share a workspace can use equal send
 * keys, and the API would answer one site with the other's document.
 */
final class UploadKey {

	/** The name predates upload keys: `1` marked a refused upload and `0` an unknown outcome. */
	private const META = '_assinafy_upload_refused';

	/**
	 * Key that repeats this record's upload without creating a second document.
	 *
	 * @param int $post_id Local post id.
	 * @return string Empty when an earlier version uploaded without a key and lost the outcome.
	 */
	public static function read( int $post_id ): string {
		$key = (string) get_post_meta( $post_id, self::META, true );

		return match ( $key ) {
			'0'     => '',
			'1'     => self::create( $post_id ),
			default => $key,
		};
	}

	/**
	 * Give the record a new key, before its first upload.
	 *
	 * @param int $post_id Local post id.
	 */
	public static function create( int $post_id ): string {
		$key = wp_generate_uuid4();
		ProjectionLock::store( $post_id, self::META, $key );

		return $key;
	}
}
