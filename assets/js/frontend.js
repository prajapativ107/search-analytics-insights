/**
 * SearchLens shared front-end helpers.
 *
 * Adds page context and a search intent ID to search forms, and provides the
 * request helpers used by the live search form and the search widget.
 */
(function () {
	'use strict';

	const data = window.vplens_data || {};
	const VPLens = window.VPLens || {};
	const IDLE_MS = 3000;
	const QID_PARAM = data.qid_param || 'vplens_qid';
	let refreshedNonce = '';
	let refreshPromise = null;

	function getPageType() {
		const classes = document.body.classList;
		if (classes.contains('home') || classes.contains('front-page')) {
			return 'Home';
		}
		if (classes.contains('search') || classes.contains('search-results')) {
			return 'Search Results';
		}
		if (classes.contains('error404') || classes.contains('error-404')) {
			return '404';
		}
		if (classes.contains('woocommerce-shop') || classes.contains('post-type-archive-product')) {
			return 'Shop';
		}
		if (classes.contains('single-product')) {
			return 'Product';
		}
		if (classes.contains('category')) {
			return 'Category';
		}
		if (classes.contains('tag') || classes.contains('tax-post_tag')) {
			return 'Tag';
		}
		if (classes.contains('author')) {
			return 'Author';
		}
		if (classes.contains('single-post') || (classes.contains('single') && !classes.contains('single-product'))) {
			return 'Post';
		}
		if (classes.contains('page') && !classes.contains('woocommerce-shop')) {
			return 'Page';
		}
		if (classes.contains('archive')) {
			return 'Archive';
		}
		return 'Other';
	}

	/**
	 * Where the search happens: sent with live searches and native searches.
	 */
	function pageContext() {
		return {
			page_title: data.page_title || document.title,
			page_url: data.page_url || window.location.href,
			referrer: document.referrer,
			page_type: data.page_type || getPageType(),
		};
	}

	/**
	 * A random 32-character hex ID for one search intent.
	 */
	function newQueryId() {
		const bytes = new Uint8Array(16);

		if (window.crypto && window.crypto.getRandomValues) {
			window.crypto.getRandomValues(bytes);
		} else {
			for (let i = 0; i < bytes.length; i++) {
				bytes[i] = Math.floor(Math.random() * 256);
			}
		}

		return Array.prototype.map.call(bytes, function (b) {
			return ('0' + b.toString(16)).slice(-2);
		}).join('');
	}

	/**
	 * Tracks one search intent across keystrokes.
	 *
	 * Typing "n", "ni", "nike" is one intent and is stored as one row. The
	 * intent ends when a result is clicked, the form is submitted, the box is
	 * cleared, or after 3 seconds without typing; the next keystroke then
	 * starts a new intent.
	 */
	function createIntent() {
		let qid = null;
		let stale = false;
		let idleTimer = null;

		return {
			forInput: function () {
				if (!qid || stale) {
					qid = newQueryId();
					stale = false;
				}

				window.clearTimeout(idleTimer);
				idleTimer = window.setTimeout(function () {
					stale = true;
				}, IDLE_MS);

				return qid;
			},
			current: function () {
				return qid;
			},
			finish: function () {
				window.clearTimeout(idleTimer);
				qid = null;
				stale = false;
			},
		};
	}

	function getNonce(fallback) {
		return refreshedNonce || fallback || '';
	}

	function refreshNonce(ajaxUrl) {
		if (!refreshPromise) {
			const body = new URLSearchParams();
			body.append('action', data.nonce_action || 'vplens_refresh_nonce');

			refreshPromise = fetch(ajaxUrl, {
				method: 'POST',
				credentials: 'same-origin',
				headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
				body: body.toString(),
			})
				.then(function (response) {
					return response.json();
				})
				.then(function (json) {
					if (json && json.success && json.data && json.data.nonce) {
						refreshedNonce = json.data.nonce;
						return refreshedNonce;
					}

					throw new Error('nonce');
				})
				.finally(function () {
					refreshPromise = null;
				});
		}

		return refreshPromise;
	}

	/**
	 * POST to admin-ajax. If the page's nonce has expired (cached pages), get
	 * a fresh one and retry once.
	 *
	 * Resolves to { ok, status, data, code }; rejects only on network errors
	 * and aborts.
	 */
	function post(ajaxUrl, params, nonce, signal, retried) {
		const body = new URLSearchParams(params);
		body.set('nonce', getNonce(nonce));

		return fetch(ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: body.toString(),
			signal: signal,
		}).then(function (response) {
			return response.text().then(function (text) {
				let json = null;

				try {
					json = JSON.parse(text);
				} catch (e) {
					json = null;
				}

				const payload = json && json.data ? json.data : {};
				const code = payload && payload.code ? payload.code : '';

				// "-1" is the reply of older versions to an expired nonce.
				if (!retried && (code === 'invalid_nonce' || text === '-1')) {
					return refreshNonce(ajaxUrl).then(function () {
						return post(ajaxUrl, params, nonce, signal, true);
					});
				}

				return {
					ok: Boolean(json && json.success),
					status: response.status,
					data: payload,
					code: code,
				};
			});
		});
	}

	/**
	 * Run a live search request.
	 */
	function search(options, term, qid, signal) {
		const params = pageContext();
		params.action = options.action || 'vplens_search';
		params.term = term;

		if (options.limit) {
			params.limit = options.limit;
		}

		if (qid) {
			params.qid = qid;
		}

		return post(options.ajaxUrl, params, options.nonce, signal, false);
	}

	/**
	 * Record a result click. Uses a beacon so navigation is not delayed.
	 */
	function sendClick(options, link) {
		const searchId = link.getAttribute('data-search-id');
		const postId = link.getAttribute('data-post-id');
		const sig = link.getAttribute('data-sig');

		if (!options.ajaxUrl || !searchId || !postId || !sig) {
			return;
		}

		const params = new URLSearchParams();
		params.append('action', options.clickAction || 'vplens_click');
		params.append('nonce', getNonce(options.nonce));
		params.append('search_id', searchId);
		params.append('post_id', postId);
		params.append('position', link.getAttribute('data-position') || '0');
		params.append('sig', sig);

		if (navigator.sendBeacon && navigator.sendBeacon(options.ajaxUrl, params)) {
			return;
		}

		fetch(options.ajaxUrl, {
			method: 'POST',
			credentials: 'same-origin',
			headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
			body: params.toString(),
			keepalive: true,
		}).catch(function () {});
	}

	/**
	 * Set the attributes a result link needs for click tracking.
	 */
	function markResultLink(link, item, searchId) {
		link.setAttribute('data-post-id', String(item.id || ''));
		link.setAttribute('data-position', String(item.position || ''));

		if (searchId && item.sig) {
			link.setAttribute('data-search-id', String(searchId));
			link.setAttribute('data-sig', item.sig);
		}
	}

	function setHidden(form, name, value) {
		let input = form.querySelector('input[type="hidden"][name="' + name + '"]');

		if (!input) {
			input = document.createElement('input');
			input.type = 'hidden';
			input.name = name;
			form.appendChild(input);
		}

		input.value = value;
		return input;
	}

	/**
	 * Add page context, and the intent ID, to a search form before it submits.
	 */
	function addSearchContext(form, qid) {
		const context = pageContext();

		setHidden(form, 'vplens_page_title', context.page_title);
		setHidden(form, 'vplens_page_url', context.page_url);
		setHidden(form, 'vplens_referrer', context.referrer);
		setHidden(form, 'vplens_page_type', context.page_type);

		if (data.tracking !== false) {
			const existing = form.querySelector('input[type="hidden"][name="' + QID_PARAM + '"]');
			setHidden(form, QID_PARAM, qid || (existing && existing.value) || newQueryId());
		}
	}

	/**
	 * Build a search results URL that carries the same context as a form submit.
	 */
	function searchUrl(base, term, qid, extra) {
		const url = new URL(base || '/', window.location.href);
		const context = pageContext();

		url.searchParams.set('s', term);
		Object.keys(extra || {}).forEach(function (key) {
			url.searchParams.set(key, extra[key]);
		});
		url.searchParams.set('vplens_page_title', context.page_title);
		url.searchParams.set('vplens_page_url', context.page_url);
		url.searchParams.set('vplens_referrer', context.referrer);
		url.searchParams.set('vplens_page_type', context.page_type);

		if (qid && data.tracking !== false) {
			url.searchParams.set(QID_PARAM, qid);
		}

		return url.toString();
	}

	document.addEventListener('submit', function (event) {
		const form = event.target;

		if (!form || 'FORM' !== form.tagName || event.defaultPrevented) {
			return;
		}

		const searchInput = form.querySelector('input[name="s"]');

		if (searchInput && 'get' === (form.getAttribute('method') || 'get').toLowerCase()) {
			addSearchContext(form, null);
		}
	});

	VPLens.getPageType = getPageType;
	VPLens.pageContext = pageContext;
	VPLens.newQueryId = newQueryId;
	VPLens.createIntent = createIntent;
	VPLens.post = post;
	VPLens.search = search;
	VPLens.sendClick = sendClick;
	VPLens.markResultLink = markResultLink;
	VPLens.addSearchContext = addSearchContext;
	VPLens.searchUrl = searchUrl;

	window.VPLens = VPLens;
})();
