<?php
/**
 * Verification and notification pairing at the shared send boundary.
 *
 * @package Assinafy\WP
 */

declare(strict_types=1);

namespace Assinafy\WP\Tests\Unit;

use Assinafy\WP\Documents\Signers;
use PHPUnit\Framework\TestCase;
use WP_Error;

/** @covers \Assinafy\WP\Documents\Signers */
final class SignersTest extends TestCase {

	/** Refuse typos instead of sending to the digits left after stripping letters. */
	public function test_whatsapp_requires_an_unambiguous_number(): void {
		$row = array(
			'name'                => 'Jane Doe',
			'verification_method' => 'Whatsapp',
		);
		foreach ( array( '+55 48 99999x0000', '48+999990000', '++5548999990000' ) as $phone ) {
			$this->assertInstanceOf( WP_Error::class, Signers::normalize( array( $row + array( 'phone' => $phone ) ) ) );
		}
		foreach ( array( '(48) 99999-0000', '+55 48 99999-0000', '5548999990000' ) as $phone ) {
			$normalized = Signers::normalize( array( $row + array( 'phone' => $phone ) ) );
			$this->assertSame( '+5548999990000', $normalized[0]['whatsapp_phone_number'] );
		}
	}

	/** @dataProvider supported_channels */
	public function test_supported_methods_keep_the_requested_notification( string $method, string $channel ): void {
		$result = Signers::normalize(
			array(
				array(
					'id'                   => 'abcdef123456',
					'verification_method'  => $method,
					'notification_methods' => array( $channel ),
				),
			)
		);
		$this->assertIsArray( $result );
		$this->assertSame( $method, $result[0]['verification_method'] );
		$this->assertSame( array( $channel ), $result[0]['notification_methods'] );
	}

	/** @return array<string, array{string, string}> */
	public static function supported_channels(): array {
		return array(
			'email'                => array( 'Email', 'Email' ),
			'whatsapp'             => array( 'Whatsapp', 'Whatsapp' ),
			'certificate email'    => array( 'DigitalCertificate', 'Email' ),
			'certificate whatsapp' => array( 'DigitalCertificate', 'Whatsapp' ),
			'biometric email'      => array( 'IdDocumentFaceMatchBasic', 'Email' ),
			'biometric whatsapp'   => array( 'IdDocumentFaceMatchBasic', 'Whatsapp' ),
		);
	}

	/** @dataProvider invalid_channels */
	public function test_invalid_notification_pairings_are_refused( string $method, array $channels ): void {
		$result = Signers::normalize(
			array(
				array(
					'id'                   => 'abcdef123456',
					'verification_method'  => $method,
					'notification_methods' => $channels,
				),
			)
		);
		$this->assertInstanceOf( WP_Error::class, $result );
	}

	/** @return array<string, array{string, array<int, string>}> */
	public static function invalid_channels(): array {
		return array(
			'email mismatch'      => array( 'Email', array( 'Whatsapp' ) ),
			'whatsapp mismatch'   => array( 'Whatsapp', array( 'Email' ) ),
			'multiple channels'   => array( 'IdDocumentFaceMatchBasic', array( 'Email', 'Whatsapp' ) ),
			'unsupported channel' => array( 'IdDocumentFaceMatchBasic', array( 'Sms' ) ),
			'unsupported method'  => array( 'Bypass', array( 'Email' ) ),
		);
	}

	/** An empty list means the API default for the chosen verification. */
	public function test_empty_notifications_infer_the_channel(): void {
		foreach ( array(
			'Email'                    => 'Email',
			'Whatsapp'                 => 'Whatsapp',
			'DigitalCertificate'       => 'Email',
			'IdDocumentFaceMatchBasic' => 'Email',
		) as $method => $channel ) {
			$row    = array(
				'id'                   => 'abcdef123456',
				'verification_method'  => $method,
				'notification_methods' => array(),
			);
			$result = Signers::normalize( array( $row ) );
			$this->assertIsArray( $result );
			$this->assertSame( array( $channel ), $result[0]['notification_methods'] );
		}
	}

	/** Two capacities still occupy a single certificate step. */
	public function test_certificate_step_counts_people_once(): void {
		$holder = array(
			'id'                  => 'abcdef123456',
			'verification_method' => 'DigitalCertificate',
		);
		$rows   = array( $holder + array( 'sign_as' => 'Sign' ), $holder + array( 'sign_as' => 'Witness' ) );
		$this->assertIsArray( Signers::normalize( $rows ) );
		$rows[] = array( 'id' => 'abcdef123457' );
		$this->assertInstanceOf( WP_Error::class, Signers::normalize( $rows ) );
	}

	public function test_invalid_signing_options_are_rejected(): void {
		$base = array( 'id' => 'abcdef123456' );
		foreach ( array(
			array( 'sign_as' => 'Unknown' ),
			array( 'embedded' => 'false' ),
			array( 'step' => true ),
			array(
				'embedded'            => true,
				'verification_method' => 'DigitalCertificate',
			),
			array(
				'embedded'            => true,
				'verification_method' => 'IdDocumentFaceMatchBasic',
			),
		) as $options ) {
			$this->assertInstanceOf( WP_Error::class, Signers::normalize( array( $base + $options ) ) );
		}
	}

	/** Supplying only a notification method must infer the matching verification method. */
	public function test_notification_only_rows_infer_the_matching_verification(): void {
		foreach ( array( 'Email', 'Whatsapp' ) as $channel ) {
			$result = Signers::normalize(
				array(
					array(
						'id'                   => 'abcdef123456',
						'notification_methods' => array( $channel ),
					),
				)
			);
			$this->assertIsArray( $result );
			$this->assertSame( $channel, $result[0]['verification_method'] );
		}
	}

	/** Biometric signers need an existing contact with a valid CPF. */
	public function test_biometric_requires_an_existing_signer(): void {
		$result = Signers::normalize(
			array(
				array(
					'full_name'           => 'Example Signer',
					'email'               => 'signer@example.test',
					'verification_method' => 'IdDocumentFaceMatchBasic',
				),
			)
		);
		$this->assertInstanceOf( WP_Error::class, $result );
		$this->assertSame( 'assinafy_signer_incomplete', $result->get_error_code() );
	}
}
