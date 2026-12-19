/**
 * TraduceWP v1.3.0 — Ultra-Fast Full-Site Instant Translator & Portal Switcher.
 *
 * - Traduce el 100% de los textos visibles del sitio: document.title, nodos de texto,
 *   botones <input type="submit|button|reset">, <option>, placeholder, title, alt, aria-label.
 * - MutationObserver inteligente para traducir contenido dinámico (Elementor, Divi, WooCommerce, modales).
 * - Caché persistente en localStorage v2 (0ms en visitas/recargas) + 4 lotes en paralelo priorizando viewport.
 * - Portal en document.body con position: fixed y z-index: 2147483647.
 */
(() => {
	'use strict';

	const cfg = window.twpFrontend || {};
	const STORAGE_LANG_KEY = 'twp_selected_lang';
	const STORAGE_CACHE_PREFIX = 'twp_dict_v2_';
	const BANNER_DISMISS_KEY = 'twp_banner_dismissed';
	const SKIP_TAGS = new Set(['SCRIPT', 'STYLE', 'NOSCRIPT', 'CODE', 'PRE', 'TEXTAREA', 'SVG', 'MATH', 'TEMPLATE']);
	const TRANSLATABLE_ATTRS = ['placeholder', 'title', 'alt', 'aria-label'];
	const INPUT_VALUE_TYPES = new Set(['submit', 'button', 'reset']);

	const originalTextMap = new WeakMap();
	const originalAttrMap = new WeakMap();
	const memoryCache = new Map();
	const originalDocTitle = document.title;

	let activeLang = cfg.currentLang || cfg.sourceLang || 'es';
	let activeRunId = 0;
	let isApplyingDOM = false;
	let mutationTimer = null;

	function normalizeKey(str) {
		return (str || '').replace(/\s+/g, ' ').trim();
	}

	function hasLetters(str) {
		return /\p{L}/u.test(str);
	}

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
					Object.entries(parsed).forEach(([k, v]) => {
						if (typeof v === 'string' && v.trim() !== '') {
							map.set(k, v);
						}
					});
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
			const entries = Array.from(map.entries()).slice(-1200);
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
		menu.style.minWidth = `${Math.max(165, Math.round(rect.width))}px`;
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
		if (!el || el.nodeType !== 1) return true;
		if (SKIP_TAGS.has(el.tagName)) return true;
		if (el.closest('.notranslate, [translate="no"], #wpadminbar')) return true;
		return false;
	}

	function isInViewport(el) {
		try {
			const rect = el.getBoundingClientRect();
			return rect.bottom >= 0 && rect.top <= window.innerHeight * 1.25;
		} catch (_) {
			return false;
		}
	}

	function collectTranslatableNodes(root = document.body) {
		const textNodes = [];
		const attrItems = [];
		const visibleSet = new Set();
		const restSet = new Set();

		const titleKey = normalizeKey(originalDocTitle);
		if (root === document.body && titleKey && hasLetters(titleKey)) {
			visibleSet.add(titleKey);
		}

		const walker = document.createTreeWalker(root, NodeFilter.SHOW_TEXT, {
			acceptNode(node) {
				if (!node.parentElement || isExcludedElement(node.parentElement)) {
					return NodeFilter.FILTER_REJECT;
				}
				const orig = originalTextMap.has(node) ? originalTextMap.get(node) : node.nodeValue;
				const key = normalizeKey(orig);
				if (!key || !hasLetters(key)) {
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
			const key = normalizeKey(raw);
			const leadingSpace = /^\s/.test(raw) ? ' ' : '';
			const trailingSpace = /\s$/.test(raw) ? ' ' : '';
			textNodes.push({ node: current, raw, key, leadingSpace, trailingSpace });
			if (isInViewport(current.parentElement)) {
				visibleSet.add(key);
			} else {
				restSet.add(key);
			}
		}

		const attrSelector = '[placeholder], [title], [alt], [aria-label], input[type="submit"], input[type="button"], input[type="reset"]';
		root.querySelectorAll(attrSelector).forEach((el) => {
			if (isExcludedElement(el)) return;
			if (!originalAttrMap.has(el)) {
				const snapshot = {};
				TRANSLATABLE_ATTRS.forEach((attr) => {
					const val = el.getAttribute(attr);
					const key = normalizeKey(val);
					if (key && hasLetters(key)) {
						snapshot[attr] = key;
					}
				});
				if (el.tagName === 'INPUT' && INPUT_VALUE_TYPES.has((el.type || '').toLowerCase())) {
					const key = normalizeKey(el.value);
					if (key && hasLetters(key)) {
						snapshot.value = key;
					}
				}
				originalAttrMap.set(el, snapshot);
			}
			const snapshot = originalAttrMap.get(el);
			Object.entries(snapshot).forEach(([attr, key]) => {
				if (key) {
					attrItems.push({ el, attr, key });
					if (isInViewport(el)) {
						visibleSet.add(key);
					} else {
						restSet.add(key);
					}
				}
			});
		});

		const prioritized = Array.from(visibleSet);
		restSet.forEach((k) => {
			if (!visibleSet.has(k)) {
				prioritized.push(k);
			}
		});

		return { textNodes, attrItems, uniqueTexts: prioritized };
	}

	function restoreOriginalLanguage() {
		isApplyingDOM = true;
		try {
			document.title = originalDocTitle;
			const { textNodes, attrItems } = collectTranslatableNodes();
			textNodes.forEach(({ node, raw }) => {
				if (node.nodeValue !== raw) {
					node.nodeValue = raw;
				}
			});
			attrItems.forEach(({ el, attr, key }) => {
				if (attr === 'value') {
					el.value = key;
				} else {
					el.setAttribute(attr, key);
				}
			});
		} finally {
			isApplyingDOM = false;
		}
	}

	function applyTranslationsToDOM(textNodes, attrItems, langMap) {
		isApplyingDOM = true;
		try {
			const titleKey = normalizeKey(originalDocTitle);
			if (titleKey && langMap.has(titleKey)) {
				document.title = langMap.get(titleKey);
			}

			textNodes.forEach(({ node, key, leadingSpace, trailingSpace }) => {
				const translated = langMap.get(key);
				if (translated) {
					const nextVal = leadingSpace + translated + trailingSpace;
					if (node.nodeValue !== nextVal) {
						node.nodeValue = nextVal;
					}
				}
			});

			attrItems.forEach(({ el, attr, key }) => {
				const translated = langMap.get(key);
				if (translated) {
					if (attr === 'value') {
						if (el.value !== translated) {
							el.value = translated;
						}
					} else if (el.getAttribute(attr) !== translated) {
						el.setAttribute(attr, translated);
					}
				}
			});
		} finally {
			isApplyingDOM = false;
		}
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

	async function switchLanguageInstant(targetLang, isDynamicUpdate = false) {
		const runId = isDynamicUpdate ? activeRunId : ++activeRunId;
		activeLang = targetLang;

		if (!isDynamicUpdate) {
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
		}

		if (targetLang === (cfg.sourceLang || 'es')) {
			if (!isDynamicUpdate) {
				restoreOriginalLanguage();
			}
			return;
		}

		if (!cfg.batchEndpoint) {
			return;
		}

		const { textNodes, attrItems, uniqueTexts } = collectTranslatableNodes();
		const langMap = getLangCache(targetLang);

		// Aplicar al instante (0ms) todo lo que ya está en caché.
		applyTranslationsToDOM(textNodes, attrItems, langMap);

		const missing = uniqueTexts.filter((k) => !langMap.has(k));
		if (!missing.length) {
			return;
		}

		document.documentElement.classList.add('twp-is-translating');

		try {
			// Lotes compactos de 30 cadenas con 4 workers en paralelo = respuesta sub-segundo.
			const chunks = [];
			for (let i = 0; i < missing.length; i += 30) {
				chunks.push(missing.slice(i, i + 30));
			}

			const concurrency = 4;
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
							if (typeof trans === 'string' && trans.trim() !== '') {
								langMap.set(orig, trans);
							}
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

	/**
	 * Observa contenido inyectado dinámicamente (Elementor, modales, pestañas, WooCommerce).
	 */
	function initMutationObserver() {
		if (!window.MutationObserver || !document.body) {
			return;
		}

		const observer = new MutationObserver((mutations) => {
			if (isApplyingDOM || activeLang === (cfg.sourceLang || 'es')) {
				return;
			}

			let hasNewElements = false;
			for (let i = 0; i < mutations.length; i++) {
				if (mutations[i].addedNodes && mutations[i].addedNodes.length > 0) {
					hasNewElements = true;
					break;
				}
			}

			if (!hasNewElements) {
				return;
			}

			clearTimeout(mutationTimer);
			mutationTimer = setTimeout(() => {
				switchLanguageInstant(activeLang, true);
			}, 150);
		});

		observer.observe(document.body, {
			childList: true,
			subtree: true,
		});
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
		initMutationObserver();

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
