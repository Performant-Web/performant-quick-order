import path from 'path';
import { test, expect, Page, Locator } from '@wordpress/e2e-test-utils-playwright';

// Gives every SKU cell left padding, so the input sits 40 px inside the cell's padding edge. Without
// that, the browser's static position and suggest.js's inset-inline-start:0 land on different
// edges, and the position check below can tell the fix from its absence.
async function padSkuCells( page: Page ) {
	await page.addStyleTag( {
		content: '.perfqo-rows td:has(> input[name="perfqo_sku[]"]) { padding-inline-start: 40px !important; }',
	} );
}

// The suggestion list opens in its SKU cell, at the cell's padding edge (suggest.js sets
// position:relative on the cell and inset-inline-start:0 on the list). It must not sit where the
// browser would place it after the input, which is 40 px further in.
async function expectListAtCellPaddingEdge( page: Page, field: Locator ) {
	const list = page.getByRole( 'listbox' );
	await expect( list ).toBeVisible();
	const listBox = await list.boundingBox();
	const fieldBox = await field.boundingBox();
	expect( listBox ).not.toBeNull();
	expect( fieldBox ).not.toBeNull();
	const cellPaddingEdge = await field.evaluate( ( el: HTMLElement ) => {
		const cell = el.parentElement as HTMLElement;
		return cell.getBoundingClientRect().left + cell.clientLeft;
	} );
	expect( Math.abs( ( listBox?.x ?? NaN ) - cellPaddingEdge ) ).toBeLessThanOrEqual( 1 );
	expect( ( fieldBox?.x ?? NaN ) - ( listBox?.x ?? NaN ) ).toBeGreaterThanOrEqual( 30 );
}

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

// SPEC F3: the suggestion list shows each product's image, SKU and name, and works by keyboard.
test.describe( 'SKU suggestions', () => {
	const stamp = Date.now();
	const sku = `E2E-SUG-${ stamp }`;
	const name = `Suggested ${ stamp }`;
	let pageLink = '';

	test.beforeAll( async ( { requestUtils } ) => {
		const media = await requestUtils.uploadMedia( path.join( __dirname, 'fixtures', 'product-image.png' ) );
		await requestUtils.rest( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name, sku, regular_price: '5', status: 'publish', images: [ { id: media.id } ] },
		} );
		const created = await requestUtils.createPage( {
			title: `Suggestions ${ stamp }`,
			content: '<!-- wp:shortcode -->[perfqo_form]<!-- /wp:shortcode -->',
			status: 'publish',
		} );
		pageLink = created.link;
	} );

	test( 'a guest picks a suggestion by keyboard and orders it', async ( { browser } ) => {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await page.goto( pageLink );
		const field = page.getByRole( 'combobox', { name: 'SKU, line 1' } );

		await padSkuCells( page );
		await field.pressSequentially( sku.slice( 0, -2 ) );
		const first = page.getByRole( 'listbox' ).getByRole( 'option' ).first();
		await expect( first ).toContainText( `${ sku } — ${ name }` );
		await expect( first.locator( 'img' ) ).toHaveAttribute( 'alt', '' );
		await expect( field ).toHaveAttribute( 'aria-expanded', 'true' );
		await expectListAtCellPaddingEdge( page, field );

		await field.press( 'ArrowDown' );
		await expect( field ).toHaveAttribute( 'aria-activedescendant', ( await first.getAttribute( 'id' ) ) ?? '' );
		await field.press( 'Enter' );
		await expect( field ).toHaveValue( sku );
		await expect( field ).toHaveAttribute( 'aria-expanded', 'false' );

		await page.getByRole( 'button', { name: 'Add all to cart' } ).click();
		await expect( page.locator( '.perfqo-summary' ) ).toContainText( '1 line added' );
		await context.close();
	} );
} );

// SPEC F1: "Add a row" adds an empty row, focused, and a SKU typed there is added with the rest.
test.describe( 'Add a row', () => {
	const stamp = Date.now();
	const sku = `E2E-ROW-${ stamp }`;
	const name = `Added row ${ stamp }`;
	let pageLink = '';

	test.beforeAll( async ( { requestUtils } ) => {
		await requestUtils.rest( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name, sku, regular_price: '5', status: 'publish' },
		} );
		const created = await requestUtils.createPage( {
			title: `Add a row ${ stamp }`,
			content: '<!-- wp:shortcode -->[perfqo_form]<!-- /wp:shortcode -->',
			status: 'publish',
		} );
		pageLink = created.link;
	} );

	test( 'a guest adds two rows and orders from the seventh', async ( { browser } ) => {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await page.goto( pageLink );

		await padSkuCells( page );
		const add = page.getByRole( 'button', { name: 'Add a row' } );
		await add.click();
		await add.click();

		await expect( page.locator( '.perfqo-rows tbody tr' ) ).toHaveCount( 7 );
		const seventh = page.getByRole( 'combobox', { name: 'SKU, line 7' } );
		await expect( seventh ).toBeFocused();
		await seventh.fill( sku );
		await expectListAtCellPaddingEdge( page, seventh );
		await page.getByLabel( 'Quantity, line 7' ).fill( '3' );
		await page.getByRole( 'button', { name: 'Add all to cart' } ).click();

		await expect( page.locator( '.perfqo-summary' ) ).toContainText( '1 line added' );
		const cart = await ( await page.request.get( '/wp-json/wc/store/v1/cart' ) ).json();
		const inCart = cart.items.map( ( item: { name: string; quantity: number } ) => [ item.name, item.quantity ] );
		expect( inCart ).toEqual( [ [ name, 3 ] ] );
		await context.close();
	} );
} );
