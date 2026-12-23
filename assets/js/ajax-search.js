/**
 * SearchLens live search.
 *
 * Depends on the shared helpers in frontend.js (window.VPLens).
 */
(function () {
	'use strict';

	const VPLens = window.VPLens;
	const states = new WeakMap();

	if (!VPLens || !VPLens.search) {
		return;
	}

	function getState(wrapper) {
		if (!states.has(wrapper)) {
			states.set(wrapper, {
				timer: null,
				controller: null,
				seq: 0,
				activeIndex: -1,
				searchId: null,
				intent: VPLens.createIntent(),
			});
		}

		return states.get(wrapper);
	}

	function getStrings(wrapper) {
		const i18n = window.vplensAjaxSearchI18n || {};

		return {
			loading: wrapper.getAttribute('data-loading-text') || i18n.loading || 'Searching...',
			empty: wrapper.getAttribute('data-empty-text') || i18n.empty || 'No results found.',
			error: wrapper.getAttribute('data-error-text') || i18n.error || 'Search is temporarily unavailable.',
		};
	}

	function getOptions(wrapper) {
		return {
			ajaxUrl: wrapper.getAttribute('data-ajax-url'),
			nonce: wrapper.getAttribute('data-nonce'),
			action: wrapper.getAttribute('data-action'),
			clickAction: wrapper.getAttribute('data-click-action'),
			limit: wrapper.getAttribute('data-limit') || '',
		};
	}

	function setStatus(wrapper, message, isLoading) {
		const status = wrapper.querySelector('.vplens-ajax-search-status');

		if (!status) {
			return;
		}

		const showLoader = '0' !== wrapper.getAttribute('data-wc-show-loader');
		status.textContent = message;
		status.classList.toggle('is-loading', Boolean(isLoading && showLoader));
		status.style.display = isLoading || message ? 'block' : 'none';
	}

	function setResultsVisibility(wrapper, isVisible) {
		const resultsWrap = wrapper.querySelector('.vplens-ajax-search-results-wrap');
		const input = wrapper.querySelector('.vplens-ajax-search-input');

		if (resultsWrap) {
			resultsWrap.style.display = isVisible ? 'block' : 'none';
		}

		if (input) {
			input.setAttribute('aria-expanded', isVisible ? 'true' : 'false');
		}
	}

	function clearResults(wrapper) {
		const results = wrapper.querySelector('.vplens-ajax-search-results');
		const input = wrapper.querySelector('.vplens-ajax-search-input');

		if (results) {
			results.innerHTML = '';
		}

		if (input) {
			input.removeAttribute('aria-activedescendant');
		}

		getState(wrapper).activeIndex = -1;
		setResultsVisibility(wrapper, false);
	}

	function closeResults(wrapper) {
		clearResults(wrapper);
		setStatus(wrapper, '', false);
	}

	/**
	 * Stop any pending or running request, so a late reply cannot overwrite
	 * newer results.
	 */
	function cancelPending(wrapper) {
		const state = getState(wrapper);

		window.clearTimeout(state.timer);
		state.timer = null;
		state.seq++;

		if (state.controller) {
			state.controller.abort();
			state.controller = null;
		}
	}

	function renderResults(wrapper, items, searchId) {
		const results = wrapper.querySelector('.vplens-ajax-search-results');
		const input = wrapper.querySelector('.vplens-ajax-search-input');
		const form = wrapper.querySelector('.vplens-ajax-search-form');
		const showFeaturedImages = '1' === wrapper.getAttribute('data-show-featured-images');
		const showPostTypeLabel = '1' === wrapper.getAttribute('data-show-post-type-label');
		const state = getState(wrapper);
		const i18n = window.vplensAjaxSearchI18n || {};

		const wcEnabled = '1' === wrapper.getAttribute('data-wc-enabled');
		const wcShowPrice = '1' === wrapper.getAttribute('data-wc-show-price');
		const wcShowStock = '1' === wrapper.getAttribute('data-wc-show-stock');
		const wcShowSku = '1' === wrapper.getAttribute('data-wc-show-sku');
		const wcShowSale = '1' === wrapper.getAttribute('data-wc-show-sale');
		const wcShowFeatured = '1' === wrapper.getAttribute('data-wc-show-featured');
		const wcShowViewAll = '1' === wrapper.getAttribute('data-wc-show-view-all');
		const wcViewAllLabel = wrapper.getAttribute('data-wc-view-all-label') || 'See all results';
		const optionPrefix = (results ? results.id : 'vplens-ajax-search-results') + '-option-';

		if (!results || !input) {
			return;
		}

		results.innerHTML = '';
		state.activeIndex = -1;
		input.removeAttribute('aria-activedescendant');

		if (!items.length) {
			clearResults(wrapper);
			return;
		}

		items.forEach(
			function (item, index) {
				if (item.post_type === 'product' && wcEnabled) {
					const li = document.createElement('li');
					const link = document.createElement('a');
					const imageWrap = document.createElement('span');
					const detailsWrap = document.createElement('span');
					const title = document.createElement('span');

					li.className = 'vplens-ajax-search-result vplens-ajax-search-result--product';
					li.setAttribute('role', 'option');
					li.id = optionPrefix + index;

					link.className = 'vplens-ajax-search-link';
					link.href = item.url || '#';
					link.tabIndex = -1;
					VPLens.markResultLink(link, item, searchId);

					imageWrap.className = 'vplens-ajax-search-image-wrap';
					if (showFeaturedImages) {
						const image = document.createElement('img');
						image.className = 'vplens-ajax-search-image';
						image.src = item.featured_image || "data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%2394a3b8' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'><rect x='3' y='3' width='18' height='18' rx='2' ry='2'></rect><circle cx='8.5' cy='8.5' r='1.5'></circle><polyline points='21 15 16 10 5 21'></polyline></svg>";
						image.alt = '';
						image.loading = 'lazy';
						image.decoding = 'async';
						image.setAttribute('aria-hidden', 'true');
						imageWrap.appendChild(image);
						link.classList.add('has-featured-image');
					}

					detailsWrap.className = 'vplens-ajax-search-details';

					title.className = 'vplens-ajax-search-title';
					title.textContent = item.title || '';
					detailsWrap.appendChild(title);

					const badgesWrap = document.createElement('span');
					badgesWrap.className = 'vplens-product-badges';
					if (wcShowSale && item.is_on_sale) {
						const badge = document.createElement('span');
						badge.className = 'vplens-badge vplens-badge--sale';
						badge.textContent = i18n.sale || 'Sale';
						badgesWrap.appendChild(badge);
					}
					if (wcShowFeatured && item.is_featured) {
						const badge = document.createElement('span');
						badge.className = 'vplens-badge vplens-badge--featured';
						badge.textContent = i18n.featured || 'Featured';
						badgesWrap.appendChild(badge);
					}
					if (badgesWrap.childNodes.length) {
						detailsWrap.appendChild(badgesWrap);
					}

					const metaRow = document.createElement('span');
					metaRow.className = 'vplens-product-meta-row';

					if (wcShowSku && item.sku) {
						const sku = document.createElement('span');
						sku.className = 'vplens-product-sku';
						sku.textContent = 'SKU: ' + item.sku;
						metaRow.appendChild(sku);
					}

					if (item.category) {
						const cat = document.createElement('span');
						cat.className = 'vplens-product-cat';
						cat.textContent = item.category;
						metaRow.appendChild(cat);
					}

					if (metaRow.childNodes.length) {
						detailsWrap.appendChild(metaRow);
					}

					const priceStockRow = document.createElement('span');
					priceStockRow.className = 'vplens-product-price-stock-row';

					if (wcShowPrice && item.price_html) {
						const price = document.createElement('span');
						price.className = 'vplens-product-price';
						price.innerHTML = item.price_html;
						priceStockRow.appendChild(price);
					}

					if (wcShowStock && item.stock_status) {
						const stock = document.createElement('span');
						stock.className = 'vplens-stock vplens-stock--' + item.stock_status;
						stock.textContent = item.stock_status === 'instock' ? (i18n.in_stock || 'In stock') : (i18n.out_stock || 'Out of stock');
						priceStockRow.appendChild(stock);
					}

					if (priceStockRow.childNodes.length) {
						detailsWrap.appendChild(priceStockRow);
					}

					if (imageWrap.childNodes.length) {
						link.appendChild(imageWrap);
					}
					link.appendChild(detailsWrap);
					li.appendChild(link);
					results.appendChild(li);
				} else {
					const li = document.createElement('li');
					const link = document.createElement('a');
					const imageWrap = document.createElement('span');
					const title = document.createElement('span');
					const meta = document.createElement('span');

					li.className = 'vplens-ajax-search-result';
					li.setAttribute('role', 'option');
					li.id = optionPrefix + index;

					link.className = 'vplens-ajax-search-link';
					link.href = item.url || '#';
					link.tabIndex = -1;
					VPLens.markResultLink(link, item, searchId);

					imageWrap.className = 'vplens-ajax-search-image-wrap';

					if (showFeaturedImages) {
						const image = document.createElement('img');
						image.className = 'vplens-ajax-search-image';
						image.src = item.featured_image || "data:image/svg+xml;utf8,<svg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 24 24' fill='none' stroke='%2394a3b8' stroke-width='2' stroke-linecap='round' stroke-linejoin='round'><rect x='3' y='3' width='18' height='18' rx='2' ry='2'></rect><circle cx='8.5' cy='8.5' r='1.5'></circle><polyline points='21 15 16 10 5 21'></polyline></svg>";
						image.alt = '';
						image.loading = 'lazy';
						image.decoding = 'async';
						image.setAttribute('aria-hidden', 'true');
						imageWrap.appendChild(image);
						link.classList.add('has-featured-image');
					}

					title.className = 'vplens-ajax-search-title';
					title.textContent = item.title || '';

					if (imageWrap.childNodes.length) {
						link.appendChild(imageWrap);
					}
					link.appendChild(title);

					if (showPostTypeLabel && item.post_type_label) {
						meta.className = 'vplens-ajax-search-meta';
						meta.textContent = item.post_type_label;
						link.appendChild(meta);
					}

					li.appendChild(link);
					results.appendChild(li);
				}
			}
		);

		if (wcEnabled && wcShowViewAll && items.length > 0) {
			const viewAllLi = document.createElement('li');
			const viewAllLink = document.createElement('a');

			viewAllLi.className = 'vplens-ajax-search-result vplens-ajax-search-result--view-all';
			viewAllLi.setAttribute('role', 'option');
			viewAllLi.id = optionPrefix + 'all';
			viewAllLink.className = 'vplens-ajax-search-link vplens-ajax-search-link--view-all';
			viewAllLink.textContent = wcViewAllLabel;
			viewAllLink.tabIndex = -1;
			viewAllLink.href = VPLens.searchUrl(form ? form.getAttribute('action') : '/', input.value.trim(), state.intent.current(), { post_type: 'product' });

			viewAllLi.appendChild(viewAllLink);
			results.appendChild(viewAllLi);
		}

		setResultsVisibility(wrapper, true);
	}

	function updateActiveItem(wrapper, direction) {
		const state = getState(wrapper);
		const items = wrapper.querySelectorAll('.vplens-ajax-search-result');
		const input = wrapper.querySelector('.vplens-ajax-search-input');

		if (!items.length || !input) {
			return;
		}

		state.activeIndex += direction;

		if (state.activeIndex < 0) {
			state.activeIndex = items.length - 1;
		}

		if (state.activeIndex >= items.length) {
			state.activeIndex = 0;
		}

		// Focus stays in the input (combobox pattern); the active option is
		// announced through aria-activedescendant.
		items.forEach(function (item, index) {
			const isActive = index === state.activeIndex;
			item.classList.toggle('is-active', isActive);
			item.setAttribute('aria-selected', isActive ? 'true' : 'false');

			if (isActive) {
				input.setAttribute('aria-activedescendant', item.id);

				if (item.scrollIntoView) {
					item.scrollIntoView({ block: 'nearest' });
				}
			}
		});
	}

	function fetchResults(wrapper, term) {
		const state = getState(wrapper);
		const options = getOptions(wrapper);
		const strings = getStrings(wrapper);
		const input = wrapper.querySelector('.vplens-ajax-search-input');

		if (!options.ajaxUrl || !options.action) {
			return;
		}

		cancelPending(wrapper);

		const seq = state.seq;
		const controller = new AbortController();
		state.controller = controller;
		setStatus(wrapper, strings.loading, true);

		if (input) {
			input.setAttribute('aria-busy', 'true');
		}

		VPLens.search(options, term, state.intent.current(), controller.signal)
			.then(function (response) {
				if (seq !== state.seq) {
					return;
				}

				if (!response.ok) {
					clearResults(wrapper);
					setStatus(wrapper, strings.error, false);
					return;
				}

				const items = Array.isArray(response.data.items) ? response.data.items : [];
				state.searchId = response.data.search_id || null;

				if (!items.length) {
					clearResults(wrapper);
					setStatus(wrapper, strings.empty, false);
					return;
				}

				renderResults(wrapper, items, state.searchId);
				setStatus(wrapper, response.data.notice || '', false);
			})
			.catch(function () {
				if (seq !== state.seq || controller.signal.aborted) {
					return;
				}

				clearResults(wrapper);
				setStatus(wrapper, strings.error, false);
			})
			.finally(function () {
				if (seq === state.seq) {
					state.controller = null;

					if (input) {
						input.removeAttribute('aria-busy');
					}
				}
			});
	}

	function handleInput(wrapper, event) {
		const term = event.target.value.trim();
		const state = getState(wrapper);
		const minChars = parseInt(wrapper.getAttribute('data-min-chars') || '2', 10);
		const debounce = parseInt(wrapper.getAttribute('data-debounce') || '300', 10);

		cancelPending(wrapper);

		if (term.length < minChars) {
			state.intent.finish();
			closeResults(wrapper);
			return;
		}

		state.intent.forInput();
		state.timer = window.setTimeout(function () {
			fetchResults(wrapper, term);
		}, debounce);
	}

	function followLink(wrapper, link) {
		const state = getState(wrapper);

		VPLens.sendClick(getOptions(wrapper), link);
		state.intent.finish();
		cancelPending(wrapper);
		closeResults(wrapper);
	}

	function initWrapper(wrapper) {
		const input = wrapper.querySelector('.vplens-ajax-search-input');
		const form = wrapper.querySelector('.vplens-ajax-search-form');

		if (!input || !form || wrapper.hasAttribute('data-vplens-ready')) {
			return;
		}

		wrapper.setAttribute('data-vplens-ready', '1');
		closeResults(wrapper);

		input.addEventListener('input', handleInput.bind(null, wrapper));
		input.addEventListener('keydown', function (event) {
			if ('ArrowDown' === event.key) {
				event.preventDefault();
				updateActiveItem(wrapper, 1);
				return;
			}

			if ('ArrowUp' === event.key) {
				event.preventDefault();
				updateActiveItem(wrapper, -1);
				return;
			}

			if ('Escape' === event.key) {
				cancelPending(wrapper);
				closeResults(wrapper);
			}
		});

		form.addEventListener('submit', function (event) {
			const state = getState(wrapper);
			const items = wrapper.querySelectorAll('.vplens-ajax-search-result');
			const activeResult = state.activeIndex >= 0 ? items[state.activeIndex] : null;
			const link = activeResult ? activeResult.querySelector('a') : null;

			if (link && link.href) {
				event.preventDefault();
				followLink(wrapper, link);
				window.location.href = link.href;
				return;
			}

			if ('' === input.value.trim()) {
				event.preventDefault();
				return;
			}

			// Let the browser go to the normal results page. The intent ID
			// travels with it, so the live search row becomes this search.
			VPLens.addSearchContext(form, state.intent.current());
			state.intent.finish();
			cancelPending(wrapper);
		});

		wrapper.addEventListener('click', function (event) {
			const link = event.target.closest('.vplens-ajax-search-link');

			if (link) {
				followLink(wrapper, link);
			}
		});

		document.addEventListener('click', function (event) {
			if (!wrapper.contains(event.target)) {
				closeResults(wrapper);
			}
		});
	}

	function init() {
		document.querySelectorAll('.vplens-ajax-search').forEach(initWrapper);
	}

	if ('loading' === document.readyState) {
		document.addEventListener('DOMContentLoaded', init);
		return;
	}

	init();
})();
