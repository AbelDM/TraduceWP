/**
 * TraduceWP Frontend Switcher, Portal Dropdown & Instant No-Reload Translator.
 * Vanilla JS puro (0 jQuery).
 *
 * Características:
 * 1. Portal en document.body con position: fixed y z-index máximo (2147483647) para
 *    que la lista de idiomas NUNCA quede debajo de otros botones, headers o capas.
 * 2. Cambio de idioma instantáneo sin recargar la página ni requerir slugs (/en/)
 *    usando el endpoint /wp-json/traducewp/v1/translate-batch (motores open source / caché 3 niveles).
 */
(() => {
	'use strict';

	const cfg = window.twpFrontend || {};
	const STORAGE_LANG_KEY = 'twp_selected_lang';
	const BANNER_DISMISS_KEY = 'twp_banner_dismissed';
	const SKIP_TAGS = new Set(['SCRIPT', 'STYLE', 'NOSCRIPT', 'CODE', 'PRE', 'TEXTAREA', 'SVG', 'MATH', 'TEMPLATE']);
	const TRANSLATABLE_ATTRS = ['placeholder', 'title', 'alt', 'aria-label'];

	const originalTextMap = new WeakMap();
	const originalAttrMap = new WeakMap();
	const clientCache = new Map(); // lang -> Map(original -> translated)
	let activeLang = cfg.currentLang || cfg.sourceLang || 'es';
	let isTranslating = false;

	/**
	 * Posiciona el menú desplegable como portal en document.body para evitar
	 * recortes por overflow:hidden o stacking contexts de temas/page builders.
	 */
	function positionPortalMenu(trigger, menu) {
		const rect = trigger.getBoundingClientRect();
		const vw = window.innerWidth;
		const vh = window.innerHeight;

		menu.style.position = 'fixed';
		menu.style.zIndex = '2147483647';
		menu.style.minWidth = `${Math.max(160, Math.round(rect.width))}px`;
		menu.style.visibility = 'hidden';
		menu.hidden = false;

		const menuRect = menu.getBoundingClientRect();
		let top = rect.bottom + 6;
		if (top + menuRect.height > vh - 12 && rect.top - menuRect.height - 6 > 12) {
			top = rect.top - menuRect.height - 6;
		}

		let left = rect.left;
		if (left + menuRect.width > vw - 12) {
			left = Math.max(12, rect.right - menuRect.width);
		}

		menu.style.top = `${Math.round(top)}px`;
		menu.style.left = `${Math.round(left)}px`;
		menu.style.right = 'auto';
		menu.style.bottom = 'auto';
		menu.style.visibility = 'visible';
	}

	function initSwitchers() {
		const switchers = document.querySelectorAll('.twp-switcher');
		if (!switchers.length) {
			return;
		}

		const portals = [];

		switchers.forEach((nav) => {
			const trigger = nav.querySelector('.twp-switcher__trigger');
			const menu = nav.querySelector('.twp-switcher__menu');
			if (!trigger || !menu) {
				return;
			}

			// Mover el menú directamente a <body> como portal con z-index máximo.
			menu.classList.add('twp-switcher__menu--portal');
			document.body.appendChild(menu);

			const close = () => {
				trigger.setAttribute('aria-expanded', 'false');
				menu.hidden = true;
			};

			const open = () => {
				portals.forEach((p) => {
					if (p.menu !== menu) {
						p.close();
					}
				});
				trigger.setAttribute('aria-expanded', 'true');
				positionPortalMenu(trigger, menu);
			};

			portals.push({ nav, trigger, menu, close });

			trigger.addEventListener('click', (e) => {
				e.preventDefault();
				e.stopPropagation();
				const isOpen = trigger.getAttribute('aria-expanded') === 'true';
				if (isOpen) {
					close();
				} else {
					open();
				}
			});

			menu.addEventListener('click', (e) => {
				const link = e.target.closest('a[data-twp-lang]');
				if (!link) {
					return;
				}
				close();
				if (cfg.mode === 'instant') {
					e.preventDefault();
					const lang = link.getAttribute('data-twp-lang');
					if (lang) {
						switchLanguageInstant(lang);
					}
				}
			});
		});

		// También soportar links en modo inline y banner sin recarga.
		document.addEventListener('click', (e) => {
			const link = e.target.closest('a[data-twp-lang]');
			if (link && !link.closest('.twp-switcher__menu--portal') && cfg.mode === 'instant') {
				e.preventDefault();
				const lang = link.getAttribute('data-twp-lang');
				if (lang) {
					switchLanguageInstant(lang);
				}
				return;
			}

			portals.forEach(({ nav, menu, close }) => {
				if (!menu.hidden && !nav.contains(e.target) && !menu.contains(e.target)) {
					close();
				}
			});
		});

		document.addEventListener('keydown', (e) => {
			if (e.key === 'Escape') {
				portals.forEach(({ close }) => close());
			}
		});

		const repositionOpen = () => {
			portals.forEach(({ trigger, menu }) => {
				if (!menu.hidden) {
					positionPortalMenu(trigger, menu);
				}
			});
		};

		window.addEventListener('scroll', repositionOpen, { passive: true });
		window.addEventListener('resize', repositionOpen, { passive: true });
	}

	/**
	 * Actualiza visualmente todos los conmutadores (bandera, etiqueta y estado activo).
	 */
	function syncSwitcherUI(lang) {
		document.documentElement.setAttribute('lang', lang);

		document.querySelectorAll('a[data-twp-lang]').forEach((a) => {
			const isMatch = a.getAttribute('data-twp-lang') === lang;
			a.classList.toggle('is-active', isMatch);
			const li = a.closest('li');
			if (li) {
				li.classList.toggle('is-active', isMatch);
				if (li.hasAttribute('aria-selected')) {
					li.setAttribute('aria-selected', isMatch ? 'true' : 'false');
				}
			}
		});

		const sampleLink = document.querySelector(`.twp-switcher__menu--portal a[data-twp-lang="${CSS.escape(lang)}"]`)
			|| document.querySelector(`.twp-switcher a[data-twp-lang="${CSS.escape(lang)}"]`);

		if (!sampleLink) {
			return;
		}

		const sampleFlag = sampleLink.querySelector('.twp-flag');
		const sampleLabel = sampleLink.querySelector('.twp-switcher__label');

		document.querySelectorAll('.twp-switcher__trigger').forEach((trigger) => {
			const flagSlot = trigger.querySelector('.twp-switcher__flag-slot');
			const labelSlot = trigger.querySelector('.twp-switcher__label');
			if (flagSlot && sampleFlag) {
				flagSlot.innerHTML = sampleFlag.outerHTML;
			}
			if (labelSlot && sampleLabel) {
				labelSlot.textContent = sampleLabel.textContent;
			}
		});
	}

	function isExcludedElement(el) {
		if (!el) return true;
		if (SKIP_TAGS.has(el.tagName)) return true;
		if (el.closest('.notranslate, [translate="no"], #wpadminbar')) return true;
		return false;
	}

	function collectTranslatableNodes() {
		const textNodes = [];
		const attrItems = [];
		const uniqueTexts = new Set();

		const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT, {
			acceptNode(node) {
				if (!node.parentElement || isExcludedElement(node.parentElement)) {
					return NodeFilter.FILTER_REJECT;
				}
				const orig = originalTextMap.has(node) ? originalTextMap.get(node) : node.nodeValue;
				const trimmed = (orig || '').trim();
				if (trimmed.length < 2 || !/\p{L}{2,}/u.test(trimmed)) {
					return NodeFilter.FILTER_SKIP;
				}
				return NodeFilter.FILTER_ACCEPT;
			},
		});

		let current;
		while ((current = walker.nextNode())) {
			if (!originalTextMap.has(current)) {
				originalTextMap.set(current, current.nodeValue);
			}
			const raw = originalTextMap.get(current);
			const trimmed = raw.trim();
			textNodes.push({ node: current, raw, trimmed });
			uniqueTexts.add(trimmed);
		}

		document.querySelectorAll('[placeholder], [title], [alt], [aria-label]').forEach((el) => {
			if (isExcludedElement(el)) return;
			if (!originalAttrMap.has(el)) {
				const snapshot = {};
				TRANSLATABLE_ATTRS.forEach((attr) => {
					const val = el.getAttribute(attr);
					if (val && /\p{L}{2,}/u.test(val)) {
						snapshot[attr] = val;
					}
				});
				originalAttrMap.set(el, snapshot);
			}
			const snapshot = originalAttrMap.get(el);
			Object.entries(snapshot).forEach(([attr, val]) => {
				const trimmed = val.trim();
				if (trimmed) {
					attrItems.push({ el, attr, val: trimmed });
					uniqueTexts.add(trimmed);
				}
			});
		});

		return { textNodes, attrItems, uniqueTexts: Array.from(uniqueTexts) };
	}

	function restoreOriginalLanguage() {
		const { textNodes, attrItems } = collectTranslatableNodes();
		textNodes.forEach(({ node, raw }) => {
			node.nodeValue = raw;
		});
		attrItems.forEach(({ el, attr, val }) => {
			el.setAttribute(attr, val);
		});
	}

	function applyTranslationsToDOM(textNodes, attrItems, langMap) {
		textNodes.forEach(({ node, raw, trimmed }) => {
			const translated = langMap.get(trimmed);
			if (translated) {
				node.nodeValue = raw.replace(trimmed, translated);
			}
		});
		attrItems.forEach(({ el, attr, val }) => {
			const translated = langMap.get(val);
			if (translated) {
				el.setAttribute(attr, translated);
			}
		});
	}

	/**
	 * Cambia de idioma en la página actual sin recargar ni modificar el slug de la URL.
	 */
	async function switchLanguageInstant(targetLang) {
		if (isTranslating) {
			return;
		}

		activeLang = targetLang;
		try {
			window.localStorage.setItem(STORAGE_LANG_KEY, targetLang);
		} catch (_) {
			// Ignorar en modo privado estricto.
		}
		document.cookie = `twp_lang=${encodeURIComponent(targetLang)}; path=/; SameSite=Lax`;

		syncSwitcherUI(targetLang);

		const banner = document.querySelector('[data-twp-banner]');
		if (banner) {
			banner.hidden = true;
		}

		if (targetLang === (cfg.sourceLang || 'es')) {
			restoreOriginalLanguage();
			return;
		}

		if (!cfg.batchEndpoint) {
			return;
		}

		isTranslating = true;
		document.documentElement.classList.add('twp-is-translating');

		try {
			const { textNodes, attrItems, uniqueTexts } = collectTranslatableNodes();
			if (!clientCache.has(targetLang)) {
				clientCache.set(targetLang, new Map());
			}
			const langMap = clientCache.get(targetLang);

			const missing = uniqueTexts.filter((t) => !langMap.has(t));

			// Enviar en lotes de 80 cadenas para respuestas rápidas sin bloquear la interfaz.
			for (let i = 0; i < missing.length; i += 80) {
				const chunk = missing.slice(i, i + 80);
				const res = await fetch(cfg.batchEndpoint, {
					method: 'POST',
					headers: { 'Content-Type': 'application/json' },
					body: JSON.stringify({
						texts: chunk,
						target_lang: targetLang,
					}),
				});

				if (!res.ok) {
					break;
				}

				const data = await res.json();
				if (data && data.translations && typeof data.translations === 'object') {
					Object.entries(data.translations).forEach(([orig, trans]) => {
						langMap.set(orig, trans);
					});
				}

				// Aplicar progresivamente cada lote en pantalla.
				applyTranslationsToDOM(textNodes, attrItems, langMap);
			}

			applyTranslationsToDOM(textNodes, attrItems, langMap);
		} catch (_) {
			// Degradación silenciosa manteniendo textos originales si falla la red.
		} finally {
			isTranslating = false;
			document.documentElement.classList.remove('twp-is-translating');
		}
	}

	function initBrowserBanner() {
		const banner = document.querySelector('[data-twp-banner]');
		if (!banner) {
			return;
		}

		try {
			if (window.localStorage.getItem(BANNER_DISMISS_KEY) === '1' || window.localStorage.getItem(STORAGE_LANG_KEY)) {
				return;
			}
		} catch (_) {
			// Ignorar.
		}

		banner.hidden = false;

		const closeBtn = banner.querySelector('.twp-banner__close');
		if (closeBtn) {
			closeBtn.addEventListener('click', () => {
				banner.hidden = true;
				try {
					window.localStorage.setItem(BANNER_DISMISS_KEY, '1');
				} catch (_) {
					// Sin acción.
				}
			});
		}
	}

	function patchAjaxLangHeader() {
		if (!window.XMLHttpRequest) {
			return;
		}

		const origOpen = window.XMLHttpRequest.prototype.open;
		window.XMLHttpRequest.prototype.open = function (method, url, ...rest) {
			this._twpUrl = typeof url === 'string' ? url : '';
			return origOpen.call(this, method, url, ...rest);
		};

		const origSend = window.XMLHttpRequest.prototype.send;
		window.XMLHttpRequest.prototype.send = function (body) {
			try {
				if (activeLang && this._twpUrl && (this._twpUrl.startsWith('/') || this._twpUrl.startsWith(window.location.origin))) {
					this.setRequestHeader('X-TWP-Lang', activeLang);
				}
			} catch (_) {
				// Sin acción.
			}
			return origSend.call(this, body);
		};
	}

	document.addEventListener('DOMContentLoaded', () => {
		initSwitchers();
		initBrowserBanner();
		patchAjaxLangHeader();

		// Restaurar idioma elegido previamente por el visitante en modo instantáneo.
		if (cfg.mode === 'instant') {
			try {
				const savedLang = window.localStorage.getItem(STORAGE_LANG_KEY);
				if (savedLang && savedLang !== (cfg.sourceLang || 'es') && Array.isArray(cfg.targetLangs) && cfg.targetLangs.includes(savedLang)) {
					switchLanguageInstant(savedLang);
				}
			} catch (_) {
				// Ignorar.
			}
		}
	});
})();
