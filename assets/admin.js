/* OrderTrust admin screen: tabs without a reload, live counts and message previews. */
( function () {
	'use strict';

	var wrap = document.querySelector( '.ot-wrap' );
	if ( ! wrap ) {
		return;
	}

	var tabs = wrap.querySelectorAll( '.ot-tab' );
	var panels = wrap.querySelectorAll( '.ot-panel' );
	var savebar = wrap.querySelector( '.ot-savebar' );
	var referer = wrap.querySelector( 'input[name="_wp_http_referer"]' );

	function show( id, focus ) {
		var found = false;
		tabs.forEach( function ( tab ) {
			var on = tab.getAttribute( 'data-tab' ) === id;
			found = found || on;
			tab.classList.toggle( 'is-active', on );
			tab.setAttribute( 'aria-selected', on ? 'true' : 'false' );
			tab.setAttribute( 'tabindex', on ? '0' : '-1' );
			if ( on && focus ) {
				tab.focus();
			}
		} );
		if ( ! found ) {
			return;
		}
		panels.forEach( function ( panel ) {
			panel.hidden = panel.id !== 'ot-panel-' + id;
			panel.classList.toggle( 'is-active', ! panel.hidden );
		} );
		if ( savebar ) {
			savebar.hidden = savebar.getAttribute( 'data-hide-on' ) === id;
		}

		// Keep the tab in the address and in the page WordPress returns to after saving.
		var url = new URL( window.location.href );
		url.searchParams.set( 'tab', id );
		url.searchParams.delete( 'settings-updated' );
		window.history.replaceState( null, '', url.toString() );
		if ( referer ) {
			referer.value = url.pathname + url.search;
		}
	}

	tabs.forEach( function ( tab, index ) {
		tab.addEventListener( 'click', function ( event ) {
			event.preventDefault();
			show( tab.getAttribute( 'data-tab' ) );
		} );
		tab.addEventListener( 'keydown', function ( event ) {
			var rtl = document.documentElement.dir === 'rtl';
			var next = { ArrowRight: rtl ? -1 : 1, ArrowLeft: rtl ? 1 : -1 }[ event.key ];
			if ( ! next ) {
				return;
			}
			event.preventDefault();
			var target = tabs[ ( index + next + tabs.length ) % tabs.length ];
			show( target.getAttribute( 'data-tab' ), true );
		} );
	} );

	// Links inside the Overview that open another tab.
	wrap.querySelectorAll( '[data-goto]' ).forEach( function ( link ) {
		link.addEventListener( 'click', function ( event ) {
			event.preventDefault();
			show( link.getAttribute( 'data-goto' ) );
			var hash = link.getAttribute( 'href' ).split( '#' )[ 1 ];
			var field = hash ? document.getElementById( hash ) : null;
			if ( field ) {
				field.focus();
			}
		} );
	} );

	// Live count of blocklist lines.
	wrap.querySelectorAll( '[data-count-for]' ).forEach( function ( badge ) {
		var area = document.getElementById( badge.getAttribute( 'data-count-for' ) );
		if ( ! area ) {
			return;
		}
		area.addEventListener( 'input', function () {
			badge.textContent = area.value.split( /[\r\n,]+/ ).filter( function ( line ) {
				return line.trim() !== '';
			} ).length;
		} );
	} );

	// Live message preview.
	wrap.querySelectorAll( '[data-preview]' ).forEach( function ( input ) {
		var target = document.getElementById( input.getAttribute( 'data-preview' ) );
		if ( ! target ) {
			return;
		}
		input.addEventListener( 'input', function () {
			target.textContent = input.value;
		} );
	} );

	// Mark unsaved changes.
	var form = document.getElementById( 'ot-form' );
	if ( form && savebar ) {
		form.addEventListener( 'input', function () {
			savebar.classList.add( 'is-dirty' );
		} );
		form.addEventListener( 'change', function () {
			savebar.classList.add( 'is-dirty' );
		} );
	}
}() );
