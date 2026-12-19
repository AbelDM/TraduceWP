import { useState } from '@wordpress/element';
import {
	Card,
	CardHeader,
	CardBody,
	SelectControl,
	TextControl,
	Button,
} from '@wordpress/components';

const PROVIDERS = [
	{ id: 'libretranslate', label: 'LibreTranslate API Key (opcional, solo si tu servidor la requiere)' },
	{ id: 'deepl', label: 'DeepL Pro / Free API Key' },
	{ id: 'google', label: 'Google Cloud Translation API Key / Token' },
	{ id: 'google_project_id', label: 'Google Cloud Project ID (opcional para v3)' },
	{ id: 'openai', label: 'OpenAI API Key (GPT)' },
	{ id: 'anthropic', label: 'Anthropic API Key (Claude)' },
	{ id: 'gemini', label: 'Google Gemini API Key' },
];

export default function EngineCredentials({ settings, credentials, onSaveSettings, onSaveCredentials }) {
	const [engineForm, setEngineForm] = useState({
		default_engine: settings.default_engine || 'opensource',
		libretranslate_url: settings.libretranslate_url || '',
		tone: settings.tone || 'neutral',
		engine_models: { ...(settings.engine_models || {}) },
	});
	const [keyInputs, setKeyInputs] = useState({});

	const handleSaveKeys = () => {
		onSaveCredentials(keyInputs);
		setKeyInputs({});
	};

	return (
		<div className="twp-grid-two">
			<Card className="twp-card">
				<CardHeader>
					<h2>Motor Predeterminado y Tono de Voz</h2>
				</CardHeader>
				<CardBody>
					<SelectControl
						label="Motor de traducción principal"
						value={engineForm.default_engine}
						options={[
							{ label: 'Open Source Automático (LibreTranslate / MyMemory — Sin API Key)', value: 'opensource' },
							{ label: 'DeepL Pro', value: 'deepl' },
							{ label: 'Google Cloud Translation v3', value: 'google' },
							{ label: 'OpenAI (GPT)', value: 'openai' },
							{ label: 'Anthropic (Claude)', value: 'anthropic' },
							{ label: 'Google Gemini', value: 'gemini' },
						]}
						onChange={(default_engine) => setEngineForm({ ...engineForm, default_engine })}
					/>

					{engineForm.default_engine === 'opensource' && (
						<TextControl
							label="URL de instancia propia de LibreTranslate (opcional)"
							placeholder="https://translate.terraprint.co/translate"
							value={engineForm.libretranslate_url || ''}
							onChange={(libretranslate_url) => setEngineForm({ ...engineForm, libretranslate_url })}
						/>
					)}

					<SelectControl
						label="Tono de voz contextual"
						value={engineForm.tone}
						options={[
							{ label: 'Neutro', value: 'neutral' },
							{ label: 'Formal', value: 'formal' },
							{ label: 'Informal', value: 'informal' },
							{ label: 'Técnico', value: 'technical' },
							{ label: 'Comercial / Marketing', value: 'commercial' },
						]}
						onChange={(tone) => setEngineForm({ ...engineForm, tone })}
					/>

					<TextControl
						label="Modelo OpenAI"
						value={engineForm.engine_models.openai || 'gpt-4o-mini'}
						onChange={(val) =>
							setEngineForm({
								...engineForm,
								engine_models: { ...engineForm.engine_models, openai: val },
							})
						}
					/>
					<TextControl
						label="Modelo Anthropic Claude"
						value={engineForm.engine_models.anthropic || 'claude-3-5-haiku-latest'}
						onChange={(val) =>
							setEngineForm({
								...engineForm,
								engine_models: { ...engineForm.engine_models, anthropic: val },
							})
						}
					/>
					<TextControl
						label="Modelo Google Gemini"
						value={engineForm.engine_models.gemini || 'gemini-2.5-flash'}
						onChange={(val) =>
							setEngineForm({
								...engineForm,
								engine_models: { ...engineForm.engine_models, gemini: val },
							})
						}
					/>

					<Button variant="primary" onClick={() => onSaveSettings(engineForm)}>
						Guardar motor y tono
					</Button>
				</CardBody>
			</Card>

			<Card className="twp-card">
				<CardHeader>
					<h2>Credenciales Cifradas (Sodium / AES-256-GCM)</h2>
				</CardHeader>
				<CardBody>
					<p className="description">
						Las claves se cifran en servidor antes de guardarse en la base de datos y nunca se exponen en texto plano.
					</p>
					{PROVIDERS.map(({ id, label }) => {
						const state = credentials[id] || { configured: false, masked: '' };
						return (
							<TextControl
								key={id}
								type="password"
								autoComplete="new-password"
								label={`${label} ${state.configured ? `(${state.masked})` : '(Sin configurar)'}`}
								placeholder={state.configured ? 'Introduce nueva clave para reemplazar...' : 'Pega tu clave API...'}
								value={keyInputs[id] || ''}
								onChange={(val) => setKeyInputs({ ...keyInputs, [id]: val })}
							/>
						);
					})}

					<Button variant="primary" onClick={handleSaveKeys}>
						Cifrar y guardar claves API
					</Button>
				</CardBody>
			</Card>
		</div>
	);
}
