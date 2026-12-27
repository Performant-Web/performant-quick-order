/**
 * SKU suggestions: fills each SKU field's <datalist> from the site's own REST route.
 * Any failure leaves the list empty; typing a full SKU still works through the form POST.
 */
( () => {
	const DELAY = 250;
	const MIN = 2;

	function setup( form ) {
		if ( ! window.fetch || ! window.AbortController ) {
			return;
		}
		const url = form.getAttribute( 'data-perfqo-rest' );
		const nonce = form.getAttribute( 'data-perfqo-nonce' );
		form.querySelectorAll( 'input[name="perfqo_sku[]"]' ).forEach(
			( input ) => watch( input, url, nonce )
		);
	}

	function watch( input, url, nonce ) {
		const list = input.list;
		let timer = 0;
		let controller = null;
		if ( ! list ) {
			return;
		}

		function search( q ) {
			const mine = new window.AbortController();
			controller = mine;
			const sep = url.indexOf( '?' ) < 0 ? '?' : '&';
			window
				.fetch( url + sep + 'q=' + encodeURIComponent( q ), {
					headers: { 'X-WP-Nonce': nonce },
					credentials: 'same-origin',
					signal: mine.signal,
				} )
				.then( ( r ) => {
					if ( ! r.ok ) {
						throw new Error( 'status' );
					}
					return r.json();
				} )
				.then( ( items ) => {
					list.textContent = '';
					if ( ! Array.isArray( items ) ) {
						return;
					}
					items.slice( 0, 10 ).forEach( ( item ) => {
						const o = document.createElement( 'option' );
						o.value = item.sku;
						o.label = item.name || '';
						o.dataset.perfqoType = item.type || '';
						list.appendChild( o );
					} );
				} )
				.catch( () => {
					if ( ! mine.signal.aborted ) {
						list.textContent = '';
					}
				} );
		}

		input.addEventListener( 'input', () => {
			clearTimeout( timer );
			if ( controller ) {
				controller.abort();
			}
			const q = input.value.trim();
			if ( q.length < MIN ) {
				list.textContent = '';
				return;
			}
			timer = setTimeout( () => search( q ), DELAY );
		} );
	}

	function init() {
		document.querySelectorAll( 'form[data-perfqo-rest]' ).forEach( setup );
	}

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', init );
	} else {
		init();
	}
} )();
