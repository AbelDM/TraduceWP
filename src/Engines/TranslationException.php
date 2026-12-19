<?php
/**
 * Excepción tipada para errores de motores de traducción.
 *
 * @package TraduceWP\Engines
 */

declare(strict_types=1);

namespace TraduceWP\Engines;

defined( 'ABSPATH' ) || exit;

/**
 * Class TranslationException
 *
 * Representa un fallo controlado al comunicarse con un proveedor de traducción.
 */
final class TranslationException extends \RuntimeException {

	/**
	 * Identificador del proveedor que generó el error.
	 *
	 * @var string
	 */
	private string $provider;

	/**
	 * Código HTTP devuelto por la API (0 si fue error de red/timeout).
	 *
	 * @var int
	 */
	private int $http_status;

	/**
	 * Constructor.
	 *
	 * @param string          $message     Mensaje descriptivo seguro (sin secretos).
	 * @param string          $provider    Identificador del motor.
	 * @param int             $http_status Código HTTP de la respuesta.
	 * @param \Throwable|null $previous    Excepción previa opcional.
	 */
	public function __construct(
		string $message,
		string $provider,
		int $http_status = 0,
		?\Throwable $previous = null
	) {
		parent::__construct( $message, $http_status, $previous );
		$this->provider    = $provider;
		$this->http_status = $http_status;
	}

	/**
	 * Devuelve el proveedor de origen.
	 *
	 * @return string
	 */
	public function get_provider(): string {
		return $this->provider;
	}

	/**
	 * Devuelve el código HTTP de la respuesta fallida.
	 *
	 * @return int
	 */
	public function get_http_status(): int {
		return $this->http_status;
	}
}
