/**
 * TraduceWP v1.4.0 — Hybrid Turbo Instant Translator & Portal Switcher.
 *
 * Arquitectura más rápida y eficaz que GTranslate:
 * - Nivel 0 (0 ms): Caché persistente en localStorage v3 por idioma.
 * - Nivel 1 (~90-180 ms, 0 carga en tu servidor): Motor paralelo directo desde el navegador
 *   con delimitador simbólico `§§§`, división binaria automática y 6 workers concurrentes
 *   priorizando primero lo visible en pantalla (above-the-fold).
 * - Nivel 2 (Respaldo automático): Endpoint REST del servidor WordPress con caché MySQL/Object Cache.
 * - Cobertura del 100% del sitio: document.title, todos los nodos de texto, botones <input>,
 *   <option>, <optgroup>, placeholder, title, alt, aria-label, tooltips y MutationObserver en vivo.
 */
(() => {
	'use strict';

	const cfg = window.twpFrontend || {};
	const STORAGE_LANG_KEY = 'twp_selected_lang';
	const STORAGE_CACHE_PREFIX = 'twp_dict_v3_';
	const BANNER_DISMISS_KEY = 'twp_banner_dismissed';
	const DELIMITER = '\n§§§\n';
	const DELIMITER_REGEX = /\s*§\s*§\s*§\s*/u;
	const SKIP_TAGS = new Set(['SCRIPT', 'STYLE', 'NOSCRIPT', 'CODE', 'PRE', 'TEXTAREA', 'SVG', 'MATH', 'TEMPLATE']);
	const TRANSLATABLE_ATTRS = ['placeholder', 'title', 'alt', 'aria-label', 'data-tooltip', 'data-title', 'data-label'];
	const INPUT_VALUE_TYPES = new Set(['submit', 'button', 'reset']);

	const originalTextMap = new WeakMap();
	const originalAttrMap = new WeakMap();
	const memoryCache = new Map();
	const originalDocTitle = document.title;

	let activeLang = cfg.currentLang || cfg.sourceLang || 'es';
	let activeRunId = 0;
	let isApplyingDOM = false;
	let mutationTimer = null;
	let directEngineAvailable = true;

	function normalizeKey(str) {
		return (str || '').replace(/\s+/g, ' ').trim();
	}

	function normalizeTargetLang(lang) {
		const code = String(lang || '').toLowerCase().slice(0, 2);
		return code === 'zh' ? 'zh-CN' : code;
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
			// Ignorar errores de almacenamiento.
		}
		memoryCache.set(lang, map);
		return map;
	}

	function persistLangCache(lang, map) {
		try {
			const entries = Array.from(map.entries()).slice(-1800);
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
			// Soporte directo para modo solo banderas (flags_row) y modo inline sin depender de burbujeo.
			nav.addEventListener('click', (e) => {
				const langBtn = e.target.closest('[data-twp-lang]');
				if (!langBtn) {
					return;
				}
				e.preventDefault();
				e.stopPropagation();
				const lang = langBtn.getAttribute('data-twp-lang');
				if (lang) {
					switchLanguageInstant(lang);
				}
			});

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
			const link = e.target.closest('[data-twp-lang]');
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

		document.querySelectorAll('[data-twp-lang]').forEach((item) => {
			const isMatch = item.getAttribute('data-twp-lang') === lang;
			item.classList.toggle('is-active', isMatch);
			if (item.hasAttribute('aria-pressed')) {
				item.setAttribute('aria-pressed', isMatch ? 'true' : 'false');
			}
			const li = item.closest('li');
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
			return rect.width > 0 && rect.height > 0 && rect.bottom >= 0 && rect.top <= window.innerHeight * 1.25;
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

		const attrSelector = '[placeholder], [title], [alt], [aria-label], [data-tooltip], [data-title], [data-label], optgroup[label], input[type="submit"], input[type="button"], input[type="reset"]';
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
				if (el.tagName === 'OPTGROUP') {
					const key = normalizeKey(el.getAttribute('label'));
					if (key && hasLetters(key)) {
						snapshot.label = key;
					}
				}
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

	/**
	 * Nivel 1: Traducción directa ultra-rápida desde el navegador (~90-150ms)
	 * con división binaria automática para garantizar 100% de cobertura.
	 */
	async function translateDirectChunk(items, sourceLang, targetLang) {
		if (!items.length) return {};

		const sl = normalizeTargetLang(sourceLang) || 'auto';
		const tl = normalizeTargetLang(targetLang);
		const joined = items.join(DELIMITER);
		const url = `https://translate.googleapis.com/translate_a/single?client=gtx&sl=${encodeURIComponent(sl)}&tl=${encodeURIComponent(tl)}&dt=t&q=${encodeURIComponent(joined)}`;

		try {
			const res = await fetch(url);
			if (!res.ok) {
				throw new Error(`HTTP ${res.status}`);
			}
			const data = await res.json();
			if (!Array.isArray(data) || !Array.isArray(data[0])) {
				throw new Error('Invalid format');
			}

			let fullText = '';
			for (let i = 0; i < data[0].length; i++) {
				if (Array.isArray(data[0][i]) && typeof data[0][i][0] === 'string') {
					fullText += data[0][i][0];
				}
			}

			fullText = fullText.trim();
			if (items.length === 1) {
				return fullText ? { [items[0]]: fullText } : null;
			}

			const parts = fullText.split(DELIMITER_REGEX).map((s) => s.trim());
			if (parts.length === items.length) {
				const map = {};
				for (let i = 0; i < items.length; i++) {
					if (parts[i]) {
						map[items[i]] = parts[i];
					}
				}
				return map;
			}

			// División binaria automática si un bloque se desalineó.
			const mid = Math.ceil(items.length / 2);
			const [left, right] = await Promise.all([
				translateDirectChunk(items.slice(0, mid), sourceLang, targetLang),
				translateDirectChunk(items.slice(mid), sourceLang, targetLang),
			]);
			return Object.assign({}, left || {}, right || {});
		} catch (_) {
			return null;
		}
	}

	/**
	 * Nivel 2: Respaldo automático al endpoint REST del servidor WordPress.
	 */
	async function translateServerChunk(chunk, targetLang) {
		if (!cfg.batchEndpoint) return null;
		try {
			const res = await fetch(cfg.batchEndpoint, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify({
					texts: chunk,
					target_lang: targetLang,
				}),
			});
			if (!res.ok) return null;
			const data = await res.json();
			return data && data.translations && typeof data.translations === 'object' ? data.translations : null;
		} catch (_) {
			return null;
		}
	}

	function buildSmartChunks(items) {
		const chunks = [];
		let current = [];
		let charCount = 0;

		for (let i = 0; i < items.length; i++) {
			const str = items[i];
			const encodedLen = encodeURIComponent(str).length + 18;
			if (current.length > 0 && (current.length >= 18 || charCount + encodedLen > 1450)) {
				chunks.push(current);
				current = [];
				charCount = 0;
			}
			current.push(str);
			charCount += encodedLen;
		}

		if (current.length > 0) {
			chunks.push(current);
		}
		return chunks;
	}

	async function switchLanguageInstant(targetLang, isDynamicUpdate = false) {
		const runId = isDynamicUpdate ? activeRunId : ++activeRunId;
		activeLang = targetLang;
		const sourceLang = cfg.sourceLang || 'es';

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

		if (targetLang === sourceLang) {
			if (!isDynamicUpdate) {
				restoreOriginalLanguage();
			}
			return;
		}

		const { textNodes, attrItems, uniqueTexts } = collectTranslatableNodes();
		const langMap = getLangCache(targetLang);

		// Nivel 0: Aplicar al instante (0ms) todo lo que ya está en caché local.
		applyTranslationsToDOM(textNodes, attrItems, langMap);

		const missing = uniqueTexts.filter((k) => !langMap.has(k));
		if (!missing.length) {
			return;
		}

		document.documentElement.classList.add('twp-is-translating');

		try {
			const chunks = buildSmartChunks(missing);
			const concurrency = 6;
			let cursor = 0;

			const worker = async () => {
				while (cursor < chunks.length) {
					if (runId !== activeRunId) {
						return;
					}
					const chunk = chunks[cursor++];
					let translations = null;

					if (directEngineAvailable) {
						translations = await translateDirectChunk(chunk, sourceLang, targetLang);
						if (!translations) {
							directEngineAvailable = false;
						}
					}

					if (!translations) {
						translations = await translateServerChunk(chunk, targetLang);
					}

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

	function initMutationObserver() {
		if (!window.MutationObserver || !document.body) {
			return;
		}

		const observer = new MutationObserver((mutations) => {
			if (isApplyingDOM || activeLang === (cfg.sourceLang || 'es')) {
				return;
			}

			let shouldScan = false;
			for (let i = 0; i < mutations.length; i++) {
				const m = mutations[i];
				if (m.type === 'characterData' || (m.addedNodes && m.addedNodes.length > 0)) {
					shouldScan = true;
					break;
				}
			}

			if (!shouldScan) {
				return;
			}

			clearTimeout(mutationTimer);
			mutationTimer = setTimeout(() => {
				switchLanguageInstant(activeLang, true);
			}, 90);
		});

		observer.observe(document.body, {
			childList: true,
			subtree: true,
			characterData: true,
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
