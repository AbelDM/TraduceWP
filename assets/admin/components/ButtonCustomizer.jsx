import { useState } from '@wordpress/element';
import {
	Card,
	CardHeader,
	CardBody,
	TextControl,
	SelectControl,
	RangeControl,
	ToggleControl,
	Button,
} from '@wordpress/components';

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

export default function ButtonCustomizer({ settings, onSave }) {
	const [btn, setBtn] = useState({ ...(settings.button_style || {}) });
	const [hovered, setHovered] = useState(false);

	const setField = (key, value) => setBtn({ ...btn, [key]: value });

	const applyColorStyle = (styleKey) => {
		const preset = COLOR_STYLE_PRESETS[styleKey];
		if (!preset) return;
		setBtn({
			...btn,
			color_style: styleKey,
			bg_color: preset.bg_color,
			bg_hover_color: preset.bg_hover_color,
			text_color: preset.text_color,
			icon_color: preset.icon_color,
			border_color: preset.border_color,
		});
	};

	const activeColorStyle = btn.color_style || 'default';
	const isLink2 = activeColorStyle === 'link2';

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

	return (
		<Card className="twp-card">
			<CardHeader>
				<h2>Personalización del Botón de Idiomas</h2>
			</CardHeader>
			<CardBody>
				<div className="twp-preview-box">
					<span className="twp-preview-label">Vista previa en tiempo real:</span>
					<button
						type="button"
						style={previewStyle}
						onMouseEnter={() => setHovered(true)}
						onMouseLeave={() => setHovered(false)}
					>
						{btn.show_flags !== false && (
							<svg width={btn.flag_size ?? 20} height={Math.round((btn.flag_size ?? 20) * 0.7)} viewBox="0 0 20 14" aria-hidden="true">
								<rect width="20" height="14" rx="2" fill="#FFF" />
								<rect width="6.7" height="14" fill="#D91023" />
								<rect x="13.3" width="6.7" height="14" fill="#D91023" />
							</svg>
						)}
						{btn.show_names !== false && <span>{previewText}</span>}
						<svg width="12" height="12" viewBox="0 0 12 12" fill="none" style={{ color: btn.icon_color || '#4b5563' }}>
							<path d="M3 4.5L6 7.5L9 4.5" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" />
						</svg>
					</button>
				</div>

				<div className="twp-grid-two">
					<div>
						<p className="twp-section-label">Color Style del Botón</p>
						<div className="twp-style-presets">
							{Object.entries(COLOR_STYLE_PRESETS).map(([key, preset]) => (
								<button
									key={key}
									type="button"
									className={`twp-style-preset ${activeColorStyle === key ? 'is-active' : ''}`}
									onClick={() => applyColorStyle(key)}
								>
									<span
										className="twp-style-swatch"
										style={{
											backgroundColor: key === 'link2' ? 'transparent' : preset.bg_color,
											borderColor: key === 'link2' ? '#2563eb' : preset.border_color,
											color: preset.text_color,
										}}
									>
										A
									</span>
									<span>{preset.label}</span>
								</button>
							))}
						</div>

						<h3>Colores del Botón e Ícono</h3>
						<div className="twp-color-grid">
							<label className="twp-color-field">
								<span>Fondo</span>
								<input type="color" value={btn.bg_color || '#ffffff'} onChange={(e) => setField('bg_color', e.target.value)} />
							</label>
							<label className="twp-color-field">
								<span>Fondo (hover)</span>
								<input type="color" value={btn.bg_hover_color || '#f8fafc'} onChange={(e) => setField('bg_hover_color', e.target.value)} />
							</label>
							<label className="twp-color-field">
								<span>Texto</span>
								<input type="color" value={btn.text_color || '#111827'} onChange={(e) => setField('text_color', e.target.value)} />
							</label>
							<label className="twp-color-field">
								<span>Ícono / flecha</span>
								<input type="color" value={btn.icon_color || '#4b5563'} onChange={(e) => setField('icon_color', e.target.value)} />
							</label>
							<label className="twp-color-field">
								<span>Borde</span>
								<input type="color" value={btn.border_color || '#d1d5db'} onChange={(e) => setField('border_color', e.target.value)} />
							</label>
						</div>

						<h3>Tamaño y Forma</h3>
						<RangeControl
							label="Relleno vertical (px)"
							value={Number(btn.padding_y ?? 8)}
							onChange={(val) => setField('padding_y', val)}
							min={2}
							max={24}
						/>
						<RangeControl
							label="Relleno horizontal (px)"
							value={Number(btn.padding_x ?? 14)}
							onChange={(val) => setField('padding_x', val)}
							min={6}
							max={36}
						/>
						<RangeControl
							label="Borde redondeado (px)"
							value={Number(btn.border_radius ?? 8)}
							onChange={(val) => setField('border_radius', val)}
							min={0}
							max={32}
						/>
						<RangeControl
							label="Tamaño de bandera (px)"
							value={Number(btn.flag_size ?? 20)}
							onChange={(val) => setField('flag_size', val)}
							min={12}
							max={36}
						/>
					</div>

					<div>
						<h3>Tipografía y Texto del Botón</h3>
						<TextControl
							label="Texto personalizado del botón (opcional)"
							help="Déjalo vacío para mostrar el idioma activo. Puedes usar {lang} o {code} (ej. Idioma: {code})."
							value={btn.custom_label || ''}
							onChange={(val) => setField('custom_label', val)}
						/>
						<SelectControl
							label="Fuente (font-family)"
							value={btn.font_family || 'inherit'}
							options={FONT_OPTIONS}
							onChange={(val) => setField('font_family', val)}
						/>
						<RangeControl
							label="Tamaño de fuente (px)"
							value={Number(btn.font_size ?? 14)}
							onChange={(val) => setField('font_size', val)}
							min={10}
							max={26}
						/>
						<SelectControl
							label="Grosor de fuente (font-weight)"
							value={String(btn.font_weight || '500')}
							options={WEIGHT_OPTIONS}
							onChange={(val) => setField('font_weight', val)}
						/>
						<SelectControl
							label="Transformación del texto"
							value={btn.text_transform || 'none'}
							options={TRANSFORM_OPTIONS}
							onChange={(val) => setField('text_transform', val)}
						/>
						<ToggleControl
							label="Mostrar bandera en el botón"
							checked={btn.show_flags !== false}
							onChange={(val) => setField('show_flags', val)}
						/>
						<ToggleControl
							label="Mostrar texto del idioma en el botón"
							checked={btn.show_names !== false}
							onChange={(val) => setField('show_names', val)}
						/>
					</div>
				</div>

				<Button variant="primary" onClick={() => onSave({ button_style: btn })}>
					Guardar estilo del botón
				</Button>
			</CardBody>
		</Card>
	);
}
