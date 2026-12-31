import { test, expect, type APIRequestContext, type Browser } from '@wordpress/e2e-test-utils-playwright';
import { submitLoginForm } from './utils/login';
import { perfHarness, perfSamples, testsCli } from './utils/debug-log';

// SPEC §10, #87: the suggestion route and the variation list route on a 50,000-product catalog
// (tests/e2e/fixtures/large-catalog.php), each requested 50 times as a logged-in customer and measured
// server-side by the perf harness (tests/e2e/fixtures/perf-mu-plugin.php). The query counts are the gate;
// the times are recorded against the 50 ms figure, not asserted (QUALITY §5.3, factory DECISIONS row 109),
// and read nightly and at the release gate.
//
// The harness counts every query of a request, WordPress's own included. The baseline is the same route,
// same customer and nonce, with a one-character term: the route answers it before its own query (as
// SkuSearchTest and VariationsTest count), so the measured count minus the baseline is the route's own.
const CATALOG = 'wp-content/plugins/performant-quick-order/tests/e2e/fixtures/large-catalog.php';
const RUNS = 50;
const FASTEST = Math.floor( RUNS / 4 );
const BUDGET_MS = 50; // SPEC §10's figure, reported against, not gated (row 109).

type Route = { name: string; path: string; baseline: string; maxQueries: number; shape: ( body: unknown ) => void };

const ROUTES: Route[] = [
	{
		name: 'suggestion, prefix PERF-4999',
		path: '/?rest_route=/performant-quick-order/v1/sku&q=PERF-4999',
		baseline: '/?rest_route=/performant-quick-order/v1/sku&q=P',
		maxQueries: 1,
		shape: ( body ) => expect( ( body as { sku: string }[] ).map( ( row ) => row.sku ) ).toEqual(
			Array.from( { length: 10 }, ( _, i ) => `PERF-4999${ i }` )
		),
	},
	{
		name: 'suggestion, exact PERF-25000',
		path: '/?rest_route=/performant-quick-order/v1/sku&q=PERF-25000',
		baseline: '/?rest_route=/performant-quick-order/v1/sku&q=P',
		maxQueries: 1,
		shape: ( body ) => expect( body ).toEqual( [ { sku: 'PERF-25000', name: 'Perf product 25000', type: 'simple', image: '', label: 'PERF-25000 — Perf product 25000' } ] ),
	},
	{
		name: 'variation list, PERF-VAR',
		path: '/?rest_route=/performant-quick-order/v1/variations&sku=PERF-VAR',
		baseline: '/?rest_route=/performant-quick-order/v1/variations&sku=P',
		maxQueries: 2,
		shape: ( body ) => {
			const answer = body as { variations: { sku: string }[]; unorderable: number };
			expect( answer.variations ).toHaveLength( 50 );
			expect( answer.unorderable ).toBe( 0 );
		},
	},
];

function median( values: number[] ): number {
	const sorted = [ ...values ].sort( ( a, b ) => a - b );
	const middle = Math.floor( sorted.length / 2 );
	return sorted.length % 2 ? sorted[ middle ] : ( sorted[ middle - 1 ] + sorted[ middle ] ) / 2;
}

/** The mean of the fastest quarter: the closest estimate of a request's cost without runner noise. */
function fastestMean( values: number[] ): number {
	const fastest = [ ...values ].sort( ( a, b ) => a - b ).slice( 0, FASTEST );
	return fastest.reduce( ( sum, value ) => sum + value, 0 ) / fastest.length;
}

/** One warm-up request, then RUNS measured ones; the harness's samples for the path. */
async function measure( client: APIRequestContext, nonce: string, path: string ) {
	const headers = { 'X-WP-Nonce': nonce };
	const warm = await client.get( path, { headers } );
	expect( warm.status(), `${ path } answers the customer` ).toBe( 200 );
	perfSamples();
	for ( let i = 0; i < RUNS; i++ ) {
		await client.get( path, { headers: { ...headers, 'X-Perfqo-Perf': '1' } } );
	}
	const rows = Object.values( perfSamples() ).flat();
	expect( rows, `samples for ${ path }` ).toHaveLength( RUNS );
	return { body: await warm.json(), rows };
}

