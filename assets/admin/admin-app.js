/**
 * TraduceWP Admin Panel (Zero-build runtime using WordPress core wp.element, wp.components & wp.apiFetch).
 * 100% Open Source, sin API Keys de pago, sin URLs /en/, con personalizador completo del botón.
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
		RangeControl,
		Button,
		Notice,
		Spinner,
	} = wp.components;
	const apiFetch = wp.apiFetch;
	const adminData = window.twpAdminData || {};

	if (adminData.nonce) {
		apiFetch.use(apiFetch.createNonceMiddleware(adminData.nonce));
	}

	const FONT_OPTIONS = [
		{ label: 'Heredar del tema (inherit)', value: 'inherit' },
		{ label: 'System UI', value: 'system-ui' },
		{ label: 'Inter', value: 'Inter' },
		{ label: 'Roboto', value: 'Roboto' },
		{ label: 'Open Sans', value: 'Open Sans' },
		{ label: 'Poppins', value: 'Poppins' },
		{ label: 'Montserrat', value: 'Montserrat' },
		{ label: 'Georgia (Serif)', value: 'Georgia' },
		{ label: 'Monospace', value: 'monospace' },
	];

	const WEIGHT_OPTIONS = [
		{ label: 'Ligero (300)', value: '300' },
		{ label: 'Normal (400)', value: '400' },
		{ label: 'Medio (500)', value: '500' },
		{ label: 'Semi-negrita (600)', value: '600' },
		{ label: 'Negrita (700)', value: '700' },
		{ label: 'Extra negrita (800)', value: '800' },
	];

	const TRANSFORM_OPTIONS = [
		{ label: 'Normal', value: 'none' },
		{ label: 'MAYÚSCULAS', value: 'uppercase' },
		{ label: 'Capitalizado', value: 'capitalize' },
		{ label: 'minúsculas', value: 'lowercase' },
	];

	function AdminApp() {
		const [settings, setSettings] = useState(adminData.settings || null);
		const [glossary, setGlossary] = useState([]);
		const [newRule, setNewRule] = useState({ source_term: '', target_term: '', rule_type: 'do_not_translate', target_lang: '*' });
		const [stats, setStats] = useState({ total: 0, locked: 0 });
		const [notice, setNotice] = useState(null);
		const [loading, setLoading] = useState(true);
		const [hovered, setHovered] = useState(false);

		useEffect(() => {
			Promise.all([
				apiFetch({ path: '/traducewp/v1/settings' }),
				apiFetch({ path: '/traducewp/v1/glossary' }),
				apiFetch({ path: '/traducewp/v1/cache/stats' }),
			])
				.then(([sRes, gRes, stRes]) => {
					setSettings(sRes.settings);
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
					setNotice({ status: 'success', message: 'Configuración guardada correctamente.' });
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
				.then(() => setNotice({ status: 'success', message: 'Caché purgada correctamente.' }))
				.catch((e) => setNotice({ status: 'error', message: e.message }));
		};

		const langEntries = Object.entries(adminData.languages || { es: 'Español', en: 'English', fr: 'Français' });
		const btn = settings.button_style || {};
		const setBtnField = (key, val) => setSettings({ ...settings, button_style: { ...btn, [key]: val } });

		return el(
			'div',
			{ className: 'twp-admin-wrap' },
			el(
				'header',
				{ className: 'twp-admin-header' },
				el(
					'div',
					{ className: 'twp-admin-brand' },
					adminData.iconUrl && el('img', { src: adminData.iconUrl, alt: 'TraduceWP', width: 44, height: 44, className: 'twp-admin-logo' }),
					el(
						'div',
						null,
						el('h1', null, 'TraduceWP ', el('span', { className: 'twp-badge' }, `v${adminData.version || '1.2.0'}`)),
						el('p', null, 'Traducción instantánea Open Source · Sin recargar página · Shortcode [traducewp_switcher]')
					)
				)
			),
			notice && el(Notice, { status: notice.status, isDismissible: true, onRemove: () => setNotice(null) }, notice.message),
			el(
				TabPanel,
				{
					className: 'twp-admin-tabs',
					activeClass: 'is-active',
					tabs: [
						{ name: 'languages', title: 'Idiomas y Banderas' },
						{ name: 'button', title: 'Estilo del Botón' },
						{ name: 'glossary', title: 'Glosario y Exclusiones' },
						{ name: 'cache', title: 'Caché y Rendimiento' },
					],
				},
				(tab) => {
					if (tab.name === 'languages') {
						const flagOptions = adminData.flagOptions || {};
						const activeLangs = [settings.source_lang, ...(settings.target_langs || [])];
						return el(
							Card,
							{ className: 'twp-card' },
							el(CardHeader, null, el('h2', null, 'Idiomas y Banderas por País')),
							el(
								CardBody,
								null,
								el(SelectControl, {
									label: 'Idioma origen del sitio',
									value: settings.source_lang,
									options: langEntries.map(([code, name]) => ({ label: `${name} (${code})`, value: code })),
									onChange: (source_lang) => setSettings({ ...settings, source_lang }),
								}),
								el('p', { className: 'twp-section-label' }, 'Idiomas disponibles en el selector'),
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
								el(SelectControl, {
									label: 'Detección de idioma del navegador',
									value: settings.browser_detect_mode || 'banner',
									options: [
										{ label: 'Banner de sugerencia no intrusivo', value: 'banner' },
										{ label: 'Desactivado', value: 'off' },
									],
									onChange: (browser_detect_mode) =>
										setSettings({ ...settings, browser_detect: browser_detect_mode !== 'off', browser_detect_mode }),
								}),
								el(TextControl, {
									label: 'Instancia propia de LibreTranslate (opcional, Open Source)',
									placeholder: 'Déjalo vacío para usar el motor automático rápido gratuito',
									value: settings.libretranslate_url || '',
									onChange: (libretranslate_url) => setSettings({ ...settings, libretranslate_url }),
								}),
								el(Button, { variant: 'primary', onClick: () => saveSettings(settings) }, 'Guardar idiomas y banderas')
							)
						);
					}

					if (tab.name === 'button') {
						const previewText = (btn.custom_label || '').trim()
							? btn.custom_label.replace(/\{lang\}/gi, 'Español').replace(/\{code\}/gi, 'ES')
							: 'Español';
						const previewStyle = {
							display: 'inline-flex',
							alignItems: 'center',
							gap: '8px',
							backgroundColor: hovered ? btn.bg_hover_color : btn.bg_color,
							color: btn.text_color,
							border: `1px solid ${btn.border_color}`,
							borderRadius: `${btn.border_radius ?? 8}px`,
							padding: `${btn.padding_y ?? 8}px ${btn.padding_x ?? 14}px`,
							fontFamily: btn.font_family || 'inherit',
							fontSize: `${btn.font_size ?? 14}px`,
							fontWeight: btn.font_weight || '500',
							textTransform: btn.text_transform || 'none',
							cursor: 'pointer',
						};

						return el(
							Card,
							{ className: 'twp-card' },
							el(CardHeader, null, el('h2', null, 'Personalización del Botón de Idiomas')),
							el(
								CardBody,
								null,
								el(
									'div',
									{ className: 'twp-preview-box' },
									el('span', { className: 'twp-preview-label' }, 'Vista previa en vivo:'),
									el(
										'button',
										{
											type: 'button',
											style: previewStyle,
											onMouseEnter: () => setHovered(true),
											onMouseLeave: () => setHovered(false),
										},
										btn.show_flags !== false &&
											el('span', {
												style: {
													display: 'inline-block',
													width: `${btn.flag_size ?? 20}px`,
													height: `${Math.round((btn.flag_size ?? 20) * 0.7)}px`,
													background: 'linear-gradient(90deg, #D91023 33%, #FFF 33%, #FFF 66%, #D91023 66%)',
													borderRadius: '2px',
													boxShadow: '0 0 0 1px rgba(0,0,0,0.12)',
												},
											}),
										btn.show_names !== false && el('span', null, previewText),
										el('span', { style: { color: btn.icon_color || '#4b5563' } }, '▾')
									)
								),
								el(
									'div',
									{ className: 'twp-grid-two' },
									el(
										'div',
										null,
										el('h3', null, 'Colores y Tamaño'),
										el(
											'div',
											{ className: 'twp-color-grid' },
											[
												['bg_color', 'Fondo'],
												['bg_hover_color', 'Fondo hover'],
												['text_color', 'Texto'],
												['icon_color', 'Ícono'],
												['border_color', 'Borde'],
											].map(([k, lbl]) =>
												el(
													'label',
													{ key: k, className: 'twp-color-field' },
													el('span', null, lbl),
													el('input', { type: 'color', value: btn[k] || '#ffffff', onChange: (e) => setBtnField(k, e.target.value) })
												)
											)
										),
										el(RangeControl, { label: 'Relleno vertical (px)', value: Number(btn.padding_y ?? 8), min: 2, max: 24, onChange: (v) => setBtnField('padding_y', v) }),
										el(RangeControl, { label: 'Relleno horizontal (px)', value: Number(btn.padding_x ?? 14), min: 6, max: 36, onChange: (v) => setBtnField('padding_x', v) }),
										el(RangeControl, { label: 'Borde redondeado (px)', value: Number(btn.border_radius ?? 8), min: 0, max: 32, onChange: (v) => setBtnField('border_radius', v) }),
										el(RangeControl, { label: 'Tamaño de bandera (px)', value: Number(btn.flag_size ?? 20), min: 12, max: 36, onChange: (v) => setBtnField('flag_size', v) })
									),
									el(
										'div',
										null,
										el('h3', null, 'Tipografía y Texto'),
										el(TextControl, {
											label: 'Texto personalizado del botón (opcional)',
											help: 'Vacío = idioma activo. Admite {lang} o {code}.',
											value: btn.custom_label || '',
											onChange: (v) => setBtnField('custom_label', v),
										}),
										el(SelectControl, { label: 'Fuente', value: btn.font_family || 'inherit', options: FONT_OPTIONS, onChange: (v) => setBtnField('font_family', v) }),
										el(RangeControl, { label: 'Tamaño de fuente (px)', value: Number(btn.font_size ?? 14), min: 10, max: 26, onChange: (v) => setBtnField('font_size', v) }),
										el(SelectControl, { label: 'Grosor de fuente', value: String(btn.font_weight || '500'), options: WEIGHT_OPTIONS, onChange: (v) => setBtnField('font_weight', v) }),
										el(SelectControl, { label: 'Transformación de texto', value: btn.text_transform || 'none', options: TRANSFORM_OPTIONS, onChange: (v) => setBtnField('text_transform', v) }),
										el(ToggleControl, { label: 'Mostrar bandera', checked: btn.show_flags !== false, onChange: (v) => setBtnField('show_flags', v) }),
										el(ToggleControl, { label: 'Mostrar texto', checked: btn.show_names !== false, onChange: (v) => setBtnField('show_names', v) })
									)
								),
								el(Button, { variant: 'primary', onClick: () => saveSettings({ button_style: btn }) }, 'Guardar estilo del botón')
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
						el(CardHeader, null, el('h2', null, 'Caché y Rendimiento')),
						el(
							CardBody,
							null,
							el(
								'div',
								{ className: 'twp-stats-grid' },
								el('div', { className: 'twp-stat-box' }, el('span', { className: 'twp-stat-value' }, String(stats.total || 0)), el('span', { className: 'twp-stat-label' }, 'Cadenas en MySQL')),
								el('div', { className: 'twp-stat-box' }, el('span', { className: 'twp-stat-value' }, String(stats.locked || 0)), el('span', { className: 'twp-stat-label' }, 'Bloqueadas'))
							),
							el(Button, { variant: 'secondary', isDestructive: true, onClick: flushCache }, 'Purgar caché')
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
