(function () {
	'use strict';

	window.addEventListener(
		'DOMContentLoaded',
		function () {
			const wrapper = document.querySelector( '.vplens-wrap' );

			if ( ! wrapper) {
				return;
			}

			const buttons                   = wrapper.querySelectorAll( '.vplens-copy-shortcode' );
			const copiedLabel               = wrapper.getAttribute( 'data-copied-label' ) || ( window.vplensAdminI18n && window.vplensAdminI18n.copied ? window.vplensAdminI18n.copied : 'Copied' );
			const loadAllPublicPostTypes    = wrapper.querySelector( '#vplens-search_sources-load_all_public_post_types' );
			const searchablePostTypeOptions = wrapper.querySelectorAll( '.vplens-post-type-option input[type="checkbox"][name$="[searchable_post_types][]"]' );

			if (loadAllPublicPostTypes && searchablePostTypeOptions.length) {
				const syncSearchablePostTypes = function () {
					const isDisabled = loadAllPublicPostTypes.checked;

					searchablePostTypeOptions.forEach(
						function (checkbox) {
							checkbox.disabled = isDisabled;
							const option      = checkbox.closest( '.vplens-post-type-option' );

							if (option) {
								option.classList.toggle( 'is-disabled', isDisabled );
							}
						}
					);
				};

				loadAllPublicPostTypes.addEventListener( 'change', syncSearchablePostTypes );
				syncSearchablePostTypes();
			}

			// Bind details row click toggler logic using event delegation.
			wrapper.addEventListener(
				'click',
				function (e) {
					const toggleBtn = e.target.closest( '.vplens-toggle-details' );
					if ( ! toggleBtn) {
						return;
					}

					e.preventDefault();
					const targetId = toggleBtn.getAttribute( 'data-target' );
					const targetRow = document.getElementById( targetId );

					if (targetRow) {
						const opening    = targetRow.hidden;
						targetRow.hidden = ! opening;
						toggleBtn.setAttribute( 'aria-expanded', opening ? 'true' : 'false' );
						toggleBtn.textContent = opening
							? ( toggleBtn.getAttribute( 'data-hide-label' ) || 'Hide' )
							: ( toggleBtn.getAttribute( 'data-show-label' ) || 'Details' );
					}
				}
			);

			// Collapsible toggle logic for Search Filters with localStorage persistence.
			const filterToggleBtn = wrapper.querySelector( '.vplens-filters-toggle-btn' );
			const filtersForm     = wrapper.querySelector( '.vplens-filters-form' );
			if (filterToggleBtn && filtersForm) {
				const toggleText = filterToggleBtn.querySelector( '.vplens-toggle-text' );
				const toggleIcon = filterToggleBtn.querySelector( '.dashicons' );

				const setFiltersState = function (isCollapsed) {
					if (isCollapsed) {
						filtersForm.classList.add( 'collapsed' );
						filterToggleBtn.classList.add( 'collapsed' );
						filterToggleBtn.setAttribute( 'aria-expanded', 'false' );
						if (toggleText) {
							toggleText.textContent = filterToggleBtn.getAttribute( 'data-show-text' ) || ( window.vplensAdminI18n && window.vplensAdminI18n.show_filters ? window.vplensAdminI18n.show_filters : 'Show Filters' );
						}
						if (toggleIcon) {
							toggleIcon.className = 'dashicons dashicons-arrow-down-alt2';
						}
					} else {
						filtersForm.classList.remove( 'collapsed' );
						filterToggleBtn.classList.remove( 'collapsed' );
						filterToggleBtn.setAttribute( 'aria-expanded', 'true' );
						if (toggleText) {
							toggleText.textContent = filterToggleBtn.getAttribute( 'data-hide-text' ) || ( window.vplensAdminI18n && window.vplensAdminI18n.hide_filters ? window.vplensAdminI18n.hide_filters : 'Hide Filters' );
						}
						if (toggleIcon) {
							toggleIcon.className = 'dashicons dashicons-arrow-up-alt2';
						}
					}
				};

				// Initial state from localStorage (default: expanded)
				const storedState = localStorage.getItem( 'vplens_filters_collapsed' );
				if (storedState === 'true') {
					setFiltersState( true );
				} else {
					setFiltersState( false );
				}

				filterToggleBtn.addEventListener(
					'click',
					function (e) {
						e.preventDefault();
						const isCurrentlyCollapsed = filtersForm.classList.contains( 'collapsed' );
						setFiltersState( ! isCurrentlyCollapsed );
						localStorage.setItem( 'vplens_filters_collapsed', ( ! isCurrentlyCollapsed ).toString() );
					}
				);
			}
			// Collapsible settings sections: the titles work as buttons, with the keyboard too.
			const sectionTitles = wrapper.querySelectorAll( '.vplens-customizer-section-title' );
			const syncSectionTitle = function (title) {
				const section = title.closest( '.vplens-customizer-section' );
				title.setAttribute( 'aria-expanded', section && section.classList.contains( 'active' ) ? 'true' : 'false' );
			};
			const toggleSection = function (title, open) {
				const section = title.closest( '.vplens-customizer-section' );
				if (section) {
					section.classList.toggle( 'active', open );
					syncSectionTitle( title );
				}
			};

			sectionTitles.forEach(
				function (title) {
					title.setAttribute( 'role', 'button' );
					title.setAttribute( 'tabindex', '0' );
					syncSectionTitle( title );
					title.addEventListener(
						'keydown',
						function (e) {
							if ('Enter' === e.key || ' ' === e.key) {
								e.preventDefault();
								toggleSection( title );
							}
						}
					);
				}
			);

			wrapper.addEventListener(
				'click',
				function (e) {
					const title = e.target.closest( '.vplens-customizer-section-title' );
					if ( ! title) {
						return;
					}

					e.preventDefault();
					toggleSection( title );
				}
			);

			// A link such as #vplens-section-vplens_analytics opens that section.
			if (window.location.hash && 0 === window.location.hash.indexOf( '#vplens-section-' )) {
				const target = document.getElementById( window.location.hash.slice( 1 ) );
				const title  = target ? target.querySelector( '.vplens-customizer-section-title' ) : null;
				if (title) {
					toggleSection( title, true );
					target.scrollIntoView( { block: 'start' } );
				}
			}

			if ( ! buttons.length) {
				return;
			}

			buttons.forEach(
				function (button) {
					button.addEventListener(
						'click',
						function () {
							const shortcode = button.getAttribute( 'data-copy-shortcode' );

							if ( ! shortcode) {
								return;
							}

							const originalLabel  = button.textContent;
							const setCopiedLabel = function () {
								button.textContent = copiedLabel;
								window.setTimeout(
									function () {
										button.textContent = originalLabel;
									},
									1500
								);
							};

							if (navigator.clipboard && navigator.clipboard.writeText) {
								navigator.clipboard.writeText( shortcode ).then( setCopiedLabel );
								return;
							}

							const textarea = document.createElement( 'textarea' );
							textarea.value = shortcode;
							textarea.setAttribute( 'readonly', 'readonly' );
							textarea.style.position = 'absolute';
							textarea.style.left     = '-9999px';
							document.body.appendChild( textarea );
							textarea.select();

							try {
								document.execCommand( 'copy' );
								setCopiedLabel();
							} finally {
								document.body.removeChild( textarea );
							}
						}
					);
				}
			);
		}
	);

})();

