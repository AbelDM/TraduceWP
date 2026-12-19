import { createRoot, useState, useEffect } from '@wordpress/element';
import { TabPanel, Notice, Spinner } from '@wordpress/components';
import apiFetch from '@wordpress/api-fetch';
import LanguageSettings from './components/LanguageSettings';
import ButtonCustomizer from './components/ButtonCustomizer';
import CacheDashboard from './components/CacheDashboard';
import GuideAndAuthor from './components/GuideAndAuthor';

const adminData = window.twpAdminData || {};

if (adminData.nonce) {
	apiFetch.use(apiFetch.createNonceMiddleware(adminData.nonce));
}

function App() {
	const [settings, setSettings] = useState(adminData.settings || null);
	const [cacheStats, setCacheStats] = useState({ total: 0, locked: 0, by_lang: {} });
	const [loading, setLoading] = useState(true);
	const [notice, setNotice] = useState(null);
	const [copied, setCopied] = useState(false);

	useEffect(() => {
		Promise.all([
			apiFetch({ path: '/traducewp/v1/settings' }),
			apiFetch({ path: '/traducewp/v1/cache/stats' }),
		])
			.then(([sRes, stRes]) => {
				setSettings(sRes.settings);
				setCacheStats(stRes.stats || { total: 0, locked: 0, by_lang: {} });
			})
			.catch((err) => {
				setNotice({ status: 'error', message: err.message || 'Error al cargar datos de TraduceWP.' });
			})
			.finally(() => setLoading(false));
	}, []);

	const copyShortcode = () => {
		if (navigator.clipboard) {
			navigator.clipboard.writeText('[traducewp_switcher]');
			setCopied(true);
			setTimeout(() => setCopied(false), 1800);
		}
	};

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

	const flushCache = async (lang = '') => {
		setNotice(null);
		try {
			await apiFetch({
				path: '/traducewp/v1/cache/flush',
				method: 'POST',
				data: { lang },
			});
			const stRes = await apiFetch({ path: '/traducewp/v1/cache/stats' });
			setCacheStats(stRes.stats || { total: 0, locked: 0, by_lang: {} });
			setNotice({ status: 'success', message: 'Caché del servidor purgada correctamente.' });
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
					{adminData.iconUrl && <img src={adminData.iconUrl} alt="TraduceWP" width="46" height="46" className="twp-admin-logo" />}
					<div>
						<h1>TraduceWP <span className="twp-badge">v{adminData.version || '1.3.0'}</span></h1>
						<p>Traducción instantánea Open Source · Sin recargar página · Sin API Keys</p>
					</div>
				</div>
				<div className="twp-shortcode-box">
					<code>[traducewp_switcher]</code>
					<button type="button" className="twp-copy-btn" onClick={copyShortcode}>
						{copied ? 'Copiado' : 'Copiar'}
					</button>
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
					{ name: 'cache', title: 'Caché y Velocidad' },
					{ name: 'guide', title: 'Guía de Uso y Autor' },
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
					if (tab.name === 'cache') {
						return (
							<CacheDashboard
								settings={settings}
								stats={cacheStats}
								onSaveSettings={saveSettings}
								onFlush={flushCache}
							/>
						);
					}
					return (
						<GuideAndAuthor
							version={adminData.version || '1.3.0'}
							iconUrl={adminData.iconUrl || ''}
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
