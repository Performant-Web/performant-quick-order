import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { submitLoginForm } from './utils/login';

// SPEC F12: a customer orders a past order again from My Account → Orders. WooCommerce's
// "Coming soon" mode hides store pages, My Account included, so it is off for this run.
const COMING_SOON_OPTION = 'woocommerce_coming_soon';

test.describe( 'Order again in My Account', () => {
	const stamp = Date.now();
	const skus = [ `E2E-RO-A-${ stamp }`, `E2E-RO-B-${ stamp }` ];
	const names = [ `Reorder A ${ stamp }`, `Reorder B ${ stamp }` ];
	const login = `e2e-reorder-${ stamp }`;
	const password = `pw-${ stamp }-Reorder!`;
	let customerId = 0;
	let comingSoonBefore = 'yes';

	test.beforeAll( async ( { requestUtils } ) => {
		const current = await requestUtils.rest( {
			method: 'GET',
			path: `/wc-admin/options?options=${ COMING_SOON_OPTION }`,
		} );
		comingSoonBefore = current[ COMING_SOON_OPTION ];
		await requestUtils.rest( { method: 'POST', path: '/wc-admin/options', data: { [ COMING_SOON_OPTION ]: 'no' } } );

		const ids: number[] = [];
		for ( const [ i, sku ] of skus.entries() ) {
			const product = await requestUtils.rest( {
				method: 'POST',
				path: '/wc/v3/products',
				data: { name: names[ i ], sku, regular_price: '5', status: 'publish' },
			} );
			ids.push( product.id );
		}
		const customer = await requestUtils.rest( {
			method: 'POST',
			path: '/wc/v3/customers',
			data: { email: `${ login }@example.com`, username: login, password },
		} );
		customerId = customer.id;
		await requestUtils.rest( {
			method: 'POST',
			path: '/wc/v3/orders',
			data: {
				customer_id: customerId,
				status: 'completed',
				line_items: [
					{ product_id: ids[ 0 ], quantity: 3 },
					{ product_id: ids[ 1 ], quantity: 2 },
				],
			},
		} );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		await requestUtils.rest( {
			method: 'POST',
			path: '/wc-admin/options',
			data: { [ COMING_SOON_OPTION ]: comingSoonBefore },
		} );
	} );

	test( 'the list leads to the order, whose button adds every line', async ( { browser } ) => {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await submitLoginForm( page, login, password );

		// The HTML is enough; the first My Account load after a cold cache can be slow to finish.
		await page.goto( '/my-account/orders/', { waitUntil: 'domcontentloaded' } );
		await page.getByRole( 'link', { name: 'Order again' } ).first().click();
		await expect( page ).toHaveURL( /view-order\/\d+\/?#perfqo-reorder$/ );

		// Ours replaces WooCommerce's own, so there is exactly one button.
		const button = page.getByRole( 'button', { name: 'Order again' } );
		await expect( button ).toHaveCount( 1 );
		await button.click();

		const summary = page.locator( '.perfqo-summary' );
		await expect( summary ).toContainText( '2 lines added' );
		await expect( summary.getByRole( 'link', { name: 'View cart' } ) ).toBeVisible();

		const cart = await ( await page.request.get( '/wp-json/wc/store/v1/cart' ) ).json();
		const inCart = cart.items.map( ( item: { name: string; quantity: number } ) => [ item.name, item.quantity ] );
		expect( inCart ).toEqual( expect.arrayContaining( [ [ names[ 0 ], 3 ], [ names[ 1 ], 2 ] ] ) );
		expect( inCart ).toHaveLength( 2 );
		await context.close();
	} );
} );
