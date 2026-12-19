<?php
/**
 * Cifrado autenticado para credenciales y claves API de TraduceWP.
 *
 * Utiliza Libsodium (XSalsa20-Poly1305) de forma prioritaria y OpenSSL
 * (AES-256-GCM) como respaldo criptográfico autenticado. Las claves en texto
 * plano nunca se guardan en la base de datos ni se exponen al frontend/REST.
 *
 * @package TraduceWP\Security
 */

declare(strict_types=1);

namespace TraduceWP\Security;

defined( 'ABSPATH' ) || exit;

/**
 * Class Crypto
 *
 * Gestiona el cifrado, descifrado, almacenamiento seguro y enmascarado de API Keys.
 */
final class Crypto {

	/**
	 * Opción de WordPress donde se almacenan las claves cifradas.
	 */
	public const OPTION_API_KEYS = 'twp_encrypted_api_keys';

	/**
	 * Algoritmo OpenSSL autenticado de respaldo.
	 */
	private const OPENSSL_CIPHER = 'aes-256-gcm';

	/**
	 * Longitud del IV para AES-256-GCM (96 bits recomendados por NIST).
	 */
	private const GCM_IV_LENGTH = 12;

	/**
	 * Longitud del tag de autenticación GCM (128 bits).
	 */
	private const GCM_TAG_LENGTH = 16;

	/**
	 * Contexto de derivación HKDF específico del plugin.
	 */
	private const HKDF_INFO = 'traducewp-api-key-encryption-v1';

	/**
	 * Lista blanca de proveedores soportados.
	 *
	 * @var string[]
	 */
	public const PROVIDERS = array(
		'libretranslate',
		'deepl',
		'google',
		'google_project_id',
		'openai',
		'anthropic',
		'gemini',
	);

	/**
	 * Cifra una cadena en texto plano usando cifrado autenticado (AEAD).
	 *
	 * @param string $plaintext Texto plano a cifrar.
	 * @return string Cadena cifrada con versión y algoritmo.
	 *
	 * @throws \RuntimeException Si no hay soporte criptográfico disponible o falla el cifrado.
	 */
	public function encrypt( string $plaintext ): string {
		if ( '' === $plaintext ) {
			return '';
		}

		$key = $this->derive_key();

		if ( function_exists( 'sodium_crypto_secretbox' ) ) {
			$nonce      = random_bytes( SODIUM_CRYPTO_SECRETBOX_NONCEBYTES );
			$ciphertext = sodium_crypto_secretbox( $plaintext, $nonce, $key );

			return 'v1:sodium:' . base64_encode( $nonce . $ciphertext );
		}

		if ( function_exists( 'openssl_encrypt' ) && in_array( self::OPENSSL_CIPHER, openssl_get_cipher_methods(), true ) ) {
			$iv         = random_bytes( self::GCM_IV_LENGTH );
			$tag        = '';
			$ciphertext = openssl_encrypt(
				$plaintext,
				self::OPENSSL_CIPHER,
				$key,
				OPENSSL_RAW_DATA,
				$iv,
				$tag,
				self::HKDF_INFO,
				self::GCM_TAG_LENGTH
			);

			if ( false === $ciphertext || '' === $tag ) {
				throw new \RuntimeException( 'Error al cifrar la credencial con AES-256-GCM.' );
			}

			return 'v1:aes256gcm:' . base64_encode( $iv . $tag . $ciphertext );
		}

		throw new \RuntimeException( 'El servidor no dispone de Libsodium ni de OpenSSL AES-256-GCM.' );
	}

	/**
	 * Descifra una cadena generada por encrypt().
	 *
	 * @param string $payload Cadena cifrada almacenada en base de datos.
	 * @return string Texto plano original, o cadena vacía si el payload es inválido.
	 */
	public function decrypt( string $payload ): string {
		if ( '' === $payload ) {
			return '';
		}

		$parts = explode( ':', $payload, 3 );
		if ( 3 !== count( $parts ) || 'v1' !== $parts[0] ) {
			return '';
		}

		$algorithm = $parts[1];
		$raw       = base64_decode( $parts[2], true );
		if ( false === $raw ) {
			return '';
		}

		$key = $this->derive_key();

		if ( 'sodium' === $algorithm && function_exists( 'sodium_crypto_secretbox_open' ) ) {
			$nonce_len = SODIUM_CRYPTO_SECRETBOX_NONCEBYTES;
			if ( strlen( $raw ) <= $nonce_len ) {
				return '';
			}

			$nonce      = substr( $raw, 0, $nonce_len );
			$ciphertext = substr( $raw, $nonce_len );
			$plaintext  = sodium_crypto_secretbox_open( $ciphertext, $nonce, $key );

			return is_string( $plaintext ) ? $plaintext : '';
		}

		if ( 'aes256gcm' === $algorithm && function_exists( 'openssl_decrypt' ) ) {
			$header_len = self::GCM_IV_LENGTH + self::GCM_TAG_LENGTH;
			if ( strlen( $raw ) <= $header_len ) {
				return '';
			}

			$iv         = substr( $raw, 0, self::GCM_IV_LENGTH );
			$tag        = substr( $raw, self::GCM_IV_LENGTH, self::GCM_TAG_LENGTH );
			$ciphertext = substr( $raw, $header_len );

			$plaintext = openssl_decrypt(
				$ciphertext,
				self::OPENSSL_CIPHER,
				$key,
				OPENSSL_RAW_DATA,
				$iv,
				$tag,
				self::HKDF_INFO
			);

			return is_string( $plaintext ) ? $plaintext : '';
		}

		return '';
	}

