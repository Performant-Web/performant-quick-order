/** Lists a chosen variable parent's variations; pressing one fills the SKU. */
( () => {
	function setup( f ) {
		const url = f.dataset.perfqoVariations;
		const t = ( k, n ) =>
			f.getAttribute( 'data-perfqo-text-' + k ).replace( '%d', n );
		let box;
		const clear = () => box && box.remove();
		const add = ( p, tag, s ) => {
			const e = document.createElement( tag );
			e.textContent = s;
			p.appendChild( e );
			return e;
		};

		function show( i, d ) {
			const v = d.variations;
			clear();
			box = add( i.parentNode, 'div', '' );
			box.className = 'perfqo-variations';
			box.setAttribute( 'aria-live', 'polite' );
			if ( ! v.length ) {
				add( box, 'p', t( 'none' ) );
			}
			const ul = add( box, 'ul', '' );
			v.forEach( ( x ) => {
				const s = x.sku + ' — ' + x.attributes;
				const b = add( add( ul, 'li', '' ), 'button', s );
				b.append( ' (' + t( x.stock_status ) + ')' );
				b.type = 'button';
				b.onmousedown = ( e ) => e.preventDefault();
				b.onclick = () => {
					i.value = x.sku;
					clear();
					i.focus();
				};
			} );
			if ( d.unorderable > 0 ) {
				add( box, 'p', t( 'unorderable', d.unorderable ) );
			}
			if ( d.more ) {
				add( box, 'p', t( 'more', v.length ) );
			}
		}

		f.addEventListener( 'change', ( e ) => {
			const i = e.target;
			clear();
			const o = [ ...( i.list ? i.list.options : [] ) ].find(
				( x ) => x.value === i.value
			);
			if ( ! o || o.dataset.perfqoType !== 'variable' ) {
				return;
			}
			const u = new URL( url, window.location.href );
			u.searchParams.set( 'sku', i.value );
			window
				.fetch( u, {
					headers: { 'X-WP-Nonce': f.dataset.perfqoNonce },
				} )
				.then( ( r ) => ( r.ok ? r.json() : Promise.reject() ) )
				.then( ( d ) => show( i, d ) )
				.catch( clear );
		} );
	}

	const all = 'form[data-perfqo-variations]';
	const init = () => document.querySelectorAll( all ).forEach( setup );
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
