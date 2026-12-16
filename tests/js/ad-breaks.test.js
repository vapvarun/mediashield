/**
 * Behaviour tests for assets/js/ad-breaks.js (Basecamp 10235688440): the
 * ad-break timeline shows the ad's own progress while an ad plays.
 *
 * @jest-environment jsdom
 */
const fs = require( 'fs' );
const path = require( 'path' );

// MS_ADS_JS points the suite at another copy (the old code, to see it fail).
const SCRIPT = fs.readFileSync( process.env.MS_ADS_JS || path.join( __dirname, '../../assets/js/ad-breaks.js' ), 'utf8' );

const flush = () => new Promise( ( r ) => jest.requireActual( 'timers' ).setImmediate( r ) );

beforeAll( () => {
	Object.defineProperty( window.HTMLMediaElement.prototype, 'currentTime', {
		configurable: true,
		get() { return this._t || 0; },
		set( v ) { this._t = v; },
	} );
	Object.defineProperty( window.HTMLMediaElement.prototype, 'duration', {
		configurable: true,
		get() { return this._d === undefined ? NaN : this._d; },
	} );
	window.HTMLMediaElement.prototype.play = function () {
		return Promise.resolve();
	};
	window.HTMLMediaElement.prototype.pause = function () {};
	// eslint-disable-next-line no-eval
	window.eval( SCRIPT );
} );

beforeEach( () => jest.useFakeTimers() );
afterEach( () => {
	jest.clearAllTimers();
	jest.useRealTimers();
} );

function lesson( breaks, ads ) {
	document.body.innerHTML = `<div><div class="ms-protected-player" data-ad-breaks='${ JSON.stringify( breaks ) }'>
		<div class="ms-player-target" data-duration="600"></div></div></div>`;
	window.mediashieldConfig = { messages: {} };
	window.mediashieldAds = ads;
	const el = document.querySelector( '.ms-protected-player' );
	const adapter = {
		_video: {},
		pos: 300,
		getPosition() { return this.pos; },
		getDuration() { return 600; },
		pause: jest.fn(),
		play: jest.fn(),
		seekTo: jest.fn(),
		onEnded() {},
	};
	window.dispatchEvent( new CustomEvent( 'mediashield:player-ready', { detail: { el, adapter } } ) );
	return { el, adapter };
}

const bar = () => document.querySelector( '.ms-ad-timeline__progress' ).style.width;

test( 'during a video ad the bar follows the ad, then the lesson again', async () => {
	lesson( [ { type: 'pre', adId: 0, label: 'Sponsor', html: '<video src="ad.mp4"></video>' } ] );
	await flush();
	const ad = document.querySelector( '.ms-ad-overlay video' );
	ad._d = 20;
	ad.currentTime = 5;
	ad.dispatchEvent( new Event( 'timeupdate' ) );

	expect( bar() ).toBe( '25%' );
	expect( document.querySelector( '.ms-ad-timeline' ).classList.contains( 'is-ad' ) ).toBe( true );
	expect( document.querySelector( '.ms-ad-timeline__caption' ).textContent ).toBe( 'Ad' );

	ad.currentTime = 15;
	jest.advanceTimersByTime( 1000 );
	expect( bar() ).toBe( '75%' );

	ad.dispatchEvent( new Event( 'ended' ) );
	expect( bar() ).toBe( '50%' ); // The lesson at 300 of 600 s.
	expect( document.querySelector( '.ms-ad-timeline' ).classList.contains( 'is-ad' ) ).toBe( false );
	expect( document.querySelector( '.ms-ad-timeline__caption' ).textContent ).toBe( 'Ad breaks' );
} );

test( 'an image ad counts its display time on the bar', async () => {
	lesson( [ { type: 'pre', adId: 0, html: '<img src="ad.png" alt="">' } ] );
	await flush();
	jest.advanceTimersByTime( 3000 );

	expect( parseFloat( bar() ) ).toBeCloseTo( 25, 0 ); // 3 of the fixed 12 s.
} );

