import { test, expect } from '@wordpress/e2e-test-utils-playwright';

// SPEC F1, §9 Blocks\Register: the block's main flow. The administrator inserts the block in a page,
// and a guest orders from that page.
test.describe( 'Quick Order Form block', () => {
	const stamp = Date.now();
	const sku = `E2E-BLOCK-${ stamp }`;
	const name = `Quick order block ${ stamp }`;

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.rest( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name, sku, regular_price: '5', status: 'publish' },
		} );
	} );

	test( 'the block inserts the form, and a guest orders from the published page', async ( { admin, editor, page, browser, requestUtils } ) => {
		await admin.createNewPost( { postType: 'page', title: `Quick order page ${ stamp }` } );
		await editor.insertBlock( { name: 'performant/quick-order' } );
		await editor.publishPost();

		const postId = new URL( page.url() ).searchParams.get( 'post' );
		expect( postId, 'the published page has an id' ).not.toBeNull();
		const { link } = await requestUtils.rest( { method: 'GET', path: `/wp/v2/pages/${ postId }` } );

		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const guest = await context.newPage();
		await guest.goto( link );

		await guest.getByLabel( 'SKU, line 1' ).fill( sku );
		await guest.getByLabel( 'Quantity, line 1' ).fill( '2' );
		await guest.getByRole( 'button', { name: 'Add all to cart' } ).click();

		await expect( guest.locator( '.perfqo-summary' ) ).toContainText( '1 line added' );

		// The dev site's store pages are "Coming soon" to guests, so the guest's cart is read through the Store API.
		const cart = await ( await guest.request.get( '/wp-json/wc/store/v1/cart' ) ).json();
		const inCart = cart.items.map( ( item: { name: string; quantity: number } ) => [ item.name, item.quantity ] );
		expect( inCart ).toEqual( [ [ name, 2 ] ] );
		await context.close();
	} );
} );
