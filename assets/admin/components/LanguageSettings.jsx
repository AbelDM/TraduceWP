import { useState } from '@wordpress/element';
import {
	Card,
	CardHeader,
	CardBody,
	SelectControl,
	CheckboxControl,
	ToggleControl,
	TextareaControl,
	Button,
} from '@wordpress/components';

export default function LanguageSettings({ settings, languages, flagOptions = {}, onSave }) {
	const [form, setForm] = useState({ ...settings });
	const langEntries = Object.entries(languages);
	const activeLangs = [form.source_lang, ...(form.target_langs || [])];

	const setFlagVariant = (langCode, countryCode) => {
		setForm({
			...form,
			flag_variants: {
				...(form.flag_variants || {}),
				[langCode]: countryCode,
			},
		});
	};

	const toggleTarget = (code, checked) => {
		const next = checked
			? [...new Set([...(form.target_langs || []), code])]
			: (form.target_langs || []).filter((item) => item !== code);
		setForm({ ...form, target_langs: next });
	};

	return (
		<Card className="twp-card">
			<CardHeader>
				<h2>Configuración de Idiomas y SEO Internacional</h2>
			</CardHeader>
			<CardBody>
				<SelectControl
					label="Idioma origen del sitio"
					value={form.source_lang}
					options={langEntries.map(([code, name]) => ({ label: `${name} (${code})`, value: code }))}
					onChange={(source_lang) =>
						setForm({
							...form,
							source_lang,
							target_langs: (form.target_langs || []).filter((l) => l !== source_lang),
						})
					}
				/>

				<div className="twp-lang-grid">
					<p className="twp-section-label">Idiomas destino activos</p>
					<div className="twp-checkbox-grid">
						{langEntries
							.filter(([code]) => code !== form.source_lang)
							.map(([code, name]) => (
								<CheckboxControl
									key={code}
									label={`${name} (${code})`}
									checked={(form.target_langs || []).includes(code)}
									onChange={(checked) => toggleTarget(code, checked)}
								/>
							))}
					</div>
				</div>

				<SelectControl
					label="Modo de traducción en el frontend"
					value={form.translation_mode || 'instant'}
					options={[
						{ label: 'Instantáneo (sin recargar la página ni cambiar URL /en/) — Recomendado', value: 'instant' },
						{ label: 'URLs SEO multilingües (/en/, subdominios o dominios)', value: 'seo_url' },
					]}
					onChange={(translation_mode) => setForm({ ...form, translation_mode })}
				/>

				<div className="twp-flag-variants">
					<p className="twp-section-label">Banderas por país (personalizables)</p>
					<div className="twp-grid-two">
						{Object.entries(flagOptions)
							.filter(([langCode]) => activeLangs.includes(langCode))
							.map(([langCode, countries]) => (
								<SelectControl
									key={langCode}
									label={`Bandera para ${languages[langCode] || langCode.toUpperCase()}`}
									value={(form.flag_variants && form.flag_variants[langCode]) || Object.keys(countries)[0]}
									options={Object.entries(countries).map(([cCode, cName]) => ({
										label: cName,
										value: cCode,
									}))}
									onChange={(countryCode) => setFlagVariant(langCode, countryCode)}
								/>
							))}
					</div>
				</div>

				{form.translation_mode === 'seo_url' && (
					<SelectControl
						label="Estructura de URLs SEO"
						value={form.url_structure}
						options={[
							{ label: 'Subdirectorios (/en/, /fr/) — Recomendado', value: 'subdirectory' },
							{ label: 'Subdominios (en.tudominio.com)', value: 'subdomain' },
							{ label: 'Dominios independientes', value: 'domain' },
						]}
						onChange={(url_structure) => setForm({ ...form, url_structure })}
					/>
				)}

				<SelectControl
					label="Detección de idioma del navegador (Accept-Language)"
					value={form.browser_detect_mode}
					options={[
						{ label: 'Banner de sugerencia no intrusivo', value: 'banner' },
						{ label: 'Desactivado', value: 'off' },
					]}
					onChange={(browser_detect_mode) =>
						setForm({ ...form, browser_detect: browser_detect_mode !== 'off', browser_detect_mode })
					}
				/>

				<ToggleControl
					label="Traducir slugs de URLs (posts, páginas y productos)"
					checked={Boolean(form.translate_slugs)}
					onChange={(translate_slugs) => setForm({ ...form, translate_slugs })}
				/>
				<ToggleControl
					label="Traducir títulos SEO, metadescripciones y Open Graph (Yoast / Rank Math / SEOPress)"
					checked={Boolean(form.translate_seo_meta)}
					onChange={(translate_seo_meta) => setForm({ ...form, translate_seo_meta })}
				/>
				<ToggleControl
					label="Traducir WooCommerce (checkout AJAX, variaciones y correos)"
					checked={Boolean(form.translate_woocommerce)}
					onChange={(translate_woocommerce) => setForm({ ...form, translate_woocommerce })}
				/>

				<TextareaControl
					label="Rutas excluidas (una por línea)"
					value={(form.excluded_paths || []).join('\n')}
					onChange={(val) =>
						setForm({
							...form,
							excluded_paths: val.split('\n').map((s) => s.trim()).filter(Boolean),
						})
					}
				/>

				<Button variant="primary" onClick={() => onSave(form)}>
					Guardar idiomas y SEO
				</Button>
			</CardBody>
		</Card>
	);
}
