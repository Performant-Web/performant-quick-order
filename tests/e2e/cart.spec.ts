import { test, expect, type Browser } from '@wordpress/e2e-test-utils-playwright';

// SPEC F7, §3 P3, §12: a guest's added lines show in the classic and the block cart, and the
// Mini-Cart block's badge reads 5 after the submit (a full-page POST re-renders it).
//
// WooCommerce's "Coming soon" mode hides the Mini-Cart block (it renders nothing) and store pages
// from guests. The test turns it off for its run and puts it back afterwards. The carts are read on
// custom pages, which are not store pages.
const COMING_SOON_OPTION = 'woocommerce_coming_soon';

// The Cart block needs its wrapper markup; the bare self-closing block renders nothing.
const BLOCK_CART = [
	'<!-- wp:woocommerce/cart -->',
	'<div class="wp-block-woocommerce-cart is-loading"><!-- wp:woocommerce/filled-cart-block -->',
	'<div class="wp-block-woocommerce-filled-cart-block"><!-- wp:woocommerce/cart-items-block -->',
	'<div class="wp-block-woocommerce-cart-items-block"><!-- wp:woocommerce/cart-line-items-block -->',
	'<div class="wp-block-woocommerce-cart-line-items-block"></div><!-- /wp:woocommerce/cart-line-items-block -->',
	'</div><!-- /wp:woocommerce/cart-items-block --></div><!-- /wp:woocommerce/filled-cart-block --></div>',
	'<!-- /wp:woocommerce/cart -->',
].join( '\n' );

test.describe( 'Classic and block cart', () => {
	const stamp = Date.now();
	const skus = [ `E2E-CART-A-${ stamp }`, `E2E-CART-B-${ stamp }` ];
	const names = [ `Cart line A ${ stamp }`, `Cart line B ${ stamp }` ];
	let formLink = '';
	let classicLink = '';
	let blockLink = '';
	let comingSoonBefore = 'yes';

	test.beforeAll( async ( { requestUtils } ) => {
		const current = await requestUtils.rest( {
			method: 'GET',
			path: `/wc-admin/options?options=${ COMING_SOON_OPTION }`,
		} );
		comingSoonBefore = current[ COMING_SOON_OPTION ];
		await requestUtils.rest( { method: 'POST', path: '/wc-admin/options', data: { [ COMING_SOON_OPTION ]: 'no' } } );

		for ( const [ i, sku ] of skus.entries() ) {
			await requestUtils.rest( {
				method: 'POST',
				path: '/wc/v3/products',
				data: { name: names[ i ], sku, regular_price: '5', status: 'publish' },
			} );
		}
		const form = await requestUtils.createPage( {
			title: `Cart form ${ stamp }`,
			content: '<!-- wp:woocommerce/mini-cart /-->\n<!-- wp:shortcode -->[perfqo_form]<!-- /wp:shortcode -->',
			status: 'publish',
		} );
		formLink = form.link;
		const classic = await requestUtils.createPage( {
			title: `Classic cart ${ stamp }`,
			content: '<!-- wp:shortcode -->[woocommerce_cart]<!-- /wp:shortcode -->',
			status: 'publish',
		} );
		classicLink = classic.link;
		const block = await requestUtils.createPage( {
			title: `Block cart ${ stamp }`,
			content: BLOCK_CART,
			status: 'publish',
		} );
		blockLink = block.link;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.rest( {
			method: 'POST',
			path: '/wc-admin/options',
			data: { [ COMING_SOON_OPTION ]: comingSoonBefore },
		} );
	} );

	// Adds the two lines as a guest, in a fresh browser context, and returns the context and its page.
	async function addLinesAsGuest( browser: Browser ) {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await page.goto( formLink );
		await page.getByLabel( 'SKU, line 1' ).fill( skus[ 0 ] );
		await page.getByLabel( 'Quantity, line 1' ).fill( '2' );
		await page.getByLabel( 'SKU, line 2' ).fill( skus[ 1 ] );
		await page.getByLabel( 'Quantity, line 2' ).fill( '3' );
		await page.getByRole( 'button', { name: 'Add all to cart' } ).click();
		await expect( page.locator( '.perfqo-summary' ) ).toContainText( '2 lines added' );
		return { context, page };
	}

	test( 'the classic cart shows both lines, and the mini-cart count is 5', async ( { browser } ) => {
		const { context, page } = await addLinesAsGuest( browser );

		// The theme header has a Mini-Cart too; the form page's own block is the one in main.
		await expect( page.locator( 'main .wc-block-mini-cart__badge' ) ).toHaveText( '5' );

		await page.goto( classicLink );
		const rows = page.locator( '.woocommerce-cart-form__cart-item' );
		await expect( rows.filter( { hasText: names[ 0 ] } ).locator( 'input.qty' ) ).toHaveValue( '2' );
		await expect( rows.filter( { hasText: names[ 1 ] } ).locator( 'input.qty' ) ).toHaveValue( '3' );
		await context.close();
	} );

	test( 'the block cart shows both lines with their quantities', async ( { browser } ) => {
		const { context, page } = await addLinesAsGuest( browser );

		await page.goto( blockLink );
		const rows = page.locator( '.wc-block-cart-items__row' );
		await expect( rows.filter( { hasText: names[ 0 ] } ).locator( '.wc-block-components-quantity-selector__input' ) ).toHaveValue( '2' );
		await expect( rows.filter( { hasText: names[ 1 ] } ).locator( '.wc-block-components-quantity-selector__input' ) ).toHaveValue( '3' );
		await context.close();
	} );
} );
