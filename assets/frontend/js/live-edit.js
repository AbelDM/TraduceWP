/**
 * TraduceWP Live Edit — Editor Visual en Tiempo Real para Administradores.
 * Permite hacer clic sobre cualquier texto traducido (<twp-edit>), editarlo y bloquearlo.
 */
(() => {
	'use strict';

	const cfg = window.twpLiveEdit;
	if (!cfg || !cfg.restUrl || !cfg.nonce) {
		return;
	}

	let activeNode = null;
	let modalEl = null;

	function createModal() {
		const wrapper = document.createElement('div');
		wrapper.className = 'twp-le-backdrop notranslate';
		wrapper.setAttribute('translate', 'no');
		wrapper.hidden = true;

		wrapper.innerHTML = `
			<div class="twp-le-modal" role="dialog" aria-modal="true">
				<h3 class="twp-le-title"></h3>
				<label class="twp-le-label twp-le-orig-label"></label>
				<textarea class="twp-le-input twp-le-orig" rows="3" readonly></textarea>
				<label class="twp-le-label twp-le-trans-label"></label>
				<textarea class="twp-le-input twp-le-trans" rows="4"></textarea>
				<label class="twp-le-check">
					<input type="checkbox" class="twp-le-lock" checked />
					<span class="twp-le-lock-label"></span>
				</label>
				<div class="twp-le-status" aria-live="polite"></div>
				<div class="twp-le-actions">
					<button type="button" class="twp-le-btn twp-le-cancel"></button>
					<button type="button" class="twp-le-btn twp-le-btn--primary twp-le-save"></button>
				</div>
			</div>
		`;

		wrapper.querySelector('.twp-le-title').textContent = cfg.i18n.title;
		wrapper.querySelector('.twp-le-orig-label').textContent = cfg.i18n.original;
		wrapper.querySelector('.twp-le-trans-label').textContent = cfg.i18n.translation;
		wrapper.querySelector('.twp-le-lock-label').textContent = cfg.i18n.lock;
		wrapper.querySelector('.twp-le-cancel').textContent = cfg.i18n.cancel;
		wrapper.querySelector('.twp-le-save').textContent = cfg.i18n.save;

		wrapper.querySelector('.twp-le-cancel').addEventListener('click', closeModal);
		wrapper.addEventListener('click', (e) => {
			if (e.target === wrapper) {
				closeModal();
			}
		});
		wrapper.querySelector('.twp-le-save').addEventListener('click', saveTranslation);

		document.body.appendChild(wrapper);
		return wrapper;
	}

	function openModal(node) {
		if (!modalEl) {
			modalEl = createModal();
		}

		activeNode = node;
		modalEl.querySelector('.twp-le-orig').value = node.getAttribute('data-twp-orig') || '';
		modalEl.querySelector('.twp-le-trans').value = node.textContent || '';
		modalEl.querySelector('.twp-le-lock').checked = true;
		modalEl.querySelector('.twp-le-status').textContent = '';
		modalEl.hidden = false;
		modalEl.querySelector('.twp-le-trans').focus();
	}

	function closeModal() {
		if (modalEl) {
			modalEl.hidden = true;
		}
		activeNode = null;
	}

	async function saveTranslation() {
		if (!activeNode || !modalEl) {
			return;
		}

		const saveBtn = modalEl.querySelector('.twp-le-save');
		const statusEl = modalEl.querySelector('.twp-le-status');
		const sourceText = activeNode.getAttribute('data-twp-orig') || '';
		const context = activeNode.getAttribute('data-twp-ctx') || 'general';
		const translatedText = modalEl.querySelector('.twp-le-trans').value.trim();
		const lock = modalEl.querySelector('.twp-le-lock').checked;

		if (!translatedText) {
			statusEl.textContent = cfg.i18n.error;
			return;
		}

		saveBtn.disabled = true;
		statusEl.textContent = cfg.i18n.saving;

		try {
			const response = await fetch(cfg.restUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: {
					'Content-Type': 'application/json',
					'X-WP-Nonce': cfg.nonce,
				},
				body: JSON.stringify({
					source_text: sourceText,
					translated_text: translatedText,
					target_lang: cfg.targetLang,
					context,
					lock,
				}),
			});

			const data = await response.json();
			if (!response.ok || !data.saved) {
				throw new Error(data.message || cfg.i18n.error);
			}

			// Actualizar inmediatamente todos los nodos en pantalla con el mismo hash.
			const hash = activeNode.getAttribute('data-twp-hash');
			document.querySelectorAll(`twp-edit[data-twp-hash="${CSS.escape(hash)}"]`).forEach((el) => {
				el.textContent = translatedText;
				el.classList.add('is-saved');
			});

			statusEl.textContent = cfg.i18n.saved;
			setTimeout(closeModal, 550);
		} catch (err) {
			statusEl.textContent = err.message || cfg.i18n.error;
		} finally {
			saveBtn.disabled = false;
		}
	}

	document.addEventListener('click', (e) => {
		const target = e.target.closest('twp-edit.twp-editable');
		if (!target) {
			return;
		}

		e.preventDefault();
		e.stopPropagation();
		openModal(target);
	});

	document.addEventListener('keydown', (e) => {
		if (e.key === 'Escape' && modalEl && !modalEl.hidden) {
			closeModal();
		}
	});
})();
