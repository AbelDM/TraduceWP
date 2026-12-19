# TraduceWP

Plugin profesional de WordPress (PHP 8.2+, WordPress 6.5+) para traducción neuronal y contextual con LLMs (**DeepL Pro**, **Google Cloud Translation v3**, **OpenAI GPT**, **Anthropic Claude** y **Google Gemini**), caché inteligente de 3 niveles, SEO internacional nativo (`hreflang`, slugs traducidos, Sitemaps XML) y editor visual en tiempo real (**Live Edit**).

## Características principales

- **Arquitectura PSR-4 (`TraduceWP\`)** y prefijo unificado `twp_`.
- **Patrón Strategy/Adapter** para combinar motores neuronales y LLMs con tono de voz y glosarios.
- **Caché de 3 niveles**: Object Cache/RAM → MySQL (`wp_twp_translations`) → Fragmentos HTML estáticos (`wp_twp_html_cache`).
- **SEO Internacional Nativo**: Subdirectorios (`/en/`), subdominios (`en.dominio.com`), dominios independientes, `hreflang` + `x-default`, compatibilidad con Yoast SEO / Rank Math / SEOPress y Sitemaps XML por idioma (`/{lang}/twp-sitemap.xml`).
- **Seguridad OWASP**: Cifrado AEAD (`sodium_crypto_secretbox` / `AES-256-GCM`) para API Keys, consultas SQL 100% preparadas, verificación de nonces/capacidades y Rate Limiting por IP.
- **Frontend ultraligero**: Vanilla JS sin jQuery (< 15 KB), banderas SVG embebidas, Shortcode `[traducewp_switcher]`, bloque Gutenberg `traducewp/switcher` y soporte WooCommerce.
- **Actualizaciones automáticas** integradas con [`AbelDM/wp-plugins-updates`](https://github.com/AbelDM/wp-plugins-updates).

## Instalación y desarrollo

```bash
composer install --no-dev --optimize-autoloader
npm install && npm run build
```

## Actualizaciones automáticas

Cada release etiquetado (`v1.0.0`, `v1.1.0`, ...) genera automáticamente `traducewp.zip` en GitHub Releases. Actualiza `plugins/traducewp.json` en el repositorio `https://github.com/AbelDM/wp-plugins-updates.git` tomando como plantilla [updates/traducewp.json](updates/traducewp.json).
