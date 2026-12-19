import { useState } from '@wordpress/element';
import {
	Card,
	CardHeader,
	CardBody,
	ToggleControl,
	TextControl,
	Button,
} from '@wordpress/components';

export default function CacheDashboard({ settings, stats, onSaveSettings, onFlush }) {
	const [perf, setPerf] = useState({
		enable_html_cache: Boolean(settings.enable_html_cache),
		html_cache_ttl: String(settings.html_cache_ttl || 86400),
		rate_limit_rpm: String(settings.rate_limit_rpm || 60),
		delete_data_on_uninstall: Boolean(settings.delete_data_on_uninstall),
	});

	return (
		<div className="twp-grid-two">
			<Card className="twp-card">
				<CardHeader>
					<h2>Estado de la Caché de 3 Niveles</h2>
				</CardHeader>
				<CardBody>
					<div className="twp-stats-grid">
						<div className="twp-stat-box">
							<span className="twp-stat-value">{stats.total || 0}</span>
							<span className="twp-stat-label">Cadenas en MySQL (Nivel 2)</span>
						</div>
						<div className="twp-stat-box">
							<span className="twp-stat-value">{stats.locked || 0}</span>
							<span className="twp-stat-label">Bloqueadas (Live Edit)</span>
						</div>
					</div>

					<Button variant="secondary" isDestructive onClick={() => onFlush('')}>
						Purgar caché HTML estática (Nivel 3)
					</Button>
				</CardBody>
			</Card>

			<Card className="twp-card">
				<CardHeader>
					<h2>Rendimiento, Rate Limiting y Desinstalación</h2>
				</CardHeader>
				<CardBody>
					<ToggleControl
						label="Activar Caché Nivel 3 (fragmentos HTML estáticos)"
						checked={perf.enable_html_cache}
						onChange={(enable_html_cache) => setPerf({ ...perf, enable_html_cache })}
					/>
					<TextControl
						type="number"
						label="TTL de caché HTML (segundos)"
						value={perf.html_cache_ttl}
						onChange={(html_cache_ttl) => setPerf({ ...perf, html_cache_ttl })}
					/>
					<TextControl
						type="number"
						label="Rate Limit público (peticiones/minuto por IP)"
						value={perf.rate_limit_rpm}
						onChange={(rate_limit_rpm) => setPerf({ ...perf, rate_limit_rpm })}
					/>
					<ToggleControl
						label="Eliminar todas las tablas y ajustes al desinstalar el plugin"
						checked={perf.delete_data_on_uninstall}
						onChange={(delete_data_on_uninstall) => setPerf({ ...perf, delete_data_on_uninstall })}
					/>

					<Button
						variant="primary"
						onClick={() =>
							onSaveSettings({
								enable_html_cache: perf.enable_html_cache,
								html_cache_ttl: parseInt(perf.html_cache_ttl, 10) || 86400,
								rate_limit_rpm: parseInt(perf.rate_limit_rpm, 10) || 60,
								delete_data_on_uninstall: perf.delete_data_on_uninstall,
							})
						}
					>
						Guardar rendimiento y seguridad
					</Button>
				</CardBody>
			</Card>
		</div>
	);
}
