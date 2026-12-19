import { createRoot, useState, useEffect } from '@wordpress/element';
import { TabPanel, Notice, Spinner } from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';
import LanguageSettings from './components/LanguageSettings';
import EngineCredentials from './components/EngineCredentials';
import GlossaryManager from './components/GlossaryManager';
import CacheDashboard from './components/CacheDashboard';

const adminData = window.twpAdminData || {};

if (adminData.nonce) {
	apiFetch.use(apiFetch.createNonceMiddleware(adminData.nonce));
}

function App() {
	const [settings, setSettings] = useState(adminData.settings || null);
	const [credentials, setCredentials] = useState({});
	const [glossary, setGlossary] = useState([]);
	const [cacheStats, setCacheStats] = useState({ total: 0, locked: 0, by_lang: {} });
	const [loading, setLoading] = useState(true);
	const [notice, setNotice] = useState(null);

	useEffect(() => {
		Promise.all([
			apiFetch({ path: '/traducewp/v1/settings' }),
			apiFetch({ path: '/traducewp/v1/credentials' }),
			apiFetch({ path: '/traducewp/v1/glossary' }),
			apiFetch({ path: '/traducewp/v1/cache/stats' }),
		])
			.then(([sRes, cRes, gRes, stRes]) => {
				setSettings(sRes.settings);
				setCredentials(cRes.credentials || {});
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

	const saveCredentials = async (payload) => {
		setNotice(null);
		try {
			const res = await apiFetch({
				path: '/traducewp/v1/credentials',
				method: 'POST',
				data: payload,
			});
			setCredentials(res.credentials || {});
			setNotice({ status: 'success', message: 'Claves API cifradas y almacenadas de forma segura.' });
		} catch (err) {
			setNotice({ status: 'error', message: err.message || 'Error al guardar credenciales.' });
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
			setNotice({ status: 'success', message: 'Caché HTML de Nivel 3 purgada correctamente.' });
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
				<h1>TraduceWP <span className="twp-badge">v{adminData.version || '1.0.0'}</span></h1>
				<p>Traducción neuronal y LLM contextual · Caché de 3 niveles · SEO Internacional Nativo</p>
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
					{ name: 'languages', title: 'Idiomas y SEO' },
					{ name: 'engines', title: 'Motores y API Keys' },
					{ name: 'glossary', title: 'Glosario y Exclusiones' },
					{ name: 'cache', title: 'Caché y Seguridad' },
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
					if (tab.name === 'engines') {
						return (
							<EngineCredentials
								settings={settings}
								credentials={credentials}
								onSaveSettings={saveSettings}
								onSaveCredentials={saveCredentials}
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
