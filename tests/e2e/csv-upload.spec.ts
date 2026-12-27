import { test, expect } from '@wordpress/e2e-test-utils-playwright';

// SPEC F11: the "Upload a CSV" field works as a guest, without JavaScript, and its lines join the rest.
test.describe( 'Upload a CSV', () => {
	const stamp = Date.now();
	const skus = [ `E2E-CSV-A-${ stamp }`, `E2E-CSV-B-${ stamp }` ];
	const names = [ `CSV upload A ${ stamp }`, `CSV upload B ${ stamp }` ];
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
			title: `CSV upload ${ stamp }`,
			content: '<!-- wp:shortcode -->[perfqo_form]<!-- /wp:shortcode -->',
			status: 'publish',
		} );
		pageLink = created.link;
	} );

	test( 'adds the good rows and file lines, and keeps the unknown file line with its message', async ( { browser } ) => {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await page.goto( pageLink );

		await page.getByLabel( 'SKU, line 1' ).fill( skus[ 0 ] );
		await page.getByLabel( 'Upload a CSV' ).setInputFiles( {
			name: 'lines.csv',
			mimeType: 'text/csv',
			buffer: Buffer.from( `sku,quantity\n${ skus[ 1 ] },3\nNOPE-1,1\n` ),
		} );
		await page.getByRole( 'button', { name: 'Add all to cart' } ).click();

		await expect( page.locator( '.perfqo-summary' ) ).toContainText( '2 lines added' );
		await expect( page.locator( '.perfqo-error' ) ).toHaveText( 'Line 3 (NOPE-1): SKU not found' );
		await expect( page.getByLabel( 'SKU, line 1' ) ).toHaveValue( 'NOPE-1' );

		// The dev site's store pages are "Coming soon" to guests, so the guest's cart is read through the Store API.
		const cart = await ( await page.request.get( '/wp-json/wc/store/v1/cart' ) ).json();
		const inCart = cart.items.map( ( item: { name: string; quantity: number } ) => [ item.name, item.quantity ] );
		expect( inCart ).toEqual( expect.arrayContaining( [ [ names[ 0 ], 1 ], [ names[ 1 ], 3 ] ] ) );
		expect( inCart ).toHaveLength( 2 );
		await context.close();
	} );

	test( 'a file that is not a CSV adds nothing and says so', async ( { browser } ) => {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await page.goto( pageLink );

		await page.getByLabel( 'SKU, line 1' ).fill( skus[ 0 ] );
		await page.getByLabel( 'Upload a CSV' ).setInputFiles( {
			name: 'list.xlsx',
			mimeType: 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
			buffer: Buffer.from( 'PK\u0003\u0004 not a csv file' ),
		} );
		await page.getByRole( 'button', { name: 'Add all to cart' } ).click();

		await expect( page.locator( '[role="alert"]' ) ).toContainText( 'That file is not a CSV' );

		const cart = await ( await page.request.get( '/wp-json/wc/store/v1/cart' ) ).json();
		expect( cart.items ).toHaveLength( 0 );
		await context.close();
	} );
} );
