/**
 * TraduceWP Frontend Switcher, Portal Dropdown & Ultra-Fast Instant Translator.
 *
 * Optimizaciones de velocidad v1.2.0:
 * - Caché persistente en localStorage por idioma (0ms en recargas y navegación interna).
 * - Priorización de nodos visibles en pantalla (above-the-fold primero) para respuesta inmediata.
 * - Peticiones paralelas (concurrencia 3) con lotes compactos de 45 cadenas.
 * - Portal en document.body con position: fixed y z-index: 2147483647.
 */
(() => {
	'use strict';

	const cfg = window.twpFrontend || {};
	const STORAGE_LANG_KEY = 'twp_selected_lang';
	const STORAGE_CACHE_PREFIX = 'twp_dict_v1_';
	const BANNER_DISMISS_KEY = 'twp_banner_dismissed';
	const SKIP_TAGS = new Set(['SCRIPT', 'STYLE', 'NOSCRIPT', 'CODE', 'PRE', 'TEXTAREA', 'SVG', 'MATH', 'TEMPLATE']);
	const TRANSLATABLE_ATTRS = ['placeholder', 'title', 'alt', 'aria-label'];

	const originalTextMap = new WeakMap();
	const originalAttrMap = new WeakMap();
	const memoryCache = new Map(); // lang -> Map(original -> translated)
	let activeLang = cfg.currentLang || cfg.sourceLang || 'es';
	let activeRunId = 0;

	function getLangCache(lang) {
		if (memoryCache.has(lang)) {
			return memoryCache.get(lang);
		}
		const map = new Map();
		try {
			const raw = window.localStorage.getItem(STORAGE_CACHE_PREFIX + lang);
			if (raw) {
				const parsed = JSON.parse(raw);
				if (parsed && typeof parsed === 'object') {
					Object.entries(parsed).forEach(([k, v]) => map.set(k, v));
				}
			}
		} catch (_) {
			// Ignorar errores de cuota o modo privado.
		}
		memoryCache.set(lang, map);
		return map;
	}

	function persistLangCache(lang, map) {
		try {
			// Limitar a las últimas 800 entradas por idioma para mantener localStorage ligero.
			const entries = Array.from(map.entries()).slice(-800);
			window.localStorage.setItem(STORAGE_CACHE_PREFIX + lang, JSON.stringify(Object.fromEntries(entries)));
		} catch (_) {
			// Ignorar si localStorage está lleno.
		}
	}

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
				e.preventDefault();
				close();
				const lang = link.getAttribute('data-twp-lang');
				if (lang) {
					switchLanguageInstant(lang);
				}
			});
		});

		document.addEventListener('click', (e) => {
			const link = e.target.closest('a[data-twp-lang]');
			if (link && !link.closest('.twp-switcher__menu--portal')) {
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
		const customTemplate = cfg.customLabel || '';

		document.querySelectorAll('.twp-switcher__trigger').forEach((trigger) => {
			const flagSlot = trigger.querySelector('.twp-switcher__flag-slot');
			const labelSlot = trigger.querySelector('.twp-switcher__label');
			if (flagSlot && sampleFlag) {
				flagSlot.innerHTML = sampleFlag.outerHTML;
			}
			if (labelSlot && sampleLabel) {
				if (customTemplate) {
					labelSlot.textContent = customTemplate
						.replace(/\{lang\}/gi, sampleLabel.textContent)
						.replace(/\{code\}/gi, lang.toUpperCase());
				} else {
					labelSlot.textContent = sampleLabel.textContent;
				}
			}
		});
	}

	function isExcludedElement(el) {
		if (!el) return true;
		if (SKIP_TAGS.has(el.tagName)) return true;
		if (el.closest('.notranslate, [translate="no"], #wpadminbar')) return true;
		return false;
	}

	function isInViewport(el) {
		try {
			const rect = el.getBoundingClientRect();
			return rect.bottom >= 0 && rect.top <= window.innerHeight * 1.2;
		} catch (_) {
			return false;
		}
	}

	function collectTranslatableNodes() {
		const textNodes = [];
		const attrItems = [];
		const visibleSet = new Set();
		const restSet = new Set();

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
			if (isInViewport(current.parentElement)) {
				visibleSet.add(trimmed);
			} else {
				restSet.add(trimmed);
			}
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
					if (isInViewport(el)) {
						visibleSet.add(trimmed);
					} else {
						restSet.add(trimmed);
					}
				}
			});
		});

		// Priorizar cadenas visibles en pantalla primero.
		const prioritized = Array.from(visibleSet);
		restSet.forEach((t) => {
			if (!visibleSet.has(t)) {
				prioritized.push(t);
			}
		});

		return { textNodes, attrItems, uniqueTexts: prioritized };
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

	async function fetchChunk(chunk, targetLang) {
		const res = await fetch(cfg.batchEndpoint, {
			method: 'POST',
			headers: { 'Content-Type': 'application/json' },
			body: JSON.stringify({
				texts: chunk,
				target_lang: targetLang,
			}),
		});
		if (!res.ok) {
			return null;
		}
		const data = await res.json();
		return data && data.translations && typeof data.translations === 'object' ? data.translations : null;
	}

	async function switchLanguageInstant(targetLang) {
		const runId = ++activeRunId;
		activeLang = targetLang;

		try {
			window.localStorage.setItem(STORAGE_LANG_KEY, targetLang);
		} catch (_) {
			// Ignorar.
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

		const { textNodes, attrItems, uniqueTexts } = collectTranslatableNodes();
		const langMap = getLangCache(targetLang);

		// Paso 1: Aplicar al instante (0ms) todo lo que ya esté en caché local.
		applyTranslationsToDOM(textNodes, attrItems, langMap);

		const missing = uniqueTexts.filter((t) => !langMap.has(t));
		if (!missing.length) {
			return;
		}

		document.documentElement.classList.add('twp-is-translating');

		try {
			// Dividir en bloques de 45 cadenas y despachar hasta 3 en paralelo.
			const chunks = [];
			for (let i = 0; i < missing.length; i += 45) {
				chunks.push(missing.slice(i, i + 45));
			}

			const concurrency = 3;
			let cursor = 0;

			const worker = async () => {
				while (cursor < chunks.length) {
					if (runId !== activeRunId) {
						return;
					}
					const chunk = chunks[cursor++];
					const translations = await fetchChunk(chunk, targetLang);
					if (runId !== activeRunId) {
						return;
					}
					if (translations) {
						Object.entries(translations).forEach(([orig, trans]) => {
							langMap.set(orig, trans);
						});
						applyTranslationsToDOM(textNodes, attrItems, langMap);
					}
				}
			};

			await Promise.all(Array.from({ length: Math.min(concurrency, chunks.length) }, worker));

			if (runId === activeRunId) {
				persistLangCache(targetLang, langMap);
			}
		} catch (_) {
			// Degradación silenciosa.
		} finally {
			if (runId === activeRunId) {
				document.documentElement.classList.remove('twp-is-translating');
			}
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

		try {
			const savedLang = window.localStorage.getItem(STORAGE_LANG_KEY);
			if (savedLang && savedLang !== (cfg.sourceLang || 'es') && Array.isArray(cfg.targetLangs) && cfg.targetLangs.includes(savedLang)) {
				switchLanguageInstant(savedLang);
			}
		} catch (_) {
			// Ignorar.
		}
	});
})();
