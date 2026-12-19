import { useState } from '@wordpress/element';
import {
	Card,
	CardHeader,
	CardBody,
	SelectControl,
	CheckboxControl,
	ToggleControl,
	TextControl,
	Button,
} from '@wordpress/components';

export default function LanguageSettings({ settings, languages, flagOptions = {}, onSave }) {
	const [form, setForm] = useState({ ...settings });
	const langEntries = Object.entries(languages);
	const activeLangs = [form.source_lang, ...(form.target_langs || [])];

	const toggleTarget = (code, checked) => {
		const next = checked
			? [...new Set([...(form.target_langs || []), code])]
			: (form.target_langs || []).filter((item) => item !== code);
		setForm({ ...form, target_langs: next });
	};

	const setFlagVariant = (langCode, countryCode) => {
		setForm({
			...form,
			flag_variants: {
				...(form.flag_variants || {}),
				[langCode]: countryCode,
			},
		});
	};

	return (
		<Card className="twp-card">
			<CardHeader>
				<h2>Idiomas y Banderas por País</h2>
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
					<p className="twp-section-label">Idiomas disponibles en el selector</p>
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

				<div className="twp-flag-variants">
					<p className="twp-section-label">Bandera por país para cada idioma</p>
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

				<SelectControl
					label="Detección automática de idioma del navegador (Accept-Language)"
					value={form.browser_detect_mode || 'banner'}
					options={[
						{ label: 'Banner de sugerencia no intrusivo', value: 'banner' },
						{ label: 'Desactivado', value: 'off' },
					]}
					onChange={(browser_detect_mode) =>
						setForm({ ...form, browser_detect: browser_detect_mode !== 'off', browser_detect_mode })
					}
				/>

				<ToggleControl
					label="Traducir fragmentos dinámicos de WooCommerce (checkout AJAX y correos)"
					checked={Boolean(form.translate_woocommerce)}
					onChange={(translate_woocommerce) => setForm({ ...form, translate_woocommerce })}
				/>

				<TextControl
					label="Instancia propia de LibreTranslate (opcional, Open Source)"
					help="Déjalo vacío para usar el motor automático gratuito de ultra baja latencia."
					placeholder="https://tu-libretranslate.dominio.com/translate"
					value={form.libretranslate_url || ''}
					onChange={(libretranslate_url) => setForm({ ...form, libretranslate_url })}
				/>

				<Button variant="primary" onClick={() => onSave(form)}>
					Guardar idiomas y banderas
				</Button>
			</CardBody>
		</Card>
	);
}
