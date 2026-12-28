import { test, expect, type APIRequestContext, type APIResponse } from '@wordpress/e2e-test-utils-playwright';
import { submitLoginForm } from './utils/login';
import { perfHarness, perfSamples, testsCli } from './utils/debug-log';

// SPEC §10, #88: a 100-line "Add all to cart" and a 100-line "Order again", each sent RUNS times as a
// logged-in customer and measured server-side by the perf harness (tests/e2e/fixtures/perf-mu-plugin.php).
// The query counts are the gate; the times are recorded against the 2-second figure, not asserted
// (QUALITY §5.3, factory DECISIONS row 109), and read nightly and at the release gate.
//
// The harness counts every query of a request, WordPress's own included. The baseline is a POST to the
// same page that adds the same 100 products with WooCommerce's own add_to_cart() and nothing else
// (tests/e2e/fixtures/wc-adds-baseline.php), so measured minus baseline is what our 100 lines cost beyond
// WooCommerce's own: at most 3 per line (SPEC §10), the idea of LineBudgetTest.
const RUNS = 5;
const LINES = 100;
const PER_LINE = 3;
const BUDGET_MS = 2000; // SPEC §10's figure, reported against, not gated (row 109).
const COMING_SOON_OPTION = 'woocommerce_coming_soon';
const BASELINE = 'wp-content/plugins/performant-quick-order/tests/e2e/fixtures/wc-adds-baseline.php';
const BASELINE_MU = 'wp-content/mu-plugins/perfqo-wc-adds-baseline.php';
const SKUS = Array.from( { length: LINES }, ( _, i ) => `LIST-${ String( i + 1 ).padStart( 3, '0' ) }` );

// WP-CLI scripts built from constants only. The SKU match is "LIST-" followed by three digits.
const LIST_IDS = `global $wpdb; $ids = $wpdb->get_col( "SELECT post_id FROM {$wpdb->postmeta} WHERE meta_key = \\"_sku\\" AND meta_value REGEXP \\"^LIST-[0-9]{3}$\\"" );`;
const REMOVE_PRODUCTS = `wp eval '${ LIST_IDS } foreach ( $ids as $id ) { wp_delete_post( (int) $id, true ); } ${ LIST_IDS } echo count( $ids );'`;
const CREATE_PRODUCTS = `wp eval '$ids = array(); for ( $i = 1; $i <= ${ LINES }; $i++ ) { $sku = sprintf( "LIST-%03d", $i ); $p = new WC_Product_Simple(); $p->set_name( "List product " . $sku ); $p->set_sku( $sku ); $p->set_regular_price( "1" ); $p->set_stock_status( "instock" ); $p->set_status( "publish" ); $ids[] = $p->save(); } echo wp_json_encode( $ids );'`;

type Sample = { queries: number; total_ms: number };

function median( values: number[] ): number {
	const sorted = [ ...values ].sort( ( a, b ) => a - b );
	const middle = Math.floor( sorted.length / 2 );
	return sorted.length % 2 ? sorted[ middle ] : ( sorted[ middle - 1 ] + sorted[ middle ] ) / 2;
}

/** The value of a hidden field in a page's HTML. */
function field( html: string, name: string ): string {
	const match = html.match( new RegExp( `name="${ name }" value="([^"]+)"` ) );
	expect( match, `${ name } on the page` ).not.toBeNull();
	return ( match as RegExpMatchArray )[ 1 ];
}

async function emptyCart( client: APIRequestContext ): Promise< void > {
	const cart = await client.get( '/wp-json/wc/store/v1/cart' );
	const nonce = cart.headers().nonce ?? '';
	const emptied = await client.delete( '/wp-json/wc/store/v1/cart/items', { headers: { Nonce: nonce } } );
	expect( emptied.ok(), 'the cart is emptied between runs' ).toBe( true );
}

async function cartLines( client: APIRequestContext ): Promise< number > {
	return ( await ( await client.get( '/wp-json/wc/store/v1/cart' ) ).json() ).items.length;
}

/**
 * RUNS measured POSTs, the cart emptied before each (unmeasured). Each must leave 100 lines in the
 * cart, and `expectText` (when given) in the page it returns.
 */
async function measure( client: APIRequestContext, send: ( headers: Record< string, string > ) => Promise< APIResponse >, expectText: string | null ): Promise< Sample[] > {
	const samples: Sample[] = [];
	for ( let i = 0; i < RUNS; i++ ) {
		await emptyCart( client );
		perfSamples();
		const response = await send( { 'X-Perfqo-Perf': '1' } );
		expect( response.status(), 'the POST answers' ).toBe( 200 );
		if ( null !== expectText ) {
			const summary = ( await response.text() ).match( /class="perfqo-summary"[^>]*>([^<]*)/ );
			expect( summary?.[ 1 ] ?? '(no summary)', `the summary says "${ expectText }"` ).toContain( expectText );
		}
		const rows = Object.values( perfSamples() ).flat();
		expect( rows, 'one sample per POST' ).toHaveLength( 1 );
		samples.push( rows[ 0 ] );
		expect( await cartLines( client ), 'the cart holds every line' ).toBe( LINES );
	}
	return samples;
}

