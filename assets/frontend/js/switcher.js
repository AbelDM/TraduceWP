/**
 * TraduceWP Frontend Switcher & Language Banner (Vanilla JS, 0 jQuery).
 */
(() => {
	'use strict';

	const BANNER_DISMISS_KEY = 'twp_banner_dismissed';

	function initSwitchers() {
		const switchers = document.querySelectorAll('.twp-switcher');
		if (!switchers.length) {
			return;
		}

		switchers.forEach((nav) => {
			const trigger = nav.querySelector('.twp-switcher__trigger');
			const menu = nav.querySelector('.twp-switcher__menu');
			if (!trigger || !menu) {
				return;
			}

			const toggle = (open) => {
				trigger.setAttribute('aria-expanded', open ? 'true' : 'false');
				menu.hidden = !open;
			};

			trigger.addEventListener('click', (e) => {
				e.stopPropagation();
				const isOpen = trigger.getAttribute('aria-expanded') === 'true';
				toggle(!isOpen);
			});

			document.addEventListener('click', (e) => {
				if (!nav.contains(e.target)) {
					toggle(false);
				}
			});

			nav.addEventListener('keydown', (e) => {
				if (e.key === 'Escape') {
					toggle(false);
					trigger.focus();
				}
			});
		});
	}

	function initBrowserBanner() {
		const banner = document.querySelector('[data-twp-banner]');
		if (!banner) {
			return;
		}

		try {
			if (window.localStorage.getItem(BANNER_DISMISS_KEY) === '1') {
				return;
			}
		} catch (_) {
			// Ignorar errores de almacenamiento en modo privado estricto.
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
		const lang = window.twpFrontend && window.twpFrontend.currentLang;
		if (!lang || !window.XMLHttpRequest) {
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
				if (this._twpUrl && (this._twpUrl.startsWith('/') || this._twpUrl.startsWith(window.location.origin))) {
					this.setRequestHeader('X-TWP-Lang', lang);
				}
			} catch (_) {
				// Evitar errores en estados XHR no válidos.
			}
			return origSend.call(this, body);
		};
	}

	document.addEventListener('DOMContentLoaded', () => {
		initSwitchers();
		initBrowserBanner();
		patchAjaxLangHeader();
	});
})();
