import { test, expect } from '@wordpress/e2e-test-utils-playwright';

// SPEC F13: picking a variable parent in the suggestion list lists its variations; pressing one fills the row.
test.describe( 'Variation picker', () => {
	const stamp = Date.now();
	const parent = `E2E-VP-${ stamp }`;
	const simple = `E2E-VS-${ stamp }`;
	const varSkus = [ `${ parent }-S`, `${ parent }-M` ];
	let pageLink = '';

	test.beforeAll( async ( { requestUtils } ) => {
		const product = await requestUtils.rest( {
			method: 'POST',
			path: '/wc/v3/products',
			data: {
				name: `Variable ${ stamp }`,
				type: 'variable',
				sku: parent,
				status: 'publish',
				attributes: [ { name: 'Size', variation: true, visible: true, options: [ 'S', 'M', 'L' ] } ],
			},
		} );
		const variations = [ { sku: varSkus[ 0 ], size: 'S' }, { sku: varSkus[ 1 ], size: 'M' }, { sku: '', size: 'L' } ];
		for ( const v of variations ) {
			await requestUtils.rest( {
				method: 'POST',
				path: `/wc/v3/products/${ product.id }/variations`,
				data: { sku: v.sku, regular_price: '5', attributes: [ { name: 'Size', option: v.size } ] },
			} );
		}
		await requestUtils.rest( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name: `Simple ${ stamp }`, sku: simple, regular_price: '5', status: 'publish' },
		} );
		const created = await requestUtils.createPage( {
			title: `Variation picker ${ stamp }`,
			content: '<!-- wp:shortcode -->[perfqo_form]<!-- /wp:shortcode -->',
			status: 'publish',
		} );
		pageLink = created.link;
	} );

	test( 'a guest picks a variation and orders it; a simple SKU shows no list', async ( { browser } ) => {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await page.goto( pageLink );
		const sku = page.getByRole( 'combobox', { name: 'SKU, line 1' } );
		const option = ( value: string ) => page.getByRole( 'option', { name: new RegExp( `^${ value } —` ) } );

		await sku.fill( simple );
		await option( simple ).click();
		await expect( sku ).toHaveValue( simple );
		await expect( page.locator( '.perfqo-variations' ) ).toHaveCount( 0 );

		await sku.fill( parent );
		await option( parent ).click();
		await expect( sku ).toHaveValue( parent );

		const list = page.locator( '.perfqo-variations' );
		await expect( list.getByRole( 'button' ) ).toHaveCount( 2 );
		await expect( list ).toContainText( '1 cannot be ordered here' );
		await list.getByRole( 'button', { name: new RegExp( varSkus[ 1 ] ) } ).click();

		await expect( sku ).toHaveValue( varSkus[ 1 ] );
		await expect( page.locator( '.perfqo-variations' ) ).toHaveCount( 0 );
		await page.getByRole( 'button', { name: 'Add all to cart' } ).click();
		await expect( page.locator( '.perfqo-summary' ) ).toContainText( '1 line added' );
		await context.close();
	} );

	test( 'without JavaScript a refused parent lists its variation SKUs', async ( { browser } ) => {
		const context = await browser.newContext( { javaScriptEnabled: false, storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await page.goto( pageLink );
		await page.getByLabel( 'SKU, line 1' ).fill( parent );
		await page.getByRole( 'button', { name: 'Add all to cart' } ).click();
		await expect( page.locator( '.perfqo-error' ) ).toContainText( 'product with choices' );
		const hint = page.locator( '.perfqo-variation-hint' );
		await expect( hint ).toContainText( 'Choices:' );
		await expect( hint ).toContainText( varSkus[ 0 ] );
		await expect( hint ).toContainText( varSkus[ 1 ] );
		await context.close();
	} );
} );
