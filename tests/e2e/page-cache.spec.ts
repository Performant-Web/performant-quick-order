import { test, expect, type Browser, type BrowserContext, type Page } from '@wordpress/e2e-test-utils-playwright';
import { submitLoginForm } from './utils/login';
import { pageCache } from './utils/debug-log';

// SPEC F9 box 2, §6 Must never 10, §12 row F9: behind a page cache, the form page never shows one
// customer's nonce to another. The fixture (tests/e2e/fixtures/page-cache.php) stands in for a cache
// plugin, and it caches logged-in requests too, the worst case.
test.describe( 'Form page behind a page cache', () => {
	const stamp = Date.now();
	const sku = `E2E-CACHE-${ stamp }`;
	const name = `Page cache ${ stamp }`;
	const password = `pw-${ stamp }-Cache!`;
	const logins = [ `e2e-cache-a-${ stamp }`, `e2e-cache-b-${ stamp }` ];
	const customerIds: number[] = [];
	const pageIds: number[] = [];
	let productId = 0;
	let formLink = '';
	let plainLink = '';

	test.beforeAll( async ( { requestUtils } ) => {
		pageCache( 'on' );

		const product = await requestUtils.rest( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name, sku, regular_price: '5', status: 'publish' },
		} );
		productId = product.id;

		for ( const login of logins ) {
			const customer = await requestUtils.rest( {
				method: 'POST',
				path: '/wc/v3/customers',
				data: { email: `${ login }@example.com`, username: login, password },
			} );
			customerIds.push( customer.id );
		}

		const form = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: `Cache form ${ stamp }`, content: '[perfqo_form]', status: 'publish' },
		} );
		const plain = await requestUtils.rest( {
			method: 'POST',
			path: '/wp/v2/pages',
			data: { title: `Cache plain ${ stamp }`, content: 'No form on this page.', status: 'publish' },
		} );
		pageIds.push( form.id, plain.id );
		formLink = form.link;
		plainLink = plain.link;
	} );

	test.afterAll( async ( { requestUtils } ) => {
		pageCache( 'off' );
		for ( const id of pageIds ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ id }`, params: { force: true } } );
		}
		for ( const id of customerIds ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/customers/${ id }`, params: { force: true } } );
		}
		if ( productId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/products/${ productId }`, params: { force: true } } );
		}
	} );

	async function signedInPage( browser: Browser, login: string ): Promise< { context: BrowserContext; page: Page } > {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await submitLoginForm( page, login, password );
		return { context, page };
	}

	test( 'two customers get different nonces, and the form page is never served from the cache', async ( { browser } ) => {
		const a = await signedInPage( browser, logins[ 0 ] );
		const responseA = await a.page.goto( formLink, { waitUntil: 'domcontentloaded' } );
		const nonceA = await a.page.locator( 'input[name="perfqo_nonce"]' ).inputValue();
		expect( responseA?.headers()[ 'x-perfqo-cache' ] ).toBe( 'miss' );

		const b = await signedInPage( browser, logins[ 1 ] );
		const responseB = await b.page.goto( formLink, { waitUntil: 'domcontentloaded' } );
		const nonceB = await b.page.locator( 'input[name="perfqo_nonce"]' ).inputValue();
		expect( responseB?.headers()[ 'x-perfqo-cache' ] ).toBe( 'miss' );
		expect( nonceB ).not.toBe( nonceA );

		// Customer B adds the product through the form, so the page B sees is the one that works.
		await b.page.getByLabel( 'SKU, line 1' ).fill( sku );
		await b.page.getByLabel( 'Quantity, line 1' ).fill( '1' );
		await b.page.getByRole( 'button', { name: 'Add all to cart' } ).click();
		await expect( b.page.locator( '.perfqo-summary' ) ).toContainText( '1 line added' );

		await a.context.close();
		await b.context.close();
	} );

	// SPEC §15 q7, #97: a multipart POST (the "Upload a CSV" field) on the form page behind the same cache.
	// The POST is never cached (the fixture ignores non-GET). The misses below are what we saw, not proof of our
	// marker: WooCommerce also defines DONOTCACHEPAGE for a visitor with a session, so Form\Cacheless is guarded
	// by CachelessTest, not by this test.
	test( 'a logged-in CSV upload on the form page reaches the cart behind the test cache', async ( { browser } ) => {
		const a = await signedInPage( browser, logins[ 0 ] );
		const firstA = await a.page.goto( formLink, { waitUntil: 'domcontentloaded' } );
		expect( firstA?.headers()[ 'x-perfqo-cache' ], 'observed: the first load was a miss' ).toBe( 'miss' );

		await a.page.getByLabel( 'Upload a CSV' ).setInputFiles( {
			name: 'lines.csv',
			mimeType: 'text/csv',
			buffer: Buffer.from( `sku,quantity\n${ sku },2\n` ),
		} );
		await a.page.getByRole( 'button', { name: 'Add all to cart' } ).click();
		await expect( a.page.locator( '.perfqo-summary' ) ).toContainText( '1 line added' );

		// The fixture caches a GET by its URI, so a cart read without a query string can be served another
		// visitor's stored copy. The query string makes the request a miss and reads this customer's cart.
		const cart = await ( await a.page.request.get( '/wp-json/wc/store/v1/cart?cart=1' ) ).json();
		const inCart = cart.items.map( ( item: { name: string; quantity: number } ) => [ item.name, item.quantity ] );
		expect( inCart ).toContainEqual( [ name, 2 ] );

		// Another customer loads the form page after the upload: a miss, with their own nonce.
		const b = await signedInPage( browser, logins[ 1 ] );
		const responseB = await b.page.goto( formLink, { waitUntil: 'domcontentloaded' } );
		expect( responseB?.headers()[ 'x-perfqo-cache' ], 'observed: B\'s load after the upload was a miss' ).toBe( 'miss' );
		const nonceB = await b.page.locator( 'input[name="perfqo_nonce"]' ).inputValue();

		// Customer A's form page again: still a miss, and not the other customer's page.
		const againA = await a.page.goto( formLink, { waitUntil: 'domcontentloaded' } );
		expect( againA?.headers()[ 'x-perfqo-cache' ], 'observed: A\'s second load was a miss' ).toBe( 'miss' );
		const nonceAgain = await a.page.locator( 'input[name="perfqo_nonce"]' ).inputValue();
		expect( nonceAgain ).not.toBe( nonceB );

		await a.context.close();
		await b.context.close();
	} );

	// SPEC F9, #104: a guest with no WooCommerce session and no login. Only Form\Cacheless can keep this
	// page out of the cache here, so this test is the guard for that marker. It must fail with the marker off.
	test( 'a fresh guest with no session gets the form page as a miss, each time, with a nonce', async ( { browser } ) => {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();

		const first = await page.goto( formLink, { waitUntil: 'domcontentloaded' } );
		expect( first?.headers()[ 'x-perfqo-cache' ] ).toBe( 'miss' );

		const second = await page.goto( formLink, { waitUntil: 'domcontentloaded' } );
		expect( second?.headers()[ 'x-perfqo-cache' ] ).toBe( 'miss' );
		await expect( page.locator( 'input[name="perfqo_nonce"]' ) ).toHaveCount( 1 );

		await context.close();
	} );

	test( 'a page without the form is cached, so the cache is really on', async ( { browser } ) => {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		// The HTML is enough, as in order-again.spec.ts: the headers and the body are what the spec reads.
		const first = await page.goto( plainLink, { waitUntil: 'domcontentloaded' } );
		expect( first?.headers()[ 'x-perfqo-cache' ] ).toBe( 'miss' );
		const second = await page.goto( plainLink, { waitUntil: 'domcontentloaded' } );
		expect( second?.headers()[ 'x-perfqo-cache' ] ).toBe( 'hit' );
		await context.close();
	} );
} );
