import { createRoot, useState, useEffect } from '@wordpress/element';
import { TabPanel, Notice, Spinner } from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';
import LanguageSettings from './components/LanguageSettings';
import ButtonCustomizer from './components/ButtonCustomizer';
import GlossaryManager from './components/GlossaryManager';
import CacheDashboard from './components/CacheDashboard';

const adminData = window.twpAdminData || {};

if (adminData.nonce) {
	apiFetch.use(apiFetch.createNonceMiddleware(adminData.nonce));
}

function App() {
	const [settings, setSettings] = useState(adminData.settings || null);
	const [glossary, setGlossary] = useState([]);
	const [cacheStats, setCacheStats] = useState({ total: 0, locked: 0, by_lang: {} });
	const [loading, setLoading] = useState(true);
	const [notice, setNotice] = useState(null);

	useEffect(() => {
		Promise.all([
			apiFetch({ path: '/traducewp/v1/settings' }),
			apiFetch({ path: '/traducewp/v1/glossary' }),
			apiFetch({ path: '/traducewp/v1/cache/stats' }),
		])
			.then(([sRes, gRes, stRes]) => {
				setSettings(sRes.settings);
				setGlossary(gRes.items || []);
				setCacheStats(stRes.stats || { total: 0, locked: 0, by_lang: {} });
			})
			.catch((err) => {
				setNotice({ status: 'error', message: err.message || 'Error al cargar datos de TraduceWP.' });
			})
			.finally(() => setLoading(false));
	}, []);

	const saveSettings = async (updated) => {
		setNotice(null);
		try {
			const res = await apiFetch({
				path: '/traducewp/v1/settings',
				method: 'POST',
				data: updated,
			});
			setSettings(res.settings);
			setNotice({ status: 'success', message: 'Configuración guardada correctamente.' });
		} catch (err) {
			setNotice({ status: 'error', message: err.message || 'No se pudo guardar la configuración.' });
		}
	};

	const addGlossaryRule = async (rule) => {
		setNotice(null);
		try {
			const res = await apiFetch({
				path: '/traducewp/v1/glossary',
				method: 'POST',
				data: rule,
			});
			setGlossary(res.items || []);
			setNotice({ status: 'success', message: 'Regla añadida al glosario.' });
		} catch (err) {
			setNotice({ status: 'error', message: err.message || 'Error al crear la regla.' });
		}
	};

	const deleteGlossaryRule = async (id) => {
		setNotice(null);
		try {
			const res = await apiFetch({
				path: `/traducewp/v1/glossary/${id}`,
				method: 'DELETE',
			});
			setGlossary(res.items || []);
			setNotice({ status: 'success', message: 'Regla eliminada.' });
		} catch (err) {
			setNotice({ status: 'error', message: err.message || 'No se pudo eliminar la regla.' });
		}
	};

	const flushCache = async (lang = '') => {
		setNotice(null);
		try {
			await apiFetch({
				path: '/traducewp/v1/cache/flush',
				method: 'POST',
				data: { lang },
			});
			setNotice({ status: 'success', message: 'Caché purgada correctamente.' });
		} catch (err) {
			setNotice({ status: 'error', message: err.message || 'Error al vaciar la caché.' });
		}
	};

	if (loading || !settings) {
		return (
			<div className="twp-admin-loading">
				<Spinner />
			</div>
		);
	}

	return (
		<div className="twp-admin-wrap">
			<header className="twp-admin-header">
				<div className="twp-admin-brand">
					{adminData.iconUrl && <img src={adminData.iconUrl} alt="TraduceWP" width="44" height="44" className="twp-admin-logo" />}
					<div>
						<h1>TraduceWP <span className="twp-badge">v{adminData.version || '1.2.0'}</span></h1>
						<p>Traducción instantánea Open Source · Sin recargar página · Shortcode <code>[traducewp_switcher]</code></p>
					</div>
				</div>
			</header>

			{notice && (
				<Notice status={notice.status} isDismissible onRemove={() => setNotice(null)}>
					{notice.message}
				</Notice>
			)}

			<TabPanel
				className="twp-admin-tabs"
				activeClass="is-active"
				tabs={[
					{ name: 'languages', title: 'Idiomas y Banderas' },
					{ name: 'button', title: 'Estilo del Botón' },
					{ name: 'glossary', title: 'Glosario y Exclusiones' },
					{ name: 'cache', title: 'Caché y Rendimiento' },
				]}
			>
				{(tab) => {
					if (tab.name === 'languages') {
						return (
							<LanguageSettings
								settings={settings}
								languages={adminData.languages || {}}
								flagOptions={adminData.flagOptions || {}}
								onSave={saveSettings}
							/>
						);
					}
					if (tab.name === 'button') {
						return (
							<ButtonCustomizer
								settings={settings}
								onSave={saveSettings}
							/>
						);
					}
					if (tab.name === 'glossary') {
						return (
							<GlossaryManager
								items={glossary}
								languages={adminData.languages || {}}
								onAdd={addGlossaryRule}
								onDelete={deleteGlossaryRule}
							/>
						);
					}
					return (
						<CacheDashboard
							settings={settings}
							stats={cacheStats}
							onSaveSettings={saveSettings}
							onFlush={flushCache}
						/>
					);
				}}
			</TabPanel>
		</div>
	);
}

const rootEl = document.getElementById('traducewp-admin-root');
if (rootEl) {
	createRoot(rootEl).render(<App />);
}
