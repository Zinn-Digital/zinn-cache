/**
 * Zinn® Cache Exclusions tab: one box that searches every exclusion at once (addresses, query
 * parameters and cookies; built-in and the site's own).
 *
 * Loaded on the Zinn® Cache screen only. The entries are printed by PHP in `data-entries`; nothing
 * is fetched, nothing is stored.
 *
 * @package Zinn\Cache
 */
( function ( root ) {
	'use strict';

	/**
	 * The entries a query matches: every word must appear in the value, its list name or its source.
	 *
	 * @param {Array}  entries Entries with value, groupLabel and sourceLabel.
	 * @param {string} query   What was typed.
	 * @return {Array}
	 */
	function filter( entries, query ) {
		var words = String( query ).toLowerCase().split( /\s+/ ).filter( Boolean );
		if ( ! words.length ) {
			return [];
		}
		return entries.filter( function ( e ) {
			var hay = ( e.value + ' ' + e.groupLabel + ' ' + e.sourceLabel ).toLowerCase();
			return words.every( function ( w ) {
				return hay.indexOf( w ) !== -1;
			} );
		} );
	}

	function init( doc ) {
		var box = doc.querySelector( '[data-zinn-cache-exclsearch]' );
		var t = root.zinnCacheExclSearch || {};
		if ( ! box ) {
			return;
		}
		var entries = [];
		try {
			entries = JSON.parse( box.getAttribute( 'data-entries' ) || '[]' );
		} catch {
			return;
		}
		var label = doc.createElement( 'label' );
		label.setAttribute( 'for', 'zinn-cache-exclsearch' );
		label.textContent = t.label || '';
		var input = doc.createElement( 'input' );
		input.type = 'search';
		input.id = 'zinn-cache-exclsearch';
		input.className = 'regular-text';
		input.setAttribute( 'autocomplete', 'off' );
		var status = doc.createElement( 'p' );
		status.setAttribute( 'role', 'status' );
		var list = doc.createElement( 'ul' );
		box.appendChild( label );
		box.appendChild( doc.createTextNode( ' ' ) );
		box.appendChild( input );
		box.appendChild( status );
		box.appendChild( list );

		input.addEventListener( 'input', function () {
			var hits = filter( entries, input.value );
			list.textContent = '';
			hits.forEach( function ( e ) {
				var li = doc.createElement( 'li' );
				var code = doc.createElement( 'code' );
				code.textContent = e.value;
				li.appendChild( code );
				li.appendChild( doc.createTextNode( ' ' + e.groupLabel + ' · ' + e.sourceLabel ) );
				list.appendChild( li );
			} );
			if ( ! input.value.trim() ) {
				status.textContent = '';
			} else if ( hits.length ) {
				status.textContent = ( t.found || '%d' ).replace( '%d', String( hits.length ) );
			} else {
				status.textContent = t.none || '';
			}
		} );
	}

	root.zinnCacheExclFilter = filter;
	if ( root.document ) {
		init( root.document );
	}
}( typeof window !== 'undefined' ? window : globalThis ) );
