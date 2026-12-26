import { test, expect } from '@wordpress/e2e-test-utils-playwright';

// SPEC F2, F6: the form's main flow, as a guest.
test.describe( 'Add all to cart', () => {
	const stamp = Date.now();
	const skus = [ `E2E-A-${ stamp }`, `E2E-B-${ stamp }` ];
	const names = [ `Quick order A ${ stamp }`, `Quick order B ${ stamp }` ];
	let pageLink = '';

	test.beforeAll( async ( { requestUtils } ) => {
		for ( const [ i, sku ] of skus.entries() ) {
			await requestUtils.rest( {
				method: 'POST',
				path: '/wc/v3/products',
				data: { name: names[ i ], sku, regular_price: '5', status: 'publish' },
			} );
		}
		const created = await requestUtils.createPage( {
			title: `Quick order ${ stamp }`,
			content: '<!-- wp:shortcode -->[perfqo_form]<!-- /wp:shortcode -->',
			status: 'publish',
		} );
		pageLink = created.link;
	} );

	test( 'adds the good lines and keeps the unknown one with its message', async ( { browser } ) => {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await page.goto( pageLink );

		await page.getByLabel( 'SKU, line 1' ).fill( skus[ 0 ] );
		await page.getByLabel( 'Quantity, line 1' ).fill( '2' );
		await page.getByLabel( 'SKU, line 2' ).fill( skus[ 1 ] );
		await page.getByLabel( 'Or paste a list' ).fill( 'NOPE-1, 1' );
		await page.getByRole( 'button', { name: 'Add all to cart' } ).click();

		await expect( page.locator( '.perfqo-summary' ) ).toContainText( '2 lines added' );
		await expect( page.getByLabel( 'SKU, line 1' ) ).toHaveValue( 'NOPE-1' );
		await expect( page.locator( '.perfqo-error' ) ).toHaveText( 'Line 3 (NOPE-1): SKU not found' );

		await expect( page.locator( '.perfqo-summary' ).getByRole( 'link', { name: 'View cart' } ) ).toBeVisible();

		// The dev site's store pages are "Coming soon" to guests, so the guest's cart is read through the Store API.
		const cart = await ( await page.request.get( '/wp-json/wc/store/v1/cart' ) ).json();
		const inCart = cart.items.map( ( item: { name: string; quantity: number } ) => [ item.name, item.quantity ] );
		expect( inCart ).toEqual( expect.arrayContaining( [ [ names[ 0 ], 2 ], [ names[ 1 ], 1 ] ] ) );
		expect( inCart ).toHaveLength( 2 );
		await context.close();
	} );
} );
