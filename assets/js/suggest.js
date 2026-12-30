/** SKU suggestions (SPEC F3): a combobox of image, SKU and name. */
( () => {
	const add = ( p, tag, s ) => {
		const e = document.createElement( tag );
		e.textContent = s || '';
		p.appendChild( e );
		return e;
	};
	const set = ( e, a ) =>
		Object.keys( a ).forEach( ( k ) => e.setAttribute( k, a[ k ] ) );

	function setup( f ) {
		const d = f.dataset;
		const live = add( f, 'div' );
		live.setAttribute( 'aria-live', 'polite' );
		live.style.cssText =
			'position:absolute;width:1px;height:1px;overflow:hidden;clip-path:inset(50%)';
		f.querySelectorAll( '[name="perfqo_sku[]"]' ).forEach( ( i ) =>
			watch( i, d, ( n ) => {
				live.textContent = d.perfqoTextFound.replace( '%d', n );
			} )
		);
	}

	function watch( i, d, say ) {
		const id = i.id + '-box';
		const ul = document.createElement( 'ul' );
		let items = [];
		let act = -1;
		let timer;
		let ctl;
		ul.id = id;
		ul.setAttribute( 'role', 'listbox' );
		ul.style.cssText =
			'position:absolute;inset-inline-start:0;z-index:9;margin:0;padding:0;list-style:none;background:Canvas;color:CanvasText;border:1px solid;max-height:20em;overflow-y:auto;width:max-content;max-width:90vw';
		i.parentNode.style.position = 'relative';
		i.after( ul );
		set( i, {
			role: 'combobox',
			'aria-autocomplete': 'list',
			'aria-controls': id,
		} );

		function close() {
			ul.hidden = true;
			ul.textContent = '';
			items = [];
			act = -1;
			i.setAttribute( 'aria-expanded', 'false' );
			i.removeAttribute( 'aria-activedescendant' );
		}
		close();

		function pick( x ) {
			i.value = x.sku;
			i.dataset.perfqoType = x.type;
			close();
			i.dispatchEvent( new Event( 'change', { bubbles: true } ) );
		}

		function show( list ) {
			close();
			items = list.slice( 0, 10 );
			say( items.length );
			items.forEach( ( x, j ) => {
				const li = add( ul, 'li' );
				set( li, { id: id + j, role: 'option' } );
				li.style.cssText =
					'display:flex;gap:.5em;align-items:center;padding:4px 8px';
				const p = add( li, x.image ? 'img' : 'span' );
				p.style.cssText = 'flex:none;width:32px;height:32px';
				if ( x.image ) {
					p.alt = '';
					p.width = p.height = 32;
					p.loading = 'lazy';
					p.src = x.image;
				}
				add( li, 'span', x.sku + ' — ' + x.name );
				li.onmousedown = ( e ) => e.preventDefault();
				li.onclick = () => pick( x );
			} );
			ul.hidden = ! items.length;
			i.setAttribute( 'aria-expanded', ! ul.hidden );
		}

		function stop() {
			clearTimeout( timer );
			if ( ctl ) {
				ctl.abort();
			}
		}

		i.addEventListener( 'input', () => {
			const q = i.value.trim();
			stop();
			delete i.dataset.perfqoType;
			if ( q.length < 2 ) {
				return close();
			}
			timer = setTimeout( () => {
				const c = ( ctl = new AbortController() );
				const u = new URL( d.perfqoRest, window.location );
				u.searchParams.set( 'q', q );
				fetch( u, {
					headers: { 'X-WP-Nonce': d.perfqoNonce },
					signal: c.signal,
				} )
					.then( ( r ) => ( r.ok ? r.json() : Promise.reject() ) )
					.then( show )
					.catch( () => c.signal.aborted || close() );
			}, 250 );
		} );

		i.addEventListener( 'keydown', ( e ) => {
			const k = { ArrowDown: 1, ArrowUp: -1 }[ e.key ];
			const n = items.length;
			if ( ! n ) {
				return;
			}
			if ( k ) {
				act = ( act + k + n ) % n;
				[ ...ul.children ].forEach( ( li, j ) => {
					li.setAttribute( 'aria-selected', j === act );
					li.style.outline = j === act ? '2px solid' : '';
				} );
				i.setAttribute( 'aria-activedescendant', id + act );
				ul.children[ act ].scrollIntoView( { block: 'nearest' } );
				return e.preventDefault();
			}
			if ( e.key === 'Enter' && act >= 0 ) {
				pick( items[ act ] );
			} else if ( e.key !== 'Escape' ) {
				return;
			}
			e.preventDefault();
			close();
		} );

		i.addEventListener( 'blur', () => {
			stop();
			close();
		} );
	}

	const init = () =>
		document.querySelectorAll( 'form[data-perfqo-rest]' ).forEach( setup );
	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
