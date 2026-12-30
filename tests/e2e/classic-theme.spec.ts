import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { testsCli, wpCli } from './utils/debug-log';

// SPEC F1 box 3: the form and the block render under a classic theme, as well as the block theme
// every other spec uses. The fixture theme is copied in for this spec only and removed afterwards.
const FIXTURE = 'plugins/performant-quick-order/tests/e2e/fixtures/classic-theme';
const THEME = 'perfqo-classic';

test.describe( 'Quick Order under a classic theme', () => {
	const stamp = Date.now();
	const sku = `E2E-CLASSIC-${ stamp }`;
	const name = `Quick order classic ${ stamp }`;
	let previousTheme = '';
	let formLink = '';
	let blockLink = '';

	test.beforeAll( async ( { requestUtils } ) => {
		previousTheme = wpCli( 'option get stylesheet' ).trim();
		testsCli( `rm -rf wp-content/themes/${ THEME } && cp -r wp-content/${ FIXTURE } wp-content/themes/${ THEME } && wp theme activate ${ THEME }` );

		await requestUtils.rest( {
			method: 'POST',
			path: '/wc/v3/products',
			data: { name, sku, regular_price: '5', status: 'publish' },
		} );
		formLink = ( await requestUtils.createPage( {
			title: `Quick order classic form ${ stamp }`,
			content: '<!-- wp:shortcode -->[perfqo_form]<!-- /wp:shortcode -->',
			status: 'publish',
		} ) ).link;
		blockLink = ( await requestUtils.createPage( {
			title: `Quick order classic block ${ stamp }`,
			content: '<!-- wp:performant/quick-order /-->',
			status: 'publish',
		} ) ).link;
	} );

	test.afterAll( () => {
		// Activating a theme makes WordPress save `theme_mods_<slug>`; with our prefix in the slug it would
		// trip the lifecycle spec's leftover scan (QUALITY §3.1), so it goes too.
		testsCli( `wp theme activate ${ previousTheme } && rm -rf wp-content/themes/${ THEME } && wp option delete theme_mods_${ THEME }` );
		expect( wpCli( 'option get stylesheet' ).trim() ).toBe( previousTheme );
	} );

	test( 'the shortcode renders the form, and a guest adds a line from it', async ( { browser } ) => {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const guest = await context.newPage();
		await guest.goto( formLink );

		await expect( guest.locator( '#perfqo-classic-fixture' ) ).toBeVisible();
		await expect( guest.getByLabel( /^SKU, line \d+$/ ) ).toHaveCount( 5 );
		await expect( guest.getByLabel( 'Or paste a list' ) ).toBeVisible();
		await expect( guest.getByLabel( 'Upload a CSV' ) ).toBeVisible();
		await expect( guest.getByRole( 'button', { name: 'Add all to cart' } ) ).toBeVisible();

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

	test( 'the block renders the form on a page under the classic theme', async ( { browser } ) => {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const guest = await context.newPage();
		await guest.goto( blockLink );

		await expect( guest.locator( '#perfqo-classic-fixture' ) ).toBeVisible();
		await expect( guest.getByLabel( /^SKU, line \d+$/ ) ).toHaveCount( 5 );
		await expect( guest.getByLabel( 'Upload a CSV' ) ).toBeVisible();
		await expect( guest.getByRole( 'button', { name: 'Add all to cart' } ) ).toBeVisible();
		await context.close();
	} );
} );