	/**
	 * Guarda la clave API cifrada de un proveedor en la opción de WordPress.
	 *
	 * @param string $provider  Identificador del proveedor (lista blanca).
	 * @param string $plain_key Clave API en texto plano.
	 * @return bool True si se guardó correctamente.
	 */
	public function save_api_key( string $provider, string $plain_key ): bool {
		$provider = sanitize_key( $provider );
		if ( ! in_array( $provider, self::PROVIDERS, true ) ) {
			return false;
		}

		$keys = get_option( self::OPTION_API_KEYS, array() );
		if ( ! is_array( $keys ) ) {
			$keys = array();
		}

		$trimmed = trim( $plain_key );
		if ( '' === $trimmed ) {
			unset( $keys[ $provider ] );
		} else {
			$keys[ $provider ] = $this->encrypt( $trimmed );
		}

		return update_option( self::OPTION_API_KEYS, $keys, false );
	}

	/**
	 * Recupera la clave API descifrada para uso interno en servidor.
	 *
	 * Nunca debe enviarse en respuestas REST ni imprimirse en HTML.
	 *
	 * @param string $provider Identificador del proveedor.
	 * @return string Clave API en texto plano o cadena vacía si no está configurada.
	 */
	public function get_api_key( string $provider ): string {
		$provider = sanitize_key( $provider );
		$keys     = get_option( self::OPTION_API_KEYS, array() );

		if ( ! is_array( $keys ) || empty( $keys[ $provider ] ) || ! is_string( $keys[ $provider ] ) ) {
			return '';
		}

		return $this->decrypt( $keys[ $provider ] );
	}

	/**
	 * Indica si un proveedor tiene una clave almacenada y descifrable.
	 *
	 * @param string $provider Identificador del proveedor.
	 * @return bool
	 */
	public function has_api_key( string $provider ): bool {
		return '' !== $this->get_api_key( $provider );
	}

	/**
	 * Elimina la clave almacenada de un proveedor.
	 *
	 * @param string $provider Identificador del proveedor.
	 * @return bool
	 */
	public function delete_api_key( string $provider ): bool {
		return $this->save_api_key( $provider, '' );
	}

	/**
	 * Devuelve un mapa seguro de claves enmascaradas para mostrar en el panel admin.
	 *
	 * @return array<string, array{configured: bool, masked: string}>
	 */
	public function get_masked_keys(): array {
		$result = array();

		foreach ( self::PROVIDERS as $provider ) {
			$plain               = $this->get_api_key( $provider );
			$result[ $provider ] = array(
				'configured' => '' !== $plain,
				'masked'     => '' !== $plain ? self::mask_key( $plain ) : '',
			);
		}

		return $result;
	}

	/**
	 * Enmascara una clave API dejando visibles solo los últimos 4 caracteres.
	 *
	 * @param string $key Clave en texto plano.
	 * @return string
	 */
	public static function mask_key( string $key ): string {
		$length = strlen( $key );
		if ( $length <= 6 ) {
			return str_repeat( '•', max( 4, $length ) );
		}

		return str_repeat( '•', 12 ) . substr( $key, -4 );
	}

	/**
	 * Deriva una clave criptográfica de 32 bytes mediante HKDF-SHA256.
	 *
	 * Prioriza la constante dedicada `TWP_ENCRYPTION_KEY` si el administrador
	 * la define en `wp-config.php`; en su defecto combina los salts de WordPress.
	 *
	 * @return string Clave binaria de 32 bytes.
	 */
	private function derive_key(): string {
		if ( defined( 'TWP_ENCRYPTION_KEY' ) && is_string( TWP_ENCRYPTION_KEY ) && '' !== TWP_ENCRYPTION_KEY ) {
			$ikm = TWP_ENCRYPTION_KEY;
		} else {
			$material = array(
				defined( 'AUTH_KEY' ) ? (string) AUTH_KEY : '',
				defined( 'SECURE_AUTH_KEY' ) ? (string) SECURE_AUTH_KEY : '',
				defined( 'LOGGED_IN_KEY' ) ? (string) LOGGED_IN_KEY : '',
				defined( 'NONCE_KEY' ) ? (string) NONCE_KEY : '',
			);
			$ikm      = implode( '|', $material );
		}

		$salt = defined( 'AUTH_SALT' ) ? (string) AUTH_SALT : wp_salt( 'auth' );

		return hash_hkdf( 'sha256', $ikm, 32, self::HKDF_INFO, $salt );
	}
}