test.describe( '100-line list and Order again times (SPEC §10)', () => {
	test.describe.configure( { timeout: 600_000 } );

	const stamp = Date.now();
	const login = `e2e-list-${ stamp }`;
	const password = `pw-${ stamp }-List!`;
	let productIds: number[] = [];
	let customerId = 0;
	let orderId = 0;
	let pageId = 0;
	let pageLink = '';
	let comingSoonBefore = 'yes';

	test.beforeAll( async ( { requestUtils } ) => {
		const current = await requestUtils.rest( { method: 'GET', path: `/wc-admin/options?options=${ COMING_SOON_OPTION }` } );
		comingSoonBefore = current[ COMING_SOON_OPTION ];
		await requestUtils.rest( { method: 'POST', path: '/wc-admin/options', data: { [ COMING_SOON_OPTION ]: 'no' } } );

		testsCli( REMOVE_PRODUCTS );
		productIds = JSON.parse( testsCli( CREATE_PRODUCTS ).trim() );
		expect( productIds, `${ LINES } LIST- products` ).toHaveLength( LINES );

		const customer = await requestUtils.rest( {
			method: 'POST',
			path: '/wc/v3/customers',
			data: { email: `${ login }@example.com`, username: login, password },
		} );
		customerId = customer.id;
		const order = await requestUtils.rest( {
			method: 'POST',
			path: '/wc/v3/orders',
			data: {
				customer_id: customerId,
				status: 'completed',
				line_items: productIds.map( ( id ) => ( { product_id: id, quantity: 1 } ) ),
			},
		} );
		orderId = order.id;
		const created = await requestUtils.createPage( {
			title: `List times ${ stamp }`,
			content: '<!-- wp:shortcode -->[perfqo_form]<!-- /wp:shortcode -->',
			status: 'publish',
		} );
		pageId = created.id;
		pageLink = created.link;

		testsCli( `mkdir -p wp-content/mu-plugins && cp ${ BASELINE } ${ BASELINE_MU }` );
		perfHarness( 'on' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		perfHarness( 'off' );
		testsCli( `rm -f ${ BASELINE_MU }` );
		if ( orderId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/orders/${ orderId }`, params: { force: true } } );
		}
		if ( customerId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/customers/${ customerId }`, params: { force: true } } );
		}
		if ( pageId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wp/v2/pages/${ pageId }`, params: { force: true } } );
		}
		await requestUtils.rest( { method: 'POST', path: '/wc-admin/options', data: { [ COMING_SOON_OPTION ]: comingSoonBefore } } );

		const productsLeft = testsCli( REMOVE_PRODUCTS ).trim();
		const orderLeft = orderId ? testsCli( `wp eval 'echo wc_get_order( ${ orderId } ) ? 1 : 0;'` ).trim() : '0';
		console.log( `LIST- products left: ${ productsLeft }; test orders left: ${ orderLeft }` );
		expect( productsLeft, 'no LIST- product left' ).toBe( '0' );
		expect( orderLeft, 'no test order left' ).toBe( '0' );
	} );

	test( 'Add all to cart and Order again with 100 lines: queries within budget, times recorded', async ( { browser }, testInfo ) => {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await submitLoginForm( page, login, password );
		const client = page.request;

		const formNonce = field( await ( await client.get( pageLink ) ).text(), 'perfqo_nonce' );
		const orderUrl = `/my-account/view-order/${ orderId }/`;
		const orderNonce = field( await ( await client.get( orderUrl ) ).text(), 'perfqo_reorder_nonce' );
		const baselineIds = productIds.join( ',' );
		const paste = SKUS.map( ( sku ) => `${ sku }, 1` ).join( '\n' );

		const kinds = [
			{
				name: 'Add all to cart, 100 pasted lines',
				ours: ( headers: Record< string, string > ) => client.post( pageLink, { headers, form: { perfqo_nonce: formNonce, perfqo_add: '1', perfqo_paste: paste } } ),
				baseline: ( headers: Record< string, string > ) => client.post( pageLink, { headers, form: { perfqo_baseline: baselineIds } } ),
			},
			{
				name: 'Order again, 100-line order',
				ours: ( headers: Record< string, string > ) => client.post( orderUrl, { headers, form: { perfqo_reorder: String( orderId ), perfqo_reorder_nonce: orderNonce } } ),
				baseline: ( headers: Record< string, string > ) => client.post( orderUrl, { headers, form: { perfqo_baseline: baselineIds } } ),
			},
		];

		const figures = [];
		for ( const kind of kinds ) {
			const ours = await measure( client, kind.ours, `${ LINES } lines added` );
			const baseline = await measure( client, kind.baseline, null );
			const baseQueries = median( baseline.map( ( row ) => row.queries ) );
			const queries = median( ours.map( ( row ) => row.queries ) );
			const ms = ours.map( ( row ) => row.total_ms );
			const baseMs = baseline.map( ( row ) => row.total_ms );
			figures.push( {
				name: kind.name,
				beyond: queries - baseQueries,
				line: `${ kind.name }: queries ${ queries } (WooCommerce's own 100 adds ${ baseQueries }, ours beyond ${ queries - baseQueries }, budget ${ PER_LINE * LINES }); median ${ median( ms ).toFixed( 1 ) } ms, slowest ${ Math.max( ...ms ).toFixed( 1 ) } ms (budget ${ BUDGET_MS }, not gated); baseline median ${ median( baseMs ).toFixed( 1 ) } ms`,
			} );
		}
		await emptyCart( client );
		await context.close();

		const report = [
			`${ RUNS } measured POSTs per request, logged-in customer, ${ LINES } lines each:`,
			...figures.map( ( figure ) => `  ${ figure.line }` ),
		].join( '\n' );
		console.log( report );
		await testInfo.attach( 'list-times.txt', { body: report, contentType: 'text/plain' } );

		const failures = figures
			.filter( ( figure ) => figure.beyond > PER_LINE * LINES )
			.map( ( figure ) => `${ figure.name }: ${ figure.beyond } queries beyond WooCommerce's own (budget ${ PER_LINE * LINES })` );
		expect( failures, `queries per request within SPEC §10\n${ report }\n` ).toEqual( [] );
	} );
} );
