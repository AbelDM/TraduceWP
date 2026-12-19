import { Card, CardBody } from '@wordpress/components';

export default function GuideAndAuthor({ version = '1.3.0', iconUrl = '' }) {
	return (
		<div className="twp-grid-two twp-guide-layout">
			<Card className="twp-card twp-card--modern">
				<CardBody>
					<h2 className="twp-card-title">Guía Rápida de Uso</h2>
					<div className="twp-steps">
						<div className="twp-step">
							<span className="twp-step__num">1</span>
							<div>
								<strong>Activa tus idiomas y banderas</strong>
								<p>En <em>Idiomas y Banderas</em> selecciona el idioma origen, los idiomas disponibles (Inglés, Italiano, Portugués, Japonés, etc.) y personaliza la bandera por país (Perú, España, México, USA, Gran Bretaña...).</p>
							</div>
						</div>
						<div className="twp-step">
							<span className="twp-step__num">2</span>
							<div>
								<strong>Inserta el selector donde prefieras</strong>
								<p>Usa el shortcode <code>[traducewp_switcher]</code> en tu menú, Elementor, Divi o widgets, o busca el bloque <strong>Conmutador de Idiomas (TraduceWP)</strong> en Gutenberg.</p>
								<div className="twp-code-chips">
									<code>[traducewp_switcher]</code>
									<code>[traducewp_switcher style="floating"]</code>
									<code>[traducewp_switcher style="inline"]</code>
								</div>
							</div>
						</div>
						<div className="twp-step">
							<span className="twp-step__num">3</span>
							<div>
								<strong>Personaliza el botón a tu marca</strong>
								<p>En <em>Estilo del Botón</em> ajusta colores de fondo, texto, ícono, tamaño, tipografía y texto personalizado con vista previa instantánea.</p>
							</div>
						</div>
						<div className="twp-step">
							<span className="twp-step__num">4</span>
							<div>
								<strong>Actualizaciones en 1 clic</strong>
								<p>Desde <strong>Plugins</strong> puedes pulsar <em>Buscar actualizaciones</em> en TraduceWP para comprobar e instalar nuevas versiones directamente.</p>
							</div>
						</div>
					</div>
				</CardBody>
			</Card>

			<Card className="twp-card twp-card--modern twp-author-card">
				<CardBody>
					<div className="twp-author-hero">
						{iconUrl && <img src={iconUrl} alt="TraduceWP" width="56" height="56" className="twp-author-avatar" />}
						<div>
							<span className="twp-pill twp-pill--accent">Autor del Plugin</span>
							<h2 className="twp-author-name">Abel Daza (AbelDM)</h2>
							<p className="twp-author-role">Desarrollador WordPress &amp; Arquitecto Web</p>
						</div>
					</div>

					<p className="twp-author-bio">
						<strong>TraduceWP</strong> fue diseñado para ofrecer una experiencia multilingüe instantánea, ligera y 100% libre de suscripciones o claves API de pago, combinando velocidad extrema con diseño totalmente adaptable a cualquier tema de WordPress.
					</p>

					<div className="twp-author-meta">
						<div><span>Versión actual</span><strong>v{version}</strong></div>
						<div><span>Licencia</span><strong>GPL-2.0+ (Open Source)</strong></div>
						<div><span>Compatibilidad</span><strong>WP 6.5+ · PHP 8.2+ · WooCommerce</strong></div>
					</div>

					<div className="twp-author-links">
						<a className="button button-primary" href="https://github.com/AbelDM/TraduceWP" target="_blank" rel="noopener noreferrer">
							Repositorio en GitHub
						</a>
						<a className="button button-secondary" href="https://github.com/AbelDM" target="_blank" rel="noopener noreferrer">
							Perfil de AbelDM
						</a>
					</div>
				</CardBody>
			</Card>
		</div>
	);
}
