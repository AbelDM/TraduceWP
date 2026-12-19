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

export default function LanguageSettings({ settings, languages, onSave }) {
	const [form, setForm] = useState({ ...settings });
	const langEntries = Object.entries(languages);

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
					label="Estructura de URLs SEO"
					value={form.url_structure}
					options={[
						{ label: 'Subdirectorios (/en/, /fr/) — Recomendado', value: 'subdirectory' },
						{ label: 'Subdominios (en.tudominio.com)', value: 'subdomain' },
						{ label: 'Dominios independientes', value: 'domain' },
					]}
					onChange={(url_structure) => setForm({ ...form, url_structure })}
				/>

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
