import { useState } from '@wordpress/element';
import {
	Card,
	CardHeader,
	CardBody,
	TextControl,
	SelectControl,
	Button,
} from '@wordpress/components';

export default function GlossaryManager({ items, languages, onAdd, onDelete }) {
	const [rule, setRule] = useState({
		source_term: '',
		target_term: '',
		source_lang: '*',
		target_lang: '*',
		rule_type: 'do_not_translate',
	});

	const langOptions = [
		{ label: 'Todos (*)', value: '*' },
		...Object.entries(languages).map(([code, name]) => ({ label: `${name} (${code})`, value: code })),
	];

	const submit = () => {
		if (!rule.source_term.trim()) {
			return;
		}
		onAdd(rule);
		setRule({ ...rule, source_term: '', target_term: '' });
	};

	return (
		<Card className="twp-card">
			<CardHeader>
				<h2>Glosario Personalizado y Exclusiones (Marcas / SKUs)</h2>
			</CardHeader>
			<CardBody>
				<div className="twp-glossary-form">
					<SelectControl
						label="Tipo de regla"
						value={rule.rule_type}
						options={[
							{ label: 'No traducir nunca (Marca / SKU)', value: 'do_not_translate' },
							{ label: 'Reemplazo fijo de glosario', value: 'replace' },
						]}
						onChange={(rule_type) => setRule({ ...rule, rule_type })}
					/>
					<TextControl
						label="Término origen"
						value={rule.source_term}
						onChange={(source_term) => setRule({ ...rule, source_term })}
					/>
					{rule.rule_type === 'replace' && (
						<TextControl
							label="Traducción forzada"
							value={rule.target_term}
							onChange={(target_term) => setRule({ ...rule, target_term })}
						/>
					)}
					<SelectControl
						label="Idioma destino"
						value={rule.target_lang}
						options={langOptions}
						onChange={(target_lang) => setRule({ ...rule, target_lang })}
					/>
					<Button variant="primary" onClick={submit}>
						Añadir regla
					</Button>
				</div>

				<table className="widefat striped twp-table">
					<thead>
						<tr>
							<th>Término origen</th>
							<th>Tipo</th>
							<th>Traducción fija</th>
							<th>Idiomas</th>
							<th>Acción</th>
						</tr>
					</thead>
					<tbody>
						{items.length === 0 ? (
							<tr>
								<td colSpan="5">No hay reglas de glosario configuradas.</td>
							</tr>
						) : (
							items.map((row) => (
								<tr key={row.id}>
									<td><strong>{row.source_term}</strong></td>
									<td>{row.rule_type === 'do_not_translate' ? 'No traducir' : 'Reemplazo'}</td>
									<td>{row.target_term || '—'}</td>
									<td>{`${row.source_lang} → ${row.target_lang}`}</td>
									<td>
										<Button isDestructive variant="secondary" onClick={() => onDelete(row.id)}>
											Eliminar
										</Button>
									</td>
								</tr>
							))
						)}
					</tbody>
				</table>
			</CardBody>
		</Card>
	);
}