/**
 * Searches-over-time chart.
 *
 * The server prints the buckets as JSON plus a legend and a data table; this
 * draws the stacked columns as SVG at the container's real width, with a
 * tooltip on hover and keyboard focus.
 */
(function () {
	'use strict';

	var SVG_NS = 'http://www.w3.org/2000/svg';
	var COLORS = {
		found: '#257de0',
		zero: '#f47230',
		grid: '#e7e7e7',
		base: '#c2c2c2',
		muted: '#666666',
		hover: 'rgba(25, 25, 25, 0.06)'
	};
	var MARGIN  = { top: 12, right: 8, bottom: 28, left: 44 };
	var HEIGHT  = 240;
	var GAP     = 2;
	var RADIUS  = 4;
	var MAX_BAR = 24;

	var i18n   = window.vplensAdminI18n || {};
	var locale = document.documentElement.lang || undefined;
	var number = new Intl.NumberFormat( locale );
	var share  = new Intl.NumberFormat( locale, { style: 'percent', minimumFractionDigits: 1, maximumFractionDigits: 1 } );

	function svg( name, attrs ) {
		var node = document.createElementNS( SVG_NS, name );
		Object.keys( attrs || {} ).forEach(
			function ( key ) {
				node.setAttribute( key, String( attrs[ key ] ) );
			}
		);
		return node;
	}

	function html( name, className, text ) {
		var node = document.createElement( name );
		if ( className ) {
			node.className = className;
		}
		if ( undefined !== text ) {
			node.textContent = text;
		}
		return node;
	}

	function niceStep( max, ticks ) {
		if ( max <= 0 ) {
			return 1;
		}
		var raw  = max / ticks;
		var mag  = Math.pow( 10, Math.floor( Math.log10( raw ) ) );
		var norm = raw / mag;
		var step = ( norm <= 1 ? 1 : norm <= 2 ? 2 : norm <= 5 ? 5 : 10 ) * mag;
		return Math.max( 1, step );
	}

	// A column segment with rounded top corners and a square base.
	function columnPath( x, y, w, h, rounded ) {
		var r = rounded ? Math.min( RADIUS, w / 2, h ) : 0;
		return 'M' + x + ',' + ( y + h ) +
			'V' + ( y + r ) +
			( r ? 'Q' + x + ',' + y + ' ' + ( x + r ) + ',' + y : '' ) +
			'H' + ( x + w - r ) +
			( r ? 'Q' + ( x + w ) + ',' + y + ' ' + ( x + w ) + ',' + ( y + r ) : '' ) +
			'V' + ( y + h ) + 'Z';
	}

	function shareText( point ) {
		return point.n > 0 ? share.format( point.z / point.n ) : '–';
	}

	function buildTooltip( point ) {
		var tip  = html( 'div', 'vplens-chart-tip' );
		var rows = [
			{ key: '', value: point.n, label: i18n.chart_searches || 'Searches' },
			{ key: 'found', value: point.n - point.z, label: i18n.chart_found || 'Found results' },
			{ key: 'zero', value: point.z, label: ( i18n.chart_zero || 'No results' ) + ' (' + shareText( point ) + ')' }
		];

		tip.appendChild( html( 'div', 'vplens-chart-tip-title', point.t ) );
		rows.forEach(
			function ( row ) {
				var line = html( 'div', 'vplens-chart-tip-row' );
				var key  = html( 'span', 'vplens-chart-tip-key' + ( row.key ? ' vplens-chart-tip-key--' + row.key : '' ) );
				key.setAttribute( 'aria-hidden', 'true' );
				line.appendChild( key );
				line.appendChild( html( 'strong', 'vplens-chart-tip-value', number.format( row.value ) ) );
				line.appendChild( html( 'span', 'vplens-chart-tip-label', row.label ) );
				tip.appendChild( line );
			}
		);

		return tip;
	}

	function announceText( point ) {
		return point.t + ': ' +
			( i18n.chart_searches || 'Searches' ) + ' ' + number.format( point.n ) + ', ' +
			( i18n.chart_found || 'Found results' ) + ' ' + number.format( point.n - point.z ) + ', ' +
			( i18n.chart_zero || 'No results' ) + ' ' + number.format( point.z ) + ' (' + shareText( point ) + ')';
	}

	function initChart( container ) {
		var data;

		try {
			data = JSON.parse( container.getAttribute( 'data-vplens-chart' ) || '[]' );
		} catch ( e ) {
			return;
		}

		if ( ! Array.isArray( data ) || ! data.length ) {
			return;
		}

		var active = -1;
		var width  = 0;
		var geometry, highlight, tip, live, root;

		live = html( 'div', 'screen-reader-text' );
		live.setAttribute( 'aria-live', 'polite' );

		function hide() {
			if ( tip ) {
				tip.remove();
				tip = null;
			}
			if ( highlight ) {
				highlight.setAttribute( 'visibility', 'hidden' );
			}
		}

		function show( index, announce ) {
			if ( index < 0 || index >= data.length ) {
				return;
			}

			active = index;
			hide();

			var band = geometry.band;
			var left = MARGIN.left + band * index;
			highlight.setAttribute( 'x', left );
			highlight.setAttribute( 'visibility', 'visible' );

			tip = buildTooltip( data[ index ] );
			container.appendChild( tip );

			var tipWidth = tip.offsetWidth;
			var x        = left + band + 8;
			if ( x + tipWidth > width ) {
				x = left - 8 - tipWidth;
			}
			tip.style.left = Math.max( 0, x ) + 'px';
			tip.style.top  = MARGIN.top + 'px';

			if ( announce ) {
				live.textContent = announceText( data[ index ] );
			}
		}

		function draw() {
			var newWidth = Math.max( 280, Math.floor( container.clientWidth ) );
			if ( newWidth === width && root ) {
				return;
			}
			width = newWidth;

			var plotW = width - MARGIN.left - MARGIN.right;
			var plotH = HEIGHT - MARGIN.top - MARGIN.bottom;
			var max   = data.reduce( function ( m, p ) { return Math.max( m, p.n ); }, 0 );
			var step  = niceStep( max, 4 );
			var top   = Math.max( step, Math.ceil( max / step ) * step );
			var band  = plotW / data.length;
			var barW  = Math.max( 1, Math.min( MAX_BAR, band - Math.max( GAP, band * 0.3 ) ) );
			var base  = MARGIN.top + plotH;

			function y( value ) {
				return base - ( value / top ) * plotH;
			}

			geometry = { band: band };

			var chart = svg(
				'svg',
				{
					width: width,
					height: HEIGHT,
					viewBox: '0 0 ' + width + ' ' + HEIGHT,
					role: 'img',
					tabindex: 0,
					'class': 'vplens-chart-svg',
					'aria-label': container.getAttribute( 'data-label' ) || ''
				}
			);

			// Grid and y-axis labels.
			for ( var t = 0; t <= top; t += step ) {
				var gy = Math.round( y( t ) ) + 0.5;
				chart.appendChild( svg( 'line', { x1: MARGIN.left, x2: width - MARGIN.right, y1: gy, y2: gy, stroke: 0 === t ? COLORS.base : COLORS.grid, 'stroke-width': 1 } ) );
				var label = svg( 'text', { x: MARGIN.left - 8, y: gy, 'text-anchor': 'end', 'dominant-baseline': 'middle', fill: COLORS.muted, 'font-size': 11 } );
				label.textContent = number.format( t );
				chart.appendChild( label );
			}

			highlight = svg( 'rect', { x: MARGIN.left, y: MARGIN.top, width: band, height: plotH, fill: COLORS.hover, visibility: 'hidden' } );
			chart.appendChild( highlight );

			// Columns: "No results" on the baseline, "Found results" stacked on top.
			data.forEach(
				function ( point, i ) {
					var x     = MARGIN.left + band * i + ( band - barW ) / 2;
					var found = point.n - point.z;
					var floor = base;

					if ( point.z > 0 ) {
						var hz = Math.max( 1, base - y( point.z ) );
						chart.appendChild( svg( 'path', { d: columnPath( x, floor - hz, barW, hz, 0 === found ), fill: COLORS.zero } ) );
						floor = floor - hz - ( found > 0 ? GAP : 0 );
					}

					if ( found > 0 ) {
						var hf = Math.max( 1, floor - y( point.n ) );
						chart.appendChild( svg( 'path', { d: columnPath( x, floor - hf, barW, hf, true ), fill: COLORS.found } ) );
					}
				}
			);

			// X-axis labels, counted back from the most recent bucket.
			var every = Math.max( 1, Math.ceil( data.length / Math.max( 2, Math.floor( plotW / 72 ) ) ) );
			data.forEach(
				function ( point, i ) {
					if ( ( data.length - 1 - i ) % every !== 0 ) {
						return;
					}
					var cx     = MARGIN.left + band * i + band / 2;
					var anchor = 'middle';
					if ( cx < MARGIN.left + 28 ) {
						anchor = 'start';
						cx     = MARGIN.left + band * i;
					} else if ( cx > width - MARGIN.right - 28 ) {
						anchor = 'end';
						cx     = MARGIN.left + band * ( i + 1 );
					}
					var text = svg( 'text', { x: cx, y: HEIGHT - 8, 'text-anchor': anchor, fill: COLORS.muted, 'font-size': 11 } );
					text.textContent = point.l;
					chart.appendChild( text );
				}
			);

			chart.addEventListener(
				'pointermove',
				function ( event ) {
					var rect  = chart.getBoundingClientRect();
					var index = Math.floor( ( event.clientX - rect.left - MARGIN.left ) / band );
					if ( index >= 0 && index < data.length ) {
						if ( index !== active || ! tip ) {
							show( index, false );
						}
					} else {
						hide();
					}
				}
			);
			chart.addEventListener(
				'pointerleave',
				function () {
					if ( document.activeElement !== chart ) {
						hide();
					}
				}
			);
			chart.addEventListener(
				'focus',
				function () {
					show( active >= 0 ? active : data.length - 1, true );
				}
			);
			chart.addEventListener( 'blur', hide );
			chart.addEventListener(
				'keydown',
				function ( event ) {
					var next = active;
					if ( 'ArrowRight' === event.key ) {
						next = Math.min( data.length - 1, active + 1 );
					} else if ( 'ArrowLeft' === event.key ) {
						next = Math.max( 0, active - 1 );
					} else if ( 'Home' === event.key ) {
						next = 0;
					} else if ( 'End' === event.key ) {
						next = data.length - 1;
					} else if ( 'Escape' === event.key ) {
						hide();
						return;
					} else {
						return;
					}
					event.preventDefault();
					show( next, true );
				}
			);

			var hadFocus = root && document.activeElement === root;
			container.textContent = '';
			container.appendChild( chart );
			container.appendChild( live );
			root = chart;
			tip  = null;

			if ( hadFocus ) {
				chart.focus();
			}
		}

		draw();

		if ( 'ResizeObserver' in window ) {
			var frame = 0;
			new ResizeObserver(
				function () {
					window.cancelAnimationFrame( frame );
					frame = window.requestAnimationFrame( draw );
				}
			).observe( container );
		}
	}

	window.addEventListener(
		'DOMContentLoaded',
		function () {
			document.querySelectorAll( '.vplens-chart-plot[data-vplens-chart]' ).forEach( initChart );
		}
	);
})();
