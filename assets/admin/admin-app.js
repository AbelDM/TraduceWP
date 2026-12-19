/**
 * TraduceWP Admin Panel (Zero-build runtime using WordPress core wp.element, wp.components & wp.apiFetch).
 * Se usa automáticamente si aún no se ha ejecutado `npm run build`.
 */
(() => {
	'use strict';

	const { createElement: el, useState, useEffect, createRoot } = wp.element;
	const {
		TabPanel,
		Card,
		CardHeader,
		CardBody,
		SelectControl,
		CheckboxControl,
		ToggleControl,
		TextControl,
		Button,
		Notice,
		Spinner,
	} = wp.components;
	const apiFetch = wp.apiFetch;
	const adminData = window.twpAdminData || {};

	if (adminData.nonce) {
		apiFetch.use(apiFetch.createNonceMiddleware(adminData.nonce));
	}

	const PROVIDERS = [
		{ id: 'libretranslate', label: 'LibreTranslate API Key (opcional)' },
		{ id: 'deepl', label: 'DeepL Pro / Free API Key' },
		{ id: 'google', label: 'Google Cloud Translation API Key / Token' },
		{ id: 'google_project_id', label: 'Google Cloud Project ID (v3)' },
		{ id: 'openai', label: 'OpenAI API Key' },
		{ id: 'anthropic', label: 'Anthropic API Key' },
		{ id: 'gemini', label: 'Google Gemini API Key' },
	];

	function AdminApp() {
		const [settings, setSettings] = useState(adminData.settings || null);
		const [credentials, setCredentials] = useState({});
		const [keyInputs, setKeyInputs] = useState({});
		const [glossary, setGlossary] = useState([]);
		const [newRule, setNewRule] = useState({ source_term: '', target_term: '', rule_type: 'do_not_translate', target_lang: '*' });
		const [stats, setStats] = useState({ total: 0, locked: 0 });
		const [notice, setNotice] = useState(null);
		const [loading, setLoading] = useState(true);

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
					setStats(stRes.stats || { total: 0, locked: 0 });
				})
				.catch((e) => setNotice({ status: 'error', message: e.message }))
				.finally(() => setLoading(false));
		}, []);

		if (loading || !settings) {
			return el('div', { className: 'twp-admin-loading' }, el(Spinner));
		}

		const saveSettings = (partial) => {
			apiFetch({ path: '/traducewp/v1/settings', method: 'POST', data: partial })
				.then((res) => {
					setSettings(res.settings);
					setNotice({ status: 'success', message: 'Configuración guardada.' });
				})
				.catch((e) => setNotice({ status: 'error', message: e.message }));
		};

		const saveKeys = () => {
			apiFetch({ path: '/traducewp/v1/credentials', method: 'POST', data: keyInputs })
				.then((res) => {
					setCredentials(res.credentials || {});
					setKeyInputs({});
					setNotice({ status: 'success', message: 'Claves cifradas y guardadas.' });
				})
				.catch((e) => setNotice({ status: 'error', message: e.message }));
		};

		const addRule = () => {
			if (!newRule.source_term.trim()) return;
			apiFetch({ path: '/traducewp/v1/glossary', method: 'POST', data: newRule })
				.then((res) => {
					setGlossary(res.items || []);
					setNewRule({ ...newRule, source_term: '', target_term: '' });
					setNotice({ status: 'success', message: 'Regla añadida.' });
				})
				.catch((e) => setNotice({ status: 'error', message: e.message }));
		};

		const deleteRule = (id) => {
			apiFetch({ path: `/traducewp/v1/glossary/${id}`, method: 'DELETE' })
				.then((res) => setGlossary(res.items || []))
				.catch((e) => setNotice({ status: 'error', message: e.message }));
		};

		const flushCache = () => {
			apiFetch({ path: '/traducewp/v1/cache/flush', method: 'POST', data: {} })
				.then(() => setNotice({ status: 'success', message: 'Caché HTML purgada.' }))
				.catch((e) => setNotice({ status: 'error', message: e.message }));
		};

		const langEntries = Object.entries(adminData.languages || { es: 'Español', en: 'English', fr: 'Français' });

		return el(
			'div',
			{ className: 'twp-admin-wrap' },
			el(
				'header',
				{ className: 'twp-admin-header' },
				el('h1', null, 'TraduceWP ', el('span', { className: 'twp-badge' }, `v${adminData.version || '1.0.0'}`)),
				el('p', null, 'Traducción neuronal y LLM contextual · Caché de 3 niveles · SEO Internacional')
			),
			notice && el(Notice, { status: notice.status, isDismissible: true, onRemove: () => setNotice(null) }, notice.message),
			el(
				TabPanel,
				{
					className: 'twp-admin-tabs',
					activeClass: 'is-active',
					tabs: [
						{ name: 'languages', title: 'Idiomas y SEO' },
						{ name: 'engines', title: 'Motores y API Keys' },
						{ name: 'glossary', title: 'Glosario' },
						{ name: 'cache', title: 'Caché y Seguridad' },
					],
				},
				(tab) => {
					if (tab.name === 'languages') {
						const flagOptions = adminData.flagOptions || {};
						const activeLangs = [settings.source_lang, ...(settings.target_langs || [])];
						return el(
							Card,
							{ className: 'twp-card' },
							el(CardHeader, null, el('h2', null, 'Idiomas, Banderas por País y Modo de Traducción')),
							el(
								CardBody,
								null,
								el(SelectControl, {
									label: 'Modo de traducción en el frontend',
									value: settings.translation_mode || 'instant',
									options: [
										{ label: 'Instantáneo (sin recargar página ni slug /en/) — Recomendado', value: 'instant' },
										{ label: 'URLs SEO multilingües (/en/, subdominios o dominios)', value: 'seo_url' },
									],
									onChange: (translation_mode) => setSettings({ ...settings, translation_mode }),
								}),
								el(SelectControl, {
									label: 'Idioma origen',
									value: settings.source_lang,
									options: langEntries.map(([code, name]) => ({ label: `${name} (${code})`, value: code })),
									onChange: (source_lang) => setSettings({ ...settings, source_lang }),
								}),
								el(
									'div',
									{ className: 'twp-checkbox-grid' },
									langEntries
										.filter(([code]) => code !== settings.source_lang)
										.map(([code, name]) =>
											el(CheckboxControl, {
												key: code,
												label: `${name} (${code})`,
												checked: (settings.target_langs || []).includes(code),
												onChange: (checked) => {
													const next = checked
														? [...new Set([...(settings.target_langs || []), code])]
														: (settings.target_langs || []).filter((l) => l !== code);
													setSettings({ ...settings, target_langs: next });
												},
											})
										)
								),
								el('p', { className: 'twp-section-label' }, 'Bandera por país para cada idioma'),
								el(
									'div',
									{ className: 'twp-grid-two' },
									Object.entries(flagOptions)
										.filter(([langCode]) => activeLangs.includes(langCode))
										.map(([langCode, countries]) =>
											el(SelectControl, {
												key: langCode,
												label: `Bandera para ${(adminData.languages && adminData.languages[langCode]) || langCode.toUpperCase()}`,
												value: (settings.flag_variants && settings.flag_variants[langCode]) || Object.keys(countries)[0],
												options: Object.entries(countries).map(([cCode, cName]) => ({ label: cName, value: cCode })),
												onChange: (countryCode) =>
													setSettings({
														...settings,
														flag_variants: { ...(settings.flag_variants || {}), [langCode]: countryCode },
													}),
											})
										)
								),
								(settings.translation_mode === 'seo_url') &&
									el(SelectControl, {
										label: 'Estructura URL SEO',
										value: settings.url_structure,
										options: [
											{ label: 'Subdirectorios (/en/)', value: 'subdirectory' },
											{ label: 'Subdominios (en.dominio.com)', value: 'subdomain' },
											{ label: 'Dominios independientes', value: 'domain' },
										],
										onChange: (url_structure) => setSettings({ ...settings, url_structure }),
									}),
								el(ToggleControl, {
									label: 'Traducir slugs y metadatos SEO',
									checked: Boolean(settings.translate_slugs),
									onChange: (translate_slugs) => setSettings({ ...settings, translate_slugs }),
								}),
								el(Button, { variant: 'primary', onClick: () => saveSettings(settings) }, 'Guardar idiomas y banderas')
							)
						);
					}

					if (tab.name === 'engines') {
						return el(
							'div',
							{ className: 'twp-grid-two' },
							el(
								Card,
								{ className: 'twp-card' },
								el(CardHeader, null, el('h2', null, 'Motor y Tono de Voz')),
								el(
									CardBody,
									null,
									el(SelectControl, {
										label: 'Motor predeterminado',
										value: settings.default_engine || 'opensource',
										options: [
											{ label: 'Open Source Automático (LibreTranslate / MyMemory — Sin API Key)', value: 'opensource' },
											{ label: 'DeepL Pro', value: 'deepl' },
											{ label: 'Google Cloud Translation', value: 'google' },
											{ label: 'OpenAI (GPT)', value: 'openai' },
											{ label: 'Anthropic (Claude)', value: 'anthropic' },
											{ label: 'Google Gemini', value: 'gemini' },
										],
										onChange: (default_engine) => setSettings({ ...settings, default_engine }),
									}),
									(settings.default_engine === 'opensource' || !settings.default_engine) &&
										el(TextControl, {
											label: 'URL de instancia propia de LibreTranslate (opcional)',
											placeholder: 'https://translate.terraprint.co/translate',
											value: settings.libretranslate_url || '',
											onChange: (libretranslate_url) => setSettings({ ...settings, libretranslate_url }),
										}),
									el(SelectControl, {
										label: 'Tono de voz',
										value: settings.tone,
										options: [
											{ label: 'Neutro', value: 'neutral' },
											{ label: 'Formal', value: 'formal' },
											{ label: 'Informal', value: 'informal' },
											{ label: 'Técnico', value: 'technical' },
											{ label: 'Comercial', value: 'commercial' },
										],
										onChange: (tone) => setSettings({ ...settings, tone }),
									}),
									el(Button, { variant: 'primary', onClick: () => saveSettings(settings) }, 'Guardar motor')
								)
							),
							el(
								Card,
								{ className: 'twp-card' },
								el(CardHeader, null, el('h2', null, 'API Keys Cifradas')),
								el(
									CardBody,
									null,
									PROVIDERS.map(({ id, label }) => {
										const st = credentials[id] || { configured: false, masked: '' };
										return el(TextControl, {
											key: id,
											type: 'password',
											label: `${label} ${st.configured ? `(${st.masked})` : '(Sin configurar)'}`,
											value: keyInputs[id] || '',
											onChange: (val) => setKeyInputs({ ...keyInputs, [id]: val }),
										});
									}),
									el(Button, { variant: 'primary', onClick: saveKeys }, 'Cifrar y guardar claves')
								)
							)
						);
					}

					if (tab.name === 'glossary') {
						return el(
							Card,
							{ className: 'twp-card' },
							el(CardHeader, null, el('h2', null, 'Glosario y Exclusiones')),
							el(
								CardBody,
								null,
								el(SelectControl, {
									label: 'Tipo',
									value: newRule.rule_type,
									options: [
										{ label: 'No traducir nunca', value: 'do_not_translate' },
										{ label: 'Reemplazo fijo', value: 'replace' },
									],
									onChange: (rule_type) => setNewRule({ ...newRule, rule_type }),
								}),
								el(TextControl, {
									label: 'Término origen',
									value: newRule.source_term,
									onChange: (source_term) => setNewRule({ ...newRule, source_term }),
								}),
								newRule.rule_type === 'replace' &&
									el(TextControl, {
										label: 'Traducción fija',
										value: newRule.target_term,
										onChange: (target_term) => setNewRule({ ...newRule, target_term }),
									}),
								el(Button, { variant: 'primary', onClick: addRule }, 'Añadir regla'),
								el(
									'table',
									{ className: 'widefat striped twp-table' },
									el(
										'tbody',
										null,
										glossary.map((row) =>
											el(
												'tr',
												{ key: row.id },
												el('td', null, el('strong', null, row.source_term)),
												el('td', null, row.rule_type),
												el('td', null, row.target_term || '—'),
												el('td', null, el(Button, { isDestructive: true, variant: 'secondary', onClick: () => deleteRule(row.id) }, 'Eliminar'))
											)
										)
									)
								)
							)
						);
					}

					return el(
						Card,
						{ className: 'twp-card' },
						el(CardHeader, null, el('h2', null, 'Caché de 3 Niveles y Seguridad')),
						el(
							CardBody,
							null,
							el(
								'div',
								{ className: 'twp-stats-grid' },
								el('div', { className: 'twp-stat-box' }, el('span', { className: 'twp-stat-value' }, String(stats.total || 0)), el('span', { className: 'twp-stat-label' }, 'Cadenas en MySQL')),
								el('div', { className: 'twp-stat-box' }, el('span', { className: 'twp-stat-value' }, String(stats.locked || 0)), el('span', { className: 'twp-stat-label' }, 'Bloqueadas (Live Edit)'))
							),
							el(Button, { variant: 'secondary', isDestructive: true, onClick: flushCache }, 'Purgar caché HTML (Nivel 3)')
						)
					);
				}
			)
		);
	}

	const container = document.getElementById('traducewp-admin-root');
	if (container) {
		createRoot(container).render(el(AdminApp));
	}
})();