// WB Ad Manager 3.2.0 refuses wbam_claim_video_impression (403) without the
// ad's view key, so the break plays uncounted and unbilled.
function claimBody( k, answer = { success: true, data: { granted: true } } ) {
	window.fetch = jest.fn( () => Promise.resolve( {} ) );
	window.mediashieldRequest = {
		readJSON: () => Promise.resolve( answer ),
	};
	const ads = {
		ajaxUrl: '/wp-admin/admin-ajax.php',
		claimAction: 'wbam_claim_video_impression',
		nonce: 'n',
		placement: 'mediashield_video',
	};
	const brk = { type: 'pre', adId: 42, html: '<video src="ad.mp4"></video>' };
	if ( k !== undefined ) {
		brk.k = k;
	}
	lesson( [ brk ], ads );
	const claim = window.fetch.mock.calls.find(
		( c ) => c[ 1 ].body.get( 'action' ) === 'wbam_claim_video_impression'
	);
	return claim[ 1 ].body;
}

const trackCalls = () =>
	window.fetch.mock.calls.filter(
		( c ) => c[ 1 ].body.get( 'action' ) === 'wbam_track_event'
	);

// 3.2.0 removed wbam_track_event, and a refused claim must not be counted.
test( 'a refused claim for a keyed break plays without the old track call', async () => {
	claimBody( 'abc123', { success: false, data: { reason: 'invalid_ad' } } );
	await flush();
	expect( trackCalls() ).toHaveLength( 0 );
	expect( document.querySelector( '.ms-ad-overlay' ) ).not.toBeNull();
} );

// Before 3.2.0 (3.0.x / 3.1.x) wbam_track_event still counts the fallback.
test( 'a failed claim for a keyless break still reports through wbam_track_event', async () => {
	claimBody( '', { success: false } );
	await flush();
	expect( trackCalls() ).toHaveLength( 1 );
} );

test( "the claim sends the break's view key as k", () => {
	const body = claimBody( 'abc123' );
	expect( body.get( 'ad_id' ) ).toBe( '42' );
	expect( body.get( 'k' ) ).toBe( 'abc123' );
} );

test( 'a break without a key (WB Ad Manager before 3.2.0) sends no k', () => {
	expect( claimBody( '' ).has( 'k' ) ).toBe( false );
	expect( claimBody().has( 'k' ) ).toBe( false );
} );

// WB Ad Manager 3.2.0 no longer handles wbam_track_event: a keyed break's
// click goes to its counting endpoint with the key and a break token.
async function clickAd( k ) {
	claimBody( k );
	await flush();
	window.fetch.mockClear();
	document.querySelector( '.ms-ad-overlay__body' ).click();
	return window.fetch.mock.calls.map( ( c ) => c[ 1 ].body );
}

test( 'a click on a keyed break is counted through wbam_viewed with k', async () => {
	const [ body, ...rest ] = await clickAd( 'abc123' );
	expect( rest ).toHaveLength( 0 );
	expect( body.get( 'action' ) ).toBe( 'wbam_viewed' );
	expect( body.get( 'pv' ) ).toMatch( /^[A-Za-z0-9_-]{8,64}$/ );
	expect( JSON.parse( body.get( 'events' ) ) ).toEqual( [
		{ ad: 42, placement: 'mediashield_video', k: 'abc123', type: 'click' },
	] );
} );

test( 'a click on a keyless break (WB Ad Manager before 3.2.0) keeps wbam_track_event', async () => {
	const [ body, ...rest ] = await clickAd( '' );
	expect( rest ).toHaveLength( 0 );
	expect( body.get( 'action' ) ).toBe( 'wbam_track_event' );
	expect( body.get( 'event_type' ) ).toBe( 'click' );
	expect( body.has( 'k' ) ).toBe( false );
} );