test.describe( 'Request times on a 50,000-product catalog (SPEC §10)', () => {
	test.describe.configure( { timeout: 900_000 } );

	const stamp = Date.now();
	const login = `e2e-times-${ stamp }`;
	const password = `pw-${ stamp }-Times!`;
	let customerId = 0;
	let seedSeconds = 0;

	test.beforeAll( async ( { requestUtils } ) => {
		const started = Date.now();
		expect( testsCli( `wp eval-file ${ CATALOG }` ).trim(), 'PERF- SKUs seeded' ).toBe( '50051' );
		seedSeconds = ( Date.now() - started ) / 1000;
		const customer = await requestUtils.rest( {
			method: 'POST',
			path: '/wc/v3/customers',
			data: { email: `${ login }@example.com`, username: login, password },
		} );
		customerId = customer.id;
		perfHarness( 'on' );
	} );

	test.afterAll( async ( { requestUtils } ) => {
		perfHarness( 'off' );
		if ( customerId ) {
			await requestUtils.rest( { method: 'DELETE', path: `/wc/v3/customers/${ customerId }`, params: { force: true } } );
		}
		const left = testsCli( `wp eval-file ${ CATALOG } remove` ).trim();
		console.log( `PERF- SKUs left after removal: ${ left }` );
		expect( left, 'no PERF- SKU left' ).toBe( '0' );
	} );

	async function customerSession( browser: Browser ) {
		const context = await browser.newContext( { storageState: { cookies: [], origins: [] } } );
		const page = await context.newPage();
		await submitLoginForm( page, login, password );
		const nonce = ( await ( await page.request.get( '/wp-admin/admin-ajax.php?action=rest-nonce' ) ).text() ).trim();
		expect( nonce, 'a REST nonce for the customer' ).toMatch( /^[0-9a-f]{10}$/ );
		return { context, client: page.request, nonce };
	}

	test( 'suggestion and variation list: queries within budget, times recorded', async ( { browser }, testInfo ) => {
		const { context, client, nonce } = await customerSession( browser );
		const figures = [];
		for ( const route of ROUTES ) {
			const baseline = await measure( client, nonce, route.baseline );
			const measured = await measure( client, nonce, route.path );
			route.shape( measured.body );
			const ms = measured.rows.map( ( row ) => row.total_ms );
			const baseQueries = median( baseline.rows.map( ( row ) => row.queries ) );
			const queries = median( measured.rows.map( ( row ) => row.queries ) );
			figures.push( {
				route,
				own: queries - baseQueries,
				line: `${ route.name }: queries ${ queries } (baseline ${ baseQueries }, own ${ queries - baseQueries }, budget ${ route.maxQueries }); median ${ median( ms ).toFixed( 2 ) } ms; fastest ${ FASTEST } mean ${ fastestMean( ms ).toFixed( 2 ) } ms (budget ${ BUDGET_MS }, not gated)`,
			} );
		}
		await context.close();

		const report = [
			`50,000-product catalog seeded in ${ seedSeconds.toFixed( 1 ) } s; ${ RUNS } requests per route, logged-in customer:`,
			...figures.map( ( figure ) => `  ${ figure.line }` ),
		].join( '\n' );
		console.log( report );
		await testInfo.attach( 'request-times.txt', { body: report, contentType: 'text/plain' } );

		const failures = figures
			.filter( ( figure ) => figure.own > figure.route.maxQueries || figure.own < 1 )
			.map( ( figure ) => `${ figure.route.name }: ${ figure.own } queries of its own (budget ${ figure.route.maxQueries })` );
		expect( failures, `queries per request within SPEC §10\n${ report }\n` ).toEqual( [] );
	} );
} );
