<?php
/**
 * Filtro de glosario y exclusiones (marcas, SKUs y términos bloqueados).
 *
 * Sustituye términos `do_not_translate` por tokens protegidos antes de enviar
 * el lote al motor de traducción y los restaura intactos al recibir la respuesta.
 *
 * @package TraduceWP\Processing
 */

declare(strict_types=1);

namespace TraduceWP\Processing;

defined( 'ABSPATH' ) || exit;

/**
 * Class GlossaryFilter
 */
final class GlossaryFilter {

	/**
	 * Protege términos `do_not_translate` dentro de un lote de textos.
	 *
	 * @param array<int, string>                                                                     $texts Textos origen.
	 * @param array<int, array{source: string, target: string, rule_type: string, case_sensitive?: bool}> $rules Reglas activas.
	 * @return array{texts: array<int, string>, tokens: array<string, string>}
	 */
	public function mask( array $texts, array $rules ): array {
		$tokens      = array();
		$token_index = 0;

		$exclusions = array_filter(
			$rules,
			static fn( array $rule ): bool => 'do_not_translate' === ( $rule['rule_type'] ?? '' ) && '' !== ( $rule['source'] ?? '' )
		);

		if ( empty( $exclusions ) ) {
			return array(
				'texts'  => $texts,
				'tokens' => $tokens,
			);
		}

		foreach ( $texts as $idx => $text ) {
			foreach ( $exclusions as $rule ) {
				$flags   = ! empty( $rule['case_sensitive'] ) ? 'u' : 'iu';
				$pattern = '/\b' . preg_quote( $rule['source'], '/' ) . '\b/' . $flags;

				$texts[ $idx ] = (string) preg_replace_callback(
					$pattern,
					static function ( array $matches ) use ( &$tokens, &$token_index ): string {
						$placeholder            = sprintf( '[[TWP_KEEP_%d]]', $token_index++ );
						$tokens[ $placeholder ] = $matches[0];
						return $placeholder;
					},
					$text
				);
				$text = $texts[ $idx ];
			}
		}

		return array(
			'texts'  => $texts,
			'tokens' => $tokens,
		);
	}

	/**
	 * Restaura los tokens protegidos y aplica reglas de reemplazo forzado.
	 *
	 * @param array<int, string>                                                                     $texts  Textos traducidos.
	 * @param array<string, string>                                                                  $tokens Mapa placeholder => original.
	 * @param array<int, array{source: string, target: string, rule_type: string, case_sensitive?: bool}> $rules  Reglas activas.
	 * @return array<int, string>
	 */
	public function unmask_and_apply( array $texts, array $tokens, array $rules ): array {
		$replacements = array_filter(
			$rules,
			static fn( array $rule ): bool => 'replace' === ( $rule['rule_type'] ?? '' ) && '' !== ( $rule['source'] ?? '' ) && '' !== ( $rule['target'] ?? '' )
		);

		foreach ( $texts as $idx => $text ) {
			if ( ! empty( $tokens ) ) {
				$text = strtr( $text, $tokens );
			}

			foreach ( $replacements as $rule ) {
				$flags   = ! empty( $rule['case_sensitive'] ) ? 'u' : 'iu';
				$pattern = '/\b' . preg_quote( $rule['source'], '/' ) . '\b/' . $flags;
				$text    = (string) preg_replace( $pattern, $rule['target'], $text );
			}

			$texts[ $idx ] = $text;
		}

		return $texts;
	}
}
