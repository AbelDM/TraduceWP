/**
 * TraduceWP v1.3.0 — Modern, Creative & Compact Admin Panel (Zero-build runtime).
 */
(() => {
	'use strict';

	const { createElement: el, useState, useEffect, createRoot } = wp.element;
	const {
		TabPanel,
		Card,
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

	const COLOR_STYLE_PRESETS = {
		default: {
			label: 'Default',
			bg_color: '#ffffff',
			bg_hover_color: '#f8fafc',
			text_color: '#111827',
			icon_color: '#4b5563',
			border_color: '#d1d5db',
		},
		link2: {
			label: 'Link 2',
			bg_color: '#ffffff',
			bg_hover_color: '#eff6ff',
			text_color: '#111827',
			icon_color: '#2563eb',
			border_color: '#ffffff',
		},
		link3: {
			label: 'Link 3',
			bg_color: '#2563eb',
			bg_hover_color: '#1d4ed8',
			text_color: '#ffffff',
			icon_color: '#dbeafe',
			border_color: '#2563eb',
		},
		dark: {
			label: 'Dark',
			bg_color: '#111827',
			bg_hover_color: '#1f2937',
			text_color: '#f9fafb',
			icon_color: '#9ca3af',
			border_color: '#374151',
		},
	};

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
		const [stats, setStats] = useState({ total: 0, locked: 0 });
		const [notice, setNotice] = useState(null);
		const [loading, setLoading] = useState(true);
		const [hovered, setHovered] = useState(false);
		const [copied, setCopied] = useState(false);

		useEffect(() => {
			Promise.all([
				apiFetch({ path: '/traducewp/v1/settings' }),
				apiFetch({ path: '/traducewp/v1/cache/stats' }),
			])
				.then(([sRes, stRes]) => {
					setSettings(sRes.settings);
					setStats(stRes.stats || { total: 0, locked: 0 });
				})
				.catch((e) => setNotice({ status: 'error', message: e.message }))
				.finally(() => setLoading(false));
		}, []);

		if (loading || !settings) {
			return el('div', { className: 'twp-admin-loading' }, el(Spinner));
		}

		const copyShortcode = () => {
			if (navigator.clipboard) {
				navigator.clipboard.writeText('[traducewp_switcher]');
				setCopied(true);
				setTimeout(() => setCopied(false), 1800);
			}
		};

		const saveSettings = (partial) => {
			apiFetch({ path: '/traducewp/v1/settings', method: 'POST', data: partial })
				.then((res) => {
					setSettings(res.settings);
					setNotice({ status: 'success', message: 'Configuración guardada correctamente.' });
				})
				.catch((e) => setNotice({ status: 'error', message: e.message }));
		};

		const flushCache = () => {
			apiFetch({ path: '/traducewp/v1/cache/flush', method: 'POST', data: {} })
				.then(() => apiFetch({ path: '/traducewp/v1/cache/stats' }))
				.then((stRes) => {
					setStats(stRes.stats || { total: 0, locked: 0 });
					setNotice({ status: 'success', message: 'Caché del servidor purgada correctamente.' });
				})
				.catch((e) => setNotice({ status: 'error', message: e.message }));
		};

		const langEntries = Object.entries(adminData.languages || { es: 'Español', en: 'English', fr: 'Français', it: 'Italiano', pt: 'Português', ja: '日本語' });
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
					adminData.iconUrl && el('img', { src: adminData.iconUrl, alt: 'TraduceWP', width: 46, height: 46, className: 'twp-admin-logo' }),
					el(
						'div',
						null,
						el('h1', null, 'TraduceWP ', el('span', { className: 'twp-badge' }, `v${adminData.version || '1.3.0'}`)),
						el('p', null, 'Traducción instantánea Open Source · Sin recargar página · Sin API Keys')
					)
				),
				el(
					'div',
					{ className: 'twp-shortcode-box' },
					el('code', null, '[traducewp_switcher]'),
					el('button', { type: 'button', className: 'twp-copy-btn', onClick: copyShortcode }, copied ? 'Copiado' : 'Copiar')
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
						{ name: 'cache', title: 'Caché y Velocidad' },
						{ name: 'guide', title: 'Guía de Uso y Autor' },
					],
				},
				(tab) => {
					if (tab.name === 'languages') {
						const flagOptions = adminData.flagOptions || {};
						const activeLangs = [settings.source_lang, ...(settings.target_langs || [])];
						return el(
							Card,
							{ className: 'twp-card' },
							el(
								CardBody,
								null,
								el('h2', { className: 'twp-card-title' }, 'Idiomas y Banderas por País'),
								el(
									'div',
									{ className: 'twp-grid-two' },
									el(SelectControl, {
										label: 'Idioma origen del sitio',
										value: settings.source_lang,
										options: langEntries.map(([code, name]) => ({ label: `${name} (${code})`, value: code })),
										onChange: (source_lang) => setSettings({ ...settings, source_lang }),
									}),
									el(SelectControl, {
										label: 'Detección de idioma del navegador',
										value: settings.browser_detect_mode || 'banner',
										options: [
											{ label: 'Banner de sugerencia no intrusivo', value: 'banner' },
											{ label: 'Desactivado', value: 'off' },
										],
										onChange: (browser_detect_mode) =>
											setSettings({ ...settings, browser_detect: browser_detect_mode !== 'off', browser_detect_mode }),
									})
								),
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
								el('p', { className: 'twp-section-label' }, 'Bandera por país'),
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
								el(ToggleControl, {
									label: 'Traducir fragmentos dinámicos de WooCommerce',
									checked: Boolean(settings.translate_woocommerce),
									onChange: (translate_woocommerce) => setSettings({ ...settings, translate_woocommerce }),
								}),
								el(Button, { variant: 'primary', onClick: () => saveSettings(settings) }, 'Guardar idiomas y banderas')
							)
						);
					}

					if (tab.name === 'button') {
						const activeDisplayMode = btn.display_mode || 'dropdown';
						const isFlagsRow = activeDisplayMode === 'flags_row';
						const activeColorStyle = btn.color_style || 'default';
						const isLink2 = activeColorStyle === 'link2';
						const flagW = Number(btn.flag_size ?? 24);
						const flagH = Math.round(flagW * 0.7);
						const applyColorStyle = (styleKey) => {
							const preset = COLOR_STYLE_PRESETS[styleKey];
							if (!preset) return;
							setSettings({
								...settings,
								button_style: {
									...btn,
									color_style: styleKey,
									bg_color: preset.bg_color,
									bg_hover_color: preset.bg_hover_color,
									text_color: preset.text_color,
									icon_color: preset.icon_color,
									border_color: preset.border_color,
								},
							});
						};

						const previewText = (btn.custom_label || '').trim()
							? btn.custom_label.replace(/\{lang\}/gi, 'Español').replace(/\{code\}/gi, 'ES')
							: 'Español';
						const previewStyle = {
							display: 'inline-flex',
							alignItems: 'center',
							gap: '8px',
							backgroundColor: isLink2 ? (hovered ? btn.bg_hover_color : 'transparent') : (hovered ? btn.bg_hover_color : btn.bg_color),
							color: btn.text_color,
							border: isLink2 ? '1px solid transparent' : `1px solid ${btn.border_color}`,
							borderRadius: `${btn.border_radius ?? 8}px`,
							padding: `${btn.padding_y ?? 8}px ${btn.padding_x ?? 14}px`,
							fontFamily: btn.font_family || 'inherit',
							fontSize: `${btn.font_size ?? 14}px`,
							fontWeight: btn.font_weight || '500',
							textTransform: btn.text_transform || 'none',
							textDecoration: isLink2 && hovered ? 'underline' : 'none',
							cursor: 'pointer',
						};

						const flagsRowPreviewStyle = {
							display: 'inline-flex',
							alignItems: 'center',
							gap: `${Number(btn.flags_row_gap ?? 8)}px`,
							backgroundColor: btn.flags_row_bg_enabled ? (btn.flags_row_bg_color || '#ffffff') : 'transparent',
							padding: btn.flags_row_bg_enabled ? '6px 10px' : '0px',
							borderRadius: btn.flags_row_bg_enabled ? `${btn.border_radius ?? 8}px` : '0px',
							boxShadow: btn.flags_row_bg_enabled ? '0 2px 8px rgba(15, 23, 42, 0.12)' : 'none',
						};

						return el(
							Card,
							{ className: 'twp-card' },
							el(
								CardBody,
								null,
								el('h2', { className: 'twp-card-title' }, 'Personalización del Botón y Banderas'),
								el(SelectControl, {
									label: 'Modo de visualización del selector',
									value: activeDisplayMode,
									options: [
										{ label: 'Botón desplegable (Dropdown)', value: 'dropdown' },
										{ label: 'Solo banderas en fila horizontal', value: 'flags_row' },
									],
									onChange: (val) => setBtnField('display_mode', val),
								}),
								el(
									'div',
									{ className: 'twp-preview-box' },
									el('span', { className: 'twp-preview-label' }, 'Vista previa en vivo:'),
									isFlagsRow
										? el(
												'div',
												{ style: flagsRowPreviewStyle },
												[
													['linear-gradient(90deg, #D91023 33%, #FFF 33%, #FFF 66%, #D91023 66%)', true],
													['repeating-linear-gradient(180deg, #B22234 0 2px, #FFF 2px 4px)', false],
													['linear-gradient(90deg, #002395 33%, #FFF 33%, #FFF 66%, #ED2939 66%)', false],
													['linear-gradient(135deg, #009C3B 0%, #FFDF00 50%, #002776 100%)', false],
												].map(([bg, isActive], idx) =>
													el('span', {
														key: idx,
														style: {
															display: 'inline-block',
															width: `${flagW}px`,
															height: `${flagH}px`,
															background: bg,
															borderRadius: '3px',
															boxShadow: isActive ? '0 0 0 2px rgba(37,99,235,0.6)' : '0 0 0 1px rgba(0,0,0,0.12)',
														},
													})
												)
											)
										: el(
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
															width: `${flagW}px`,
															height: `${flagH}px`,
															background: 'linear-gradient(90deg, #D91023 33%, #FFF 33%, #FFF 66%, #D91023 66%)',
															borderRadius: '2px',
															boxShadow: '0 0 0 1px rgba(0,0,0,0.12)',
														},
													}),
												btn.show_names !== false && el('span', null, previewText),
												el('span', { style: { color: btn.icon_color || '#4b5563' } }, '▾')
											)
								),
								isFlagsRow
									? el(
											'div',
											{ className: 'twp-grid-two' },
											el(
												'div',
												null,
												el('p', { className: 'twp-section-label' }, 'Tamaño y Espaciado de Banderas'),
												el(RangeControl, { label: 'Tamaño de las banderas (px)', value: flagW, min: 14, max: 56, onChange: (v) => setBtnField('flag_size', v) }),
												el(RangeControl, { label: 'Separación entre banderas (px)', value: Number(btn.flags_row_gap ?? 8), min: 2, max: 32, onChange: (v) => setBtnField('flags_row_gap', v) })
											),
											el(
												'div',
												null,
												el('p', { className: 'twp-section-label' }, 'Fondo de la Fila de Banderas'),
												el(ToggleControl, {
													label: 'Colocar color de fondo (desactivado = fondo transparente)',
													checked: Boolean(btn.flags_row_bg_enabled),
													onChange: (v) => setBtnField('flags_row_bg_enabled', v),
												}),
												btn.flags_row_bg_enabled &&
													el(
														'label',
														{ className: 'twp-color-field', style: { maxWidth: '160px', marginBottom: '12px' } },
														el('span', null, 'Color de fondo'),
														el('input', {
															type: 'color',
															value: btn.flags_row_bg_color || '#ffffff',
															onChange: (e) => setBtnField('flags_row_bg_color', e.target.value),
														})
													),
												btn.flags_row_bg_enabled &&
													el(RangeControl, {
														label: 'Borde redondeado del fondo (px)',
														value: Number(btn.border_radius ?? 8),
														min: 0,
														max: 32,
														onChange: (v) => setBtnField('border_radius', v),
													})
											)
										)
									: el(
											'div',
											{ className: 'twp-grid-two' },
									el(
										'div',
										null,
										el('p', { className: 'twp-section-label' }, 'Color Style del Botón'),
										el(
											'div',
											{ className: 'twp-style-presets' },
											Object.entries(COLOR_STYLE_PRESETS).map(([key, preset]) =>
												el(
													'button',
													{
														key,
														type: 'button',
														className: `twp-style-preset ${activeColorStyle === key ? 'is-active' : ''}`,
														onClick: () => applyColorStyle(key),
													},
													el(
														'span',
														{
															className: 'twp-style-swatch',
															style: {
																backgroundColor: key === 'link2' ? 'transparent' : preset.bg_color,
																borderColor: key === 'link2' ? '#2563eb' : preset.border_color,
																color: preset.text_color,
															},
														},
														'A'
													),
													el('span', null, preset.label)
												)
											)
										),
										el('p', { className: 'twp-section-label' }, 'Colores y Tamaño'),
										el(
											'div',
											{ className: 'twp-color-grid' },
											[
												['bg_color', 'Fondo'],
												['bg_hover_color', 'Hover'],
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
										el(RangeControl, { label: 'Tamaño de bandera (px)', value: flagW, min: 14, max: 56, onChange: (v) => setBtnField('flag_size', v) })
									),
									el(
										'div',
										null,
										el('p', { className: 'twp-section-label' }, 'Tipografía y Texto'),
										el(TextControl, {
											label: 'Texto personalizado (opcional)',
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

					if (tab.name === 'cache') {
						return el(
							'div',
							{ className: 'twp-grid-two' },
							el(
								Card,
								{ className: 'twp-card' },
								el(
									CardBody,
									null,
									el('h2', { className: 'twp-card-title' }, 'Estado de la Caché Instantánea'),
									el(
										'div',
										{ className: 'twp-stats-grid' },
										el('div', { className: 'twp-stat-box' }, el('span', { className: 'twp-stat-value' }, String(stats.total || 0)), el('span', { className: 'twp-stat-label' }, 'Cadenas en caché MySQL')),
										el('div', { className: 'twp-stat-box' }, el('span', { className: 'twp-stat-value' }, String((settings.target_langs || []).length + 1)), el('span', { className: 'twp-stat-label' }, 'Idiomas activos'))
									),
									el(Button, { variant: 'secondary', isDestructive: true, onClick: flushCache }, 'Purgar toda la caché de traducciones')
								)
							),
							el(
								Card,
								{ className: 'twp-card' },
								el(
									CardBody,
									null,
									el('h2', { className: 'twp-card-title' }, 'Motor Open Source y Avanzado'),
									el(TextControl, {
										label: 'Instancia propia de LibreTranslate (opcional)',
										help: 'Déjalo vacío para usar el motor automático gratuito ultra-rápido.',
										placeholder: 'https://tu-libretranslate.dominio.com/translate',
										value: settings.libretranslate_url || '',
										onChange: (libretranslate_url) => setSettings({ ...settings, libretranslate_url }),
									}),
									el(ToggleControl, {
										label: 'Eliminar tablas y datos al desinstalar el plugin',
										checked: Boolean(settings.delete_data_on_uninstall),
										onChange: (delete_data_on_uninstall) => setSettings({ ...settings, delete_data_on_uninstall }),
									}),
									el(Button, { variant: 'primary', onClick: () => saveSettings(settings) }, 'Guardar opciones avanzadas')
								)
							)
						);
					}

					// Guía de Uso y Autor
					return el(
						'div',
						{ className: 'twp-grid-two' },
						el(
							Card,
							{ className: 'twp-card' },
							el(
								CardBody,
								null,
								el('h2', { className: 'twp-card-title' }, 'Guía Rápida de Uso'),
								el(
									'div',
									{ className: 'twp-steps' },
									[
										['1', 'Activa idiomas y banderas', 'En Idiomas y Banderas elige tus idiomas (Inglés, Italiano, Portugués, Japonés, etc.) y la bandera de país (Perú por defecto para Español).'],
										['2', 'Coloca el selector en tu web', 'Inserta [traducewp_switcher], [traducewp_switcher style="floating"] o [traducewp_switcher style="inline"] en tu menú, Elementor, Divi o Gutenberg.'],
										['3', 'Personaliza el diseño del botón', 'Usa Estilo del Botón para ajustar colores, ícono, tamaño, tipografía y texto con vista previa en vivo.'],
										['4', 'Mantén TraduceWP actualizado', 'En Plugins pulsa «Buscar actualizaciones» junto a TraduceWP para instalar nuevas mejoras en 1 clic.'],
									].map(([num, title, desc]) =>
										el(
											'div',
											{ key: num, className: 'twp-step' },
											el('span', { className: 'twp-step__num' }, num),
											el('div', null, el('strong', null, title), el('p', null, desc))
										)
									)
								)
							)
						),
						el(
							Card,
							{ className: 'twp-card twp-author-card' },
							el(
								CardBody,
								null,
								el(
									'div',
									{ className: 'twp-author-hero' },
									adminData.iconUrl && el('img', { src: adminData.iconUrl, alt: 'TraduceWP', width: 56, height: 56, className: 'twp-author-avatar' }),
									el(
										'div',
										null,
										el('span', { className: 'twp-pill' }, 'Autor del Plugin'),
										el('h2', { className: 'twp-author-name' }, 'Abel Daza (AbelDM)'),
										el('p', { className: 'twp-author-role' }, 'Desarrollador WordPress & Arquitecto Web')
									)
								),
								el(
									'p',
									{ className: 'twp-author-bio' },
									'TraduceWP nació para ofrecer traducción multilingüe instantánea, completa y 100% libre de API Keys de pago, combinando velocidad extrema con diseño adaptable a cualquier tema de WordPress.'
								),
								el(
									'div',
									{ className: 'twp-author-meta' },
									el('div', null, el('span', null, 'Versión'), el('strong', null, `v${adminData.version || '1.3.0'}`)),
									el('div', null, el('span', null, 'Licencia'), el('strong', null, 'GPL-2.0+')),
									el('div', null, el('span', null, 'Requisitos'), el('strong', null, 'WP 6.5+ · PHP 8.2+'))
								),
								el(
									'div',
									{ className: 'twp-author-links' },
									el('a', { className: 'button button-primary', href: 'https://github.com/AbelDM/TraduceWP', target: '_blank', rel: 'noopener noreferrer' }, 'Repositorio en GitHub'),
									el('a', { className: 'button button-secondary', href: 'https://github.com/AbelDM', target: '_blank', rel: 'noopener noreferrer' }, 'Perfil de AbelDM')
								)
							)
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
