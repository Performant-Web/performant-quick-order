import { test, expect } from '@wordpress/e2e-test-utils-playwright';
import { securityProbe } from '../utils/debug-log';
import { setPluginStatus } from '../utils/main-flow';

// Org pain suite, security (QUALITY §3, SPEC §13): every entry point of ours refuses anonymous users,
// subscribers and requests without a valid nonce, and nothing changes. An empty plugin has none. The
// PR that adds one (a REST route, an admin-ajax or admin-post action) lists it here and adds its
// refusals: anonymous, a subscriber with their own valid nonce, and the administrator with a missing
// or wrong one. tests/e2e/fixtures/security-probe.php lists our hooks and routes, and gives a user's
// own nonce for an action (`nonce_for`).
const REST: string[] = [ '/performant-quick-order/v1/sku', '/performant-quick-order/v1/variations' ];
const AJAX: string[] = [];
const ADMIN_POST: string[] = [];

type Probe = { ajax: string[]; admin_post: string[]; rest: string[]; nonce: string };

test.describe( 'Org pain suite: our entry points', () => {
	test.beforeAll( async ( { requestUtils } ) => {
		await setPluginStatus( requestUtils, 'active' );
		securityProbe( 'on' );
	} );

	test.afterAll( () => securityProbe( 'off' ) );

	test( 'are the ones this spec checks', async ( { page } ) => {
		const response = await page.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe' );
		expect( response.status(), 'the security probe answers' ).toBe( 200 );
		const found = ( await response.json() ) as Probe;
		expect( found.rest, 'REST routes of ours (add them to this spec)' ).toEqual( REST );
		expect( found.ajax, 'admin-ajax actions of ours (add them to this spec)' ).toEqual( AJAX );
		expect( found.admin_post, 'admin-post actions of ours (add them to this spec)' ).toEqual( ADMIN_POST );
	} );

	// GET /sku and GET /variations (SPEC F3, F13) are open to anyone the form is open to, so a subscriber with
	// their own nonce is allowed by design. What they refuse is a request without a valid REST nonce, whoever
	// sends it.
	const GET_ROUTES = {
		sku: '/?rest_route=/performant-quick-order/v1/sku&q=AB',
		variations: '/?rest_route=/performant-quick-order/v1/variations&sku=AB',
	};

	for ( const [ name, url ] of Object.entries( GET_ROUTES ) ) {
		test( `GET /${ name } refuses an anonymous request without a nonce`, async ( { browser } ) => {
			const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
			expect( ( await context.request.get( url ) ).status() ).toBe( 403 );
			await context.close();
		} );

		test( `GET /${ name } refuses the administrator with a missing or wrong nonce`, async ( { page } ) => {
			// With the administrator's cookies but no nonce, WordPress treats the request as anonymous.
			expect( ( await page.request.get( url ) ).status(), 'no nonce' ).toBe( 403 );
			const wrong = await page.request.get( url, { headers: { 'X-WP-Nonce': 'wrongnonce' } } );
			expect( wrong.status(), 'wrong nonce' ).toBe( 403 );
		} );

		test( `GET /${ name } answers the administrator with their own valid nonce`, async ( { page } ) => {
			const probe = await page.request.get( '/wp-admin/admin-ajax.php?action=e2e_security_probe&nonce_for=wp_rest' );
			const { nonce } = ( await probe.json() ) as Probe;
			const response = await page.request.get( url, { headers: { 'X-WP-Nonce': nonce } } );
			expect( response.status() ).toBe( 200 );
		} );
	}
} );
