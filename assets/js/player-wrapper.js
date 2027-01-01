/**
 * MediaShield Player Wrapper — Platform Adapter System
 *
 * Creates platform-specific players via official APIs (YouTube IFrame API,
 * Vimeo Player SDK, Wistia E-v1, Shaka Player). No more raw iframes.
 *
 * Each adapter implements: getPosition(), getDuration(), isPlaying(),
 * seekTo(), onReady(), onEnded(). Stored on el._msAdapter for tracker/watermark.
 *
 * @package MediaShield
 */
(function () {
	'use strict';

	var config = window.mediashieldConfig || {};

	// A signed embed page (EmbedPage.php) has no login cookie: its token names the
	// viewer, so session/start carries it the way /stream does.
	function withEmbedToken( url ) {
		return config.embedToken ? url + ( url.indexOf( '?' ) > -1 ? '&' : '?' ) + 'ms_token=' + encodeURIComponent( config.embedToken ) : url;
	}

	// Viewer-facing text, translated in PHP (Settings::frontend_config()).
	// The fallback covers a page cached before a key existed.
	function t( key, fallback ) {
		return ( config.messages && config.messages[ key ] ) || fallback;
	}
	var sdkLoading = {};

	// ─── SDK Loader ──────────────────────────────────────────────

	function loadSDK( url, globalCheck ) {
		if ( sdkLoading[ url ] ) return sdkLoading[ url ];
		if ( globalCheck && globalCheck() ) return Promise.resolve();

		sdkLoading[ url ] = new Promise( function ( resolve, reject ) {
			var s = document.createElement( 'script' );
			s.src = url;
			s.async = true;
			s.onload = function () { resolve(); };
			s.onerror = function () { reject( new Error( 'Failed to load: ' + url ) ); };
			document.head.appendChild( s );
		} );
		return sdkLoading[ url ];
	}

	// ─── YouTube Adapter ─────────────────────────────────────────

	var YouTubeAdapter = {
		create: function ( target, videoId, options ) {
			options = options || {};
			var adapter = {
				_player: null, _position: 0, _duration: 0, _playing: false,
				_readyCb: null, _endedCb: null, _pollId: null,
				getPosition: function () { return adapter._position; },
				getDuration: function () { return adapter._duration; },
				isPlaying: function () { return adapter._playing; },
				seekTo: function ( s ) { if ( adapter._player ) adapter._player.seekTo( s, true ); },
				play: function () { if ( adapter._player ) adapter._player.playVideo(); },
				pause: function () { if ( adapter._player ) adapter._player.pauseVideo(); },
				onReady: function ( cb ) { adapter._readyCb = cb; },
				onEnded: function ( cb ) { adapter._endedCb = cb; },
				destroy: function () {
					if ( adapter._pollId ) clearInterval( adapter._pollId );
					if ( adapter._player ) adapter._player.destroy();
				},
			};

			// The YouTube API swaps the target for its iframe; keep the player.
			var playerEl = target.closest( '.ms-protected-player' );

			function initPlayer() {
				// No annotations, related videos from the same channel only, no
				// platform fullscreen (MediaShield's keeps the watermark).
				var pv = { modestbranding: 1, rel: 0, fs: 0, iv_load_policy: 3, playsinline: 1 };
				if ( options.autoplay === true ) pv.autoplay = 1;
				if ( options.loop === true ) { pv.loop = 1; pv.playlist = videoId; }
				if ( options.muted === true ) pv.mute = 1;
				if ( options.controls === false ) pv.controls = 0;
				adapter._player = new YT.Player( target, {
					// The privacy-enhanced domain: no YouTube cookies until play.
					host: 'https://www.youtube-nocookie.com',
					videoId: videoId,
					playerVars: pv,
					events: {
						onReady: function () {
							adapter._duration = adapter._player.getDuration() || 0;
							adapter._pollId = setInterval( function () {
								if ( adapter._player && adapter._player.getCurrentTime ) {
									adapter._position = adapter._player.getCurrentTime();
									adapter._duration = adapter._player.getDuration() || adapter._duration;
								}
							}, 500 );
							if ( adapter._readyCb ) adapter._readyCb();
						},
						// 100: removed or private; 101 / 150: the owner
						// turned embedding off. Either way it will not play here.
						onError: function ( e ) {
							if ( playerEl && [ 100, 101, 150 ].indexOf( e.data ) > -1 ) {
								showUnavailable( playerEl, 100 === e.data ? 'removed' : 'not_embeddable', 'YouTube' );
							}
						},
						onStateChange: function ( e ) {
							// Only a real play or stop changes it: BUFFERING (every
							// seek and stall) and CUED leave it as it was, so a
							// stall is not reported as a pause (Free review #6).
							if ( e.data === YT.PlayerState.PLAYING ) {
								adapter._playing = true;
							} else if ( e.data === YT.PlayerState.PAUSED || e.data === YT.PlayerState.ENDED ) {
								adapter._playing = false;
							}
							if ( e.data === YT.PlayerState.ENDED && adapter._endedCb ) {
								adapter._endedCb();
							}
						},
					},
				} );
			}

			// YouTube IFrame API loads asynchronously with a global callback.
			if ( window.YT && window.YT.Player ) {
				initPlayer();
			} else {
				window.onYouTubeIframeAPIReady = ( function ( prev ) {
					return function () {
						if ( prev ) prev();
						initPlayer();
					};
				} )( window.onYouTubeIframeAPIReady );
				loadSDK( 'https://www.youtube.com/iframe_api', function () { return window.YT && window.YT.Player; } );
			}

			return adapter;
		},
	};

	// ─── Vimeo Adapter ───────────────────────────────────────────

	var VimeoAdapter = {
		create: function ( target, videoId, options ) {
			options = options || {};
			var adapter = {
				_player: null, _position: 0, _duration: 0, _playing: false,
				_readyCb: null, _endedCb: null,
				getPosition: function () { return adapter._position; },
				getDuration: function () { return adapter._duration; },
				isPlaying: function () { return adapter._playing; },
				seekTo: function ( s ) { if ( adapter._player ) adapter._player.setCurrentTime( s ); },
				play: function () { if ( adapter._player ) adapter._player.play(); },
				pause: function () { if ( adapter._player ) adapter._player.pause(); },
				onReady: function ( cb ) { adapter._readyCb = cb; },
				onEnded: function ( cb ) { adapter._endedCb = cb; },
				destroy: function () { if ( adapter._player ) adapter._player.destroy(); },
			};

			loadSDK( 'https://player.vimeo.com/api/player.js', function () { return window.Vimeo; } )
				.then( function () {
					// Our own iframe, so it never has the fullscreen or
					// picture-in-picture permission: Vimeo then draws no
					// fullscreen button next to MediaShield's (UX test MSUX-15,
					// the SDK's own frame got them before it could be changed),
					// and no title, byline, portrait or badge links out.
					var params = { title: 0, byline: 0, portrait: 0, badge: 0, dnt: 1, pip: 0, vimeo_logo: 0 };
					if ( options.autoplay === true ) params.autoplay = 1;
					if ( options.loop === true ) params.loop = 1;
					if ( options.muted === true ) params.muted = 1;
					if ( options.controls === false ) params.controls = 0;
					var frame = document.createElement( 'iframe' );
					frame.src = 'https://player.vimeo.com/video/' + encodeURIComponent( videoId ) + '?' + Object.keys( params ).map( function ( k ) { return k + '=' + params[ k ]; } ).join( '&' );
					frame.setAttribute( 'allow', 'autoplay; encrypted-media' );
					frame.setAttribute( 'title', 'Vimeo' );
					frame.style.cssText = 'position:absolute;inset:0;width:100%;height:100%;border:0;';
					target.appendChild( frame );
					adapter._player = new Vimeo.Player( frame );

					adapter._player.on( 'timeupdate', function ( data ) {
						adapter._position = data.seconds;
						adapter._duration = data.duration;
					} );
					adapter._player.on( 'play', function () { adapter._playing = true; } );
					adapter._player.on( 'pause', function () { adapter._playing = false; } );
					adapter._player.on( 'ended', function () {
						adapter._playing = false;
						if ( adapter._endedCb ) adapter._endedCb();
					} );
					adapter._player.ready().then( function () {
						adapter._player.getDuration().then( function ( d ) {
							adapter._duration = d;
						} );
						if ( adapter._readyCb ) adapter._readyCb();
					} ).catch( function () {
						// Vimeo refuses a removed or private video here.
						var vimeoEl = target.closest( '.ms-protected-player' );
						if ( vimeoEl ) showUnavailable( vimeoEl, 'private', 'Vimeo' );
					} );
				} )
				.catch( function ( err ) {
					// SDK load failed (ad-blocker, CSP, offline CDN). Fall back to a
					// raw <iframe> so the video still plays — adapter._player stays
					// null so heartbeat/milestone tracking is silently disabled, but
					// every adapter method is null-guarded so nothing throws.
					if ( target && ! target.querySelector( 'iframe' ) ) {
						var iframe = document.createElement( 'iframe' );
						iframe.src = 'https://player.vimeo.com/video/' + encodeURIComponent( videoId );
						iframe.style.width = '100%';
						iframe.style.aspectRatio = '16/9';
						iframe.style.border = '0';
						iframe.setAttribute( 'allow', 'autoplay; picture-in-picture' );
						target.appendChild( iframe );
					}
					if ( typeof console !== 'undefined' && console.warn ) {
						console.warn( 'MediaShield: Vimeo Player SDK failed to load. Falling back to raw iframe, watch tracking is disabled.', err );
					}
					if ( adapter._readyCb ) adapter._readyCb();
				} );

			return adapter;
		},
	};

	// ─── Wistia Adapter ──────────────────────────────────────────

	var WistiaAdapter = {
		create: function ( target, hashedId, options ) {
			options = options || {};
			// The Wistia API handle is _wistia, not _video: everything that
			// reads _video treats it as a <video> element, and Wistia's
			// handle is not one (it got a second play button, UX test MSUX-15).
			var adapter = {
				_wistia: null, _position: 0, _duration: 0, _playing: false,
				_readyCb: null, _endedCb: null,
				getPosition: function () { return adapter._position; },
				getDuration: function () { return adapter._duration; },
				isPlaying: function () { return adapter._playing; },
				seekTo: function ( s ) { if ( adapter._wistia ) adapter._wistia.time( s ); },
				play: function () { if ( adapter._wistia ) adapter._wistia.play(); },
				pause: function () { if ( adapter._wistia ) adapter._wistia.pause(); },
				onReady: function ( cb ) { adapter._readyCb = cb; },
				onEnded: function ( cb ) { adapter._endedCb = cb; },
				destroy: function () { if ( adapter._wistia ) adapter._wistia.remove(); },
			};

			// Create Wistia embed div inside target. Per-video options become
			// `wistia_async_<id>` modifier classes (the documented runtime API
			// for declarative Wistia config).
			var embedClasses = [ 'wistia_embed', 'wistia_async_' + hashedId ];
			if ( options.autoplay === true ) embedClasses.push( 'autoPlay=true' );
			if ( options.loop === true ) embedClasses.push( 'endVideoBehavior=loop' );
			if ( options.muted === true ) embedClasses.push( 'volume=0' );
			// One fullscreen button, MediaShield's (it keeps the watermark),
			// and one play button, the cover's, where the player is shielded
			// (UX test MSUX-15).
			embedClasses.push( 'fullscreenButton=false' );
			if ( options.shield ) embedClasses.push( 'playButton=false' );
			if ( options.controls === false ) embedClasses.push( 'playbar=false', 'fullscreenButton=false', 'volumeControl=false', 'settingsControl=false', 'playbackRateControl=false', 'controlsVisibleOnLoad=false' );
			var embedDiv = document.createElement( 'div' );
			embedDiv.className = embedClasses.join( ' ' );
			embedDiv.style.width = '100%';
			embedDiv.style.height = '100%';
			target.appendChild( embedDiv );

			window._wq = window._wq || [];
			window._wq.push( {
				id: hashedId,
				onReady: function ( video ) {
					adapter._wistia = video;
					adapter._duration = video.duration();
					video.bind( 'secondchange', function ( s ) {
						adapter._position = s;
					} );
					video.bind( 'play', function () { adapter._playing = true; } );
					video.bind( 'pause', function () { adapter._playing = false; } );
					video.bind( 'end', function () {
						adapter._playing = false;
						// Wistia reports whole seconds, so a finished 16.5 s video
						// stopped at 16 and never reached 100% or Completed.
						adapter._position = adapter._duration || video.duration() || adapter._position;
						if ( adapter._endedCb ) adapter._endedCb();
					} );
					if ( adapter._readyCb ) adapter._readyCb();
				},
			} );

			loadSDK( 'https://fast.wistia.com/assets/external/E-v1.js', function () { return window.Wistia; } );

			return adapter;
		},
	};

	// ─── Self-Hosted / Bunny Adapter (Shaka Player or <video>) ──

	var NativeAdapter = {
		create: function ( target, sourceUrl, streamUrl, options ) {
			options = options || {};
			var adapter = {
				_video: null, _shakaPlayer: null, _hls: null,
				_readyCb: null, _endedCb: null,
				getPosition: function () { return adapter._video ? adapter._video.currentTime : 0; },
				getDuration: function () { return adapter._video && isFinite( adapter._video.duration ) ? adapter._video.duration : 0; },
				isPlaying: function () { return adapter._video ? ( ! adapter._video.paused && ! adapter._video.ended ) : false; },
				seekTo: function ( s ) { if ( adapter._video ) adapter._video.currentTime = s; },
				play: function () { if ( adapter._video ) adapter._video.play(); },
				pause: function () { if ( adapter._video ) adapter._video.pause(); },
				onReady: function ( cb ) { adapter._readyCb = cb; },
				onEnded: function ( cb ) { adapter._endedCb = cb; },
				destroy: function () {
					if ( adapter._shakaPlayer ) adapter._shakaPlayer.destroy();
					// hls.js keeps a worker and buffered segments alive; without
					// this a playlist that swaps videos leaks one per switch.
					if ( adapter._hls ) {
						adapter._hls.destroy();
						adapter._hls = null;
					}
				},
			};

			var video = document.createElement( 'video' );
			// The browser's own controls stay off: MediaShield draws one control
			// bar (buildControlBar) once the video is ready, so a viewer never
			// sees two sets of buttons, a second fullscreen icon or the
			// picture-in-picture menu (Basecamp 10530930409). `controls` = false
			// on the video (per-video override) means no bar at all.
			video.controls = false;
			adapter._wantsControls = options.controls !== false;
			video.disablePictureInPicture = true;
			video.setAttribute( 'disablepictureinpicture', '' );
			video.autoplay = options.autoplay === true;
			video.loop     = options.loop === true;
			video.muted    = options.muted === true;
			// The browser's own fullscreen shows the bare <video>, with no
			// watermark. So: no native fullscreen button, a double-click
			// fullscreens the player instead, and on iPhone (which ignores
			// controlsList) the video plays inline and its native fullscreen
			// is left at once. MediaShield's button keeps the watermark.
			video.setAttribute( 'controlsList', 'nodownload nofullscreen noremoteplayback' );
			video.setAttribute( 'playsinline', '' );
			video.addEventListener( 'dblclick', function ( e ) {
				e.preventDefault();
				toggleFullscreen( target.closest( '.ms-protected-player' ) || target );
			} );
			video.addEventListener( 'webkitbeginfullscreen', function () {
				if ( video.webkitExitFullscreen ) video.webkitExitFullscreen();
			} );
			video.preload = 'metadata';
			if ( options.poster ) video.poster = options.poster;
			video.style.width = '100%';
			video.style.display = 'block';
			target.appendChild( video );
			adapter._video = video;

			// Once: metadata loads again whenever the browser re-fetches the
			// source, and a second "ready" started a second session and built
			// the player controls twice.
			video.addEventListener( 'loadedmetadata', function () {
				if ( adapter._readyCb ) adapter._readyCb();
			}, { once: true } );
			video.addEventListener( 'ended', function () {
				if ( adapter._endedCb ) adapter._endedCb();
			} );

			var url        = streamUrl || sourceUrl;
			var isAdaptive = !! url && ( url.indexOf( '.m3u8' ) > -1 || url.indexOf( '.mpd' ) > -1 );

			// A stream URL carries a signed token minted when the page was built.
			// When the page outlives it (cached HTML, a tab left open, rotated
			// salts) the endpoint refuses the viewer, so ask for a fresh URL
			// once and carry on from where playback stopped. Registered before
			// the load watchdog so a recoverable refusal never shows its overlay.
			if ( ! isAdaptive && url.indexOf( 'ms_token=' ) > -1 ) {
				var refreshed = false;
				video.addEventListener( 'error', function ( e ) {
					if ( refreshed ) return;
					refreshed = true;
					e.stopImmediatePropagation();
					var resumeAt   = video.currentTime;
					var wasPlaying = ! video.paused;
					// The refresh route sits next to the stream route. On plain
					// permalinks the route lives in ?rest_route=, not the path.
					var refreshUrl = new URL( url, window.location.href );
					refreshUrl.searchParams.delete( 'ms_token' );
					if ( refreshUrl.searchParams.has( 'rest_route' ) ) {
						refreshUrl.searchParams.set( 'rest_route', refreshUrl.searchParams.get( 'rest_route' ) + '/url' );
					} else {
						refreshUrl.pathname += '/url';
					}
					fetch( refreshUrl.toString(), {
						headers: { 'X-WP-Nonce': config.nonce },
					} )
						.then( function ( res ) { return window.mediashieldRequest.readJSON( res ); } )
						.then( function ( data ) {
							video.src = data.url;
							video.addEventListener( 'loadedmetadata', function () {
								video.currentTime = resumeAt;
								if ( wasPlaying ) video.play().catch( function () {} );
							}, { once: true } );
						} )
						.catch( function () {
							var container = target.closest ? target.closest( '.ms-protected-player' ) : null;
							if ( container ) showErrorOverlay( container, t( 'loadFailed', 'This video could not be loaded.' ) );
						} );
				} );
			}

			// A signed adaptive stream (Bunny with CDN token auth) expires
			// mid-lesson: every segment after the expiry is refused, and the
			// player used to reset to 0 with a blank screen. Ask the
			// existing /stream/{id}/url for a freshly signed address ahead of
			// the expiry and on any refusal, and reload at the same time. The
			// source is never switched to the provider's iframe embed URL, a
			// page that a <video> can never play.
			var playerEl       = target.closest ? target.closest( '.ms-protected-player' ) : null;
			var refreshVideoId = playerEl ? parseInt( playerEl.dataset.videoId, 10 ) || 0 : 0;
			var refreshing     = null;
			var refreshTimer   = null;
			var hls            = null;

			var expiryOf = function ( u ) {
				var m = /[?&\/]expires=(\d+)/.exec( u || '' );
				return m ? parseInt( m[ 1 ], 10 ) : 0;
			};

			// hls.js resolves every child playlist and segment against the
			// FIRST playlist address, so a fresh token is applied by swapping
			// that address's signed prefix for the fresh one on each request
			// (xhrSetup below). No reload, so no stall: the buffer stays.
			var firstUrl  = url;
			var signedFrom = '';
			var signedTo   = '';
			var commonTail = function ( a, b ) {
				var n = 0;
				while ( n < a.length && n < b.length && a.charAt( a.length - 1 - n ) === b.charAt( b.length - 1 - n ) ) n++;
				return n;
			};

			var loadInto = function ( u, resumeAt, wasPlaying, afterError ) {
				var resume = function () {
					if ( resumeAt > 0 ) video.currentTime = resumeAt;
					if ( wasPlaying ) video.play().catch( function () {} );
				};
				if ( hls ) {
					var tail = commonTail( firstUrl, u );
					signedFrom = firstUrl.slice( 0, firstUrl.length - tail );
					signedTo   = u.slice( 0, u.length - tail );
					// Loading stopped on a refusal: pick up where it was.
					if ( afterError ) {
						hls.startLoad( resumeAt );
						if ( wasPlaying ) video.play().catch( function () {} );
					}
				} else {
					video.addEventListener( 'loadedmetadata', resume, { once: true } );
					video.src = u;
				}
			};

			var scheduleRefresh = function () {
				clearTimeout( refreshTimer );
				var exp = expiryOf( url );
				if ( ! exp || ! refreshVideoId ) return;
				// 30 s ahead; a clock that disagrees with the server is
				// covered by the refusal handlers below.
				refreshTimer = setTimeout( function () {
					// Paused: refresh on resume instead, so a paused player
					// is not reloaded under the viewer.
					if ( video.paused ) {
						video.addEventListener( 'play', function () { refreshStream(); }, { once: true } );
					} else {
						refreshStream( true, false );
					}
				}, Math.max( 5000, exp * 1000 - Date.now() - 30000 ) );
			};

			var lastRefreshAt = 0;
			var refreshStream = function ( fromRetry, afterError ) {
				if ( refreshing || ! refreshVideoId || ! config.restUrl ) return;
				// Refused again right after a refresh: the address is not the
				// problem, so stop and say so instead of looping.
				if ( true !== fromRetry && Date.now() - lastRefreshAt < 15000 ) {
					if ( playerEl ) {
						showErrorOverlay( playerEl, t( 'loadFailed', 'This video could not be loaded.' ), function () {
							refreshStream( true );
						} );
					}
					return;
				}
				lastRefreshAt = Date.now();
				var resumeAt   = video.currentTime;
				var wasPlaying = ! video.paused;
				var refreshCtx = playerEl && playerEl.dataset.msContext ? ( config.restUrl.indexOf( '?' ) > -1 ? '&' : '?' ) + 'ms_context=' + encodeURIComponent( playerEl.dataset.msContext ) : '';
				refreshing = fetch( config.restUrl + 'stream/' + refreshVideoId + '/url' + refreshCtx, {
					headers: { 'X-WP-Nonce': config.nonce },
				} )
					.then( function ( res ) { return window.mediashieldRequest.readJSON( res ); } )
					.then( function ( data ) {
						if ( ! data || ! data.url ) {
							throw { code: 'network' };
						}
						url = data.url;
						loadInto( url, resumeAt, wasPlaying, false !== afterError );
						scheduleRefresh();
						// A refresh that works clears what an earlier failed one said.
						// The stall watchdog's "Reconnecting…" stays until the
						// video actually moves again.
						var stale = playerEl && playerEl.querySelector( '.ms-error-overlay:not([data-ms-stall])' );
						if ( stale ) stale.remove();
					} )
					.catch( function ( err ) {
						// The early refresh runs while the address still plays:
						// try again quietly until it expires, and only then say
						// so. A retry is not a "refused right after a refresh".
						if ( false === afterError && expiryOf( url ) * 1000 > Date.now() + 10000 ) {
							lastRefreshAt = 0;
							clearTimeout( refreshTimer );
							refreshTimer = setTimeout( function () { refreshStream( true, false ); }, 10000 );
							return;
						}
						if ( playerEl ) {
							showErrorOverlay( playerEl, window.mediashieldRequest.message( err ), function () {
								refreshStream( true );
							} );
						}
					} )
					.then( function () {
						refreshing = null;
					} );
			};

			// Also a signed provider MP4 (Bunny's MP4 fallback); our own
			// self-hosted ms_token stream has its own refresh above.
			if ( refreshVideoId && ( isAdaptive || expiryOf( url ) ) && -1 === url.indexOf( 'ms_token=' ) ) {
				// Native HLS (iOS Safari): a refused segment surfaces as an
				// element error. Registered before the load watchdog so a
				// recoverable refusal never shows its overlay.
				video.addEventListener( 'error', function ( e ) {
					if ( hls ) return;
					e.stopImmediatePropagation();
					refreshStream();
				} );
				scheduleRefresh();
			}

			watchForLoadFailure( video, target );

			if ( ! isAdaptive ) {
				video.src = url;
				watchForPlaybackStall( video, playerEl, function () {
					// A provider address with an expiry gets a freshly signed
					// one; anything else reloads the same address.
					if ( refreshVideoId && expiryOf( url ) && -1 === url.indexOf( 'ms_token=' ) ) {
						refreshStream( true, true );
					} else {
						loadInto( url, video.currentTime, true, true );
					}
				} );
				return adapter;
			}

			// Shaka first when a site supplies it — it is the only one of the
			// three that also handles DASH and DRM.
			if ( typeof shaka !== 'undefined' ) {
				shaka.polyfill.installAll();
				var player = new shaka.Player( video );
				adapter._shakaPlayer = player;
				player.load( url ).catch( function () {
					// Never fall back to the iframe embed URL: a <video>
					// cannot play an HTML page.
					if ( playerEl ) showErrorOverlay( playerEl, t( 'loadFailed', 'This video could not be loaded.' ) );
				} );
				return adapter;
			}

			// hls.js first wherever Media Source Extensions exist, falling back
			// to the element only where they don't (iOS Safari). This is the
			// order hls.js itself documents, and canPlayType cannot replace it:
			// Chromium answers "maybe" for the HLS mime type while being unable
			// to play it, so trusting canPlayType would hand Chrome a source it
			// silently fails on — the exact browser this library is here for.
			if ( url.indexOf( '.m3u8' ) > -1 && typeof Hls !== 'undefined' && Hls.isSupported() ) {
				hls = new Hls( {
					enableWorker: true,
					xhrSetup: function ( xhr, reqUrl ) {
						if ( signedFrom && signedTo && 0 === reqUrl.indexOf( signedFrom ) ) {
							xhr.open( 'GET', signedTo + reqUrl.slice( signedFrom.length ), true );
						}
					},
				} );
				adapter._hls = hls;
				hls.on( Hls.Events.ERROR, function ( event, data ) {
					// An expired token: refused playlist or segment. Refresh
					// and carry on, fatal or not (hls.js would only retry the
					// same refused address).
					if ( data && data.response && 403 === data.response.code ) {
						refreshStream();
						return;
					}
					// Only fatal errors are worth acting on; hls.js recovers
					// from the rest on its own.
					if ( ! data || ! data.fatal ) {
						return;
					}
					if ( Hls.ErrorTypes.MEDIA_ERROR === data.type ) {
						hls.recoverMediaError();
						return;
					}
					if ( Hls.ErrorTypes.NETWORK_ERROR === data.type ) {
						refreshStream();
						return;
					}
					if ( playerEl ) showErrorOverlay( playerEl, t( 'loadFailed', 'This video could not be loaded.' ) );
				} );
				hls.loadSource( url );
				hls.attachMedia( video );
				return adapter;
			}

			// iOS Safari plays HLS natively and has no Media Source, so this is
			// the correct path there rather than a fallback. On a browser with
			// neither, the element surfaces a real error instead of failing
			// silently.
			video.src = url;

			return adapter;
		},
	};

	// ─── Iframe Adapter (Bunny Stream embed pages & generic embeds) ──
	//
	// Bunny Stream "embed" URLs (iframe.mediadelivery.net / player.mediadelivery.net)
	// are HTML player pages, NOT video files — a <video> element cannot render them.
	// This adapter loads them in an <iframe>. Cross-origin iframes expose no
	// playback position/duration, so tracking + watermark are best-effort (0).

	// The video's Player Options on a Bunny Stream embed: Bunny's embed page
	// reads autoplay, loop and muted from its query string. It has no switch
	// for its controls, so Show player controls applies only when Bunny plays
	// as a direct stream (NativeAdapter). Any other embed URL is left as it is.
	//
	// All three are always sent. Bunny's embed autoplays when its query string
	// says nothing, while MediaShield's default is no autoplay, no loop, not
	// muted, so a video whose Player Options were never saved (an import, a
	// pasted URL) sends false for each instead of nothing.
	function bunnyEmbedUrl( sourceUrl, options ) {
		var url;
		try {
			url = new URL( sourceUrl, window.location.href );
		} catch ( e ) {
			return sourceUrl;
		}
		if ( ! /(^|\.)mediadelivery\.net$/i.test( url.hostname ) ) {
			return sourceUrl;
		}
		[ 'autoplay', 'loop', 'muted' ].forEach( function ( key ) {
			url.searchParams.set( key, options && options[ key ] === true ? 'true' : 'false' );
		} );
		return url.toString();
	}

	// One number per Bunny iframe on the page. player.js pairs a player with
	// its iframe by matching the 'ready' message's src (the embed page's own
	// location) to iframe.src, so the same video twice on one page gave two
	// iframes one src: both players took the first iframe's ready and the
	// second never subscribed, recording nothing (Basecamp 10549332378). A
	// '#ms<n>' fragment makes each src unique; it is never sent to Bunny, so
	// tokens and caching are unaffected.
	var iframeSeq = 0;

	var IframeAdapter = {
		create: function ( target, sourceUrl, options ) {
			options = options || {};
			var adapter = {
				_video: null, _iframe: null, _pjs: null,
				_position: 0, _duration: 0, _playing: false,
				_readyCb: null, _endedCb: null, _seekedCb: null,
				getPosition: function () { return adapter._position; },
				getDuration: function () { return adapter._duration; },
				isPlaying: function () { return adapter._playing; },
				seekTo: function ( s ) { if ( adapter._pjs ) { try { adapter._pjs.setCurrentTime( s ); } catch ( e ) {} } },
				play: function () { if ( adapter._pjs ) { try { adapter._pjs.play(); } catch ( e ) {} } },
				pause: function () { if ( adapter._pjs ) { try { adapter._pjs.pause(); } catch ( e ) {} } },
				onReady: function ( cb ) { adapter._readyCb = cb; },
				onEnded: function ( cb ) { adapter._endedCb = cb; },
				onSeeked: function ( cb ) { adapter._seekedCb = cb; },
				destroy: function () { if ( adapter._iframe ) adapter._iframe.remove(); },
			};

			var iframe = document.createElement( 'iframe' );
			var embedUrl = bunnyEmbedUrl( sourceUrl, options );
			iframe.src   = embedUrl + ( -1 === embedUrl.indexOf( '#' ) ? '#ms' + ( ++iframeSeq ) : '' );
			iframe.setAttribute( 'frameborder', '0' );
			// No fullscreen or picture-in-picture permission, as for Vimeo
			// (MSUX-15, pip=0): both would show the video without the watermark.
			// MediaShield's fullscreen button is the one that keeps it
			// (Basecamp 10552105205, 10570406778). Picture-in-picture is allowed
			// in a frame by default, so it is refused by name.
			iframe.setAttribute( 'allow', "autoplay; encrypted-media; picture-in-picture 'none'" );
			iframe.style.width = '100%';
			iframe.style.height = '100%';
			iframe.style.border = '0';
			iframe.style.display = 'block';
			target.appendChild( iframe );
			adapter._iframe = iframe;

			// player.js gives a unified postMessage API for compatible embeds
			// (Bunny Stream, Vimeo, Wistia). It unlocks real position + seek +
			// play/pause on the otherwise-opaque cross-origin iframe — which is
			// exactly what watch-tracking, prevent-forward-skip, and in-video ad
			// breaks all need. If it fails to load or handshake, the iframe
			// still plays; we fall back to onReady so the session/tracking path
			// keeps running (degraded: position stays 0).
			var readyFired = false;
			var fireReady  = function () {
				if ( ! readyFired ) {
					readyFired = true;
					if ( adapter._readyCb ) { adapter._readyCb(); }
				}
			};

			loadSDK( 'https://cdn.embed.ly/player-0.1.0.min.js', function () { return window.playerjs; } )
				.then( function () {
					if ( ! window.playerjs ) { fireReady(); return; }
					try {
						var pjs = new window.playerjs.Player( iframe );
						pjs.on( 'ready', function () {
							adapter._pjs = pjs;
							try { pjs.getDuration( function ( d ) { adapter._duration = d || 0; } ); } catch ( e ) {}
							pjs.on( 'timeupdate', function ( d ) {
								if ( d && typeof d.seconds === 'number' ) { adapter._position = d.seconds; }
								if ( d && typeof d.duration === 'number' && d.duration ) { adapter._duration = d.duration; }
							} );
							pjs.on( 'play', function () { adapter._playing = true; } );
							pjs.on( 'pause', function () { adapter._playing = false; } );
							pjs.on( 'seeked', function ( d ) {
								var s = ( d && typeof d.seconds === 'number' ) ? d.seconds : adapter._position;
								if ( adapter._seekedCb ) { adapter._seekedCb( s ); }
							} );
							pjs.on( 'ended', function () { adapter._playing = false; if ( adapter._endedCb ) { adapter._endedCb(); } } );
							fireReady();
						} );
						// Safety: if the handshake never resolves, still start the session.
						setTimeout( fireReady, 4000 );
					} catch ( e ) { fireReady(); }
				} )
				.catch( function () { fireReady(); } );

			return adapter;
		},
	};

	// ─── Adapter Factory ─────────────────────────────────────────

	// Every adapter keeps a single "ended" callback. It is claimed here, once,
	// and turned into a DOM event on the player so any number of listeners
	// (the end screen, a playlist queue) can react on every platform.
	function createAdapter( el ) {
		var target = el.querySelector( '.ms-player-target' );
		var poster = target ? ( target.dataset.poster || '' ) : '';
		var adapter = buildAdapter( el );
		if ( adapter ) {
			adapter.onEnded( function () {
				el.dispatchEvent( new CustomEvent( 'mediashield:ended', { bubbles: true } ) );
			} );
			// A <video> shows its own poster. A platform iframe shows the
			// platform's thumbnail, so the owner's Featured Image goes on top
			// until the viewer clicks play (Basecamp 10526098472).
			var isNative = adapter._video instanceof HTMLVideoElement;
			var shield = ! isNative && shielded( el );
			// Shielded, the cover always goes on, so the platform's title,
			// share and "Watch on" links are never the first thing offered:
			// the owner's poster, YouTube's own thumbnail, or the platform's
			// picture seen through it (UX test MSUX-04).
			if ( shield && ! poster && 'youtube' === el.dataset.platform && target && target.dataset.platformVideoId ) {
				poster = 'https://i.ytimg.com/vi/' + encodeURIComponent( target.dataset.platformVideoId ) + '/hqdefault.jpg';
			}
			if ( ( poster || shield ) && ! isNative && ! ( target && target.dataset.autoplay === '1' ) ) {
				addIframePoster( el, adapter, poster );
			}
		}
		return adapter;
	}

	/**
	 * Does this player cover a platform's own links? Standard and Strict, on
	 * YouTube, Vimeo and Wistia (UX test MSUX-04). The platform still serves
	 * the video; the covers keep its title, share, "Watch on" and related
	 * videos from handing the address out with one click.
	 *
	 * @param {HTMLElement} el Player container.
	 * @return {boolean}
	 */
	function shielded( el ) {
		return [ 'youtube', 'vimeo', 'wistia' ].indexOf( el.dataset.platform ) > -1
			&& [ 'standard', 'strict' ].indexOf( el.dataset.protectionLevel ) > -1;
	}

	/**
	 * Lay click shields over a platform player's own links: its title bar,
	 * its logo corner (and Vimeo's side buttons), and, while paused or ended,
	 * everything above its control bar (related videos, end screen). A click
	 * on a shield plays or pauses, as a click on the picture does.
	 *
	 * @param {HTMLElement} el      Player container.
	 * @param {Object}      adapter Platform adapter.
	 */
	function addPlatformShields( el, adapter ) {
		var toggle = function () {
			if ( adapter.isPlaying() ) {
				adapter.pause();
				return;
			}
			if ( el.classList.contains( 'ms-shield-ended' ) ) {
				el.classList.remove( 'ms-shield-ended' );
				if ( adapter.seekTo ) adapter.seekTo( 0 );
			}
			adapter.play();
		};
		[ 'top', 'side', 'corner' ].forEach( function ( part ) {
			var s = document.createElement( 'div' );
			s.className = 'ms-shield ms-shield--' + part;
			s.setAttribute( 'aria-hidden', 'true' );
			s.addEventListener( 'click', toggle );
			el.appendChild( s );
		} );
		var rest = document.createElement( 'button' );
		rest.type = 'button';
		rest.className = 'ms-shield ms-shield--rest';
		rest.setAttribute( 'aria-label', t( 'playVideo', 'Play video' ) );
		setIcon( rest, 'play', 32 );
		rest.addEventListener( 'click', toggle );
		el.appendChild( rest );

		var started = false;
		clearInterval( el._msShieldWatch );
		el._msShieldWatch = setInterval( function () {
			var playing = adapter.isPlaying();
			if ( playing ) {
				started = true;
				el.classList.remove( 'ms-shield-ended' );
			}
			el.classList.toggle( 'ms-shield-paused', started && ! playing );
		}, 300 );
		el.addEventListener( 'mediashield:ended', function () {
			el.classList.add( 'ms-shield-ended' );
		} );
	}

	/**
	 * Cover a platform iframe with the video's poster; a click removes it and starts playback.
	 *
	 * The platform player may not be ready at the click, so play() is retried
	 * for a few seconds until it reports playing. If a browser refuses to start
	 * it (iPhone needs a tap inside the iframe), the platform's own play button
	 * is now uncovered.
	 *
	 * @param {HTMLElement} el      Player container.
	 * @param {Object}      adapter Platform adapter.
	 * @param {string}      poster  Poster image URL.
	 */
	function addIframePoster( el, adapter, poster ) {
		var cover = document.createElement( 'button' );
		cover.type = 'button';
		cover.className = 'ms-iframe-poster';
		cover.setAttribute( 'aria-label', t( 'playVideo', 'Play video' ) );
		if ( poster ) {
			cover.style.backgroundImage = 'url("' + poster.replace( /"/g, '%22' ) + '")';
		} else {
			cover.classList.add( 'ms-iframe-poster--clear' );
		}
		cover.addEventListener( 'click', function () {
			cover.remove();
			var tries = 0;
			( function start() {
				adapter.play();
				if ( ! adapter.isPlaying() && ++tries < 20 ) setTimeout( start, 250 );
			} )();
		} );
		el.appendChild( cover );
	}

	function buildAdapter( el ) {
		var target = el.querySelector( '.ms-player-target' );
		if ( ! target ) return null;

		var platform = el.dataset.platform;
		var platformVideoId = target.dataset.platformVideoId || '';
		var sourceUrl = target.dataset.sourceUrl || '';
		var streamUrl = target.dataset.streamUrl || '';

		// Per-video playback options. Tri-state via data attrs: "1" = on, "0" =
		// off, missing = adapter default. Anything other than "1"/"0" is ignored.
		function tri( v ) {
			if ( v === '1' ) return true;
			if ( v === '0' ) return false;
			return undefined;
		}
		var options = {
			autoplay: tri( target.dataset.autoplay ),
			loop:     tri( target.dataset.loop ),
			muted:    tri( target.dataset.muted ),
			controls: tri( target.dataset.controls ),
			poster:   target.dataset.poster || '',
			// Standard and Strict cover a platform's own links (shielded()).
			shield:   shielded( el ),
		};

		switch ( platform ) {
			case 'youtube':
				return platformVideoId ? YouTubeAdapter.create( target, platformVideoId, options ) : null;
			case 'vimeo':
				return platformVideoId ? VimeoAdapter.create( target, platformVideoId, options ) : null;
			case 'wistia':
				return platformVideoId ? WistiaAdapter.create( target, platformVideoId, options ) : null;
			case 'bunny':
				// Prefer a direct stream (HLS playlist / MP4) when one is known:
				// it plays in a real <video>, which is what makes the watermark,
				// speed control, accurate progress and in-video ad breaks work.
				// The iframe embed is an opaque cross-origin player page — it
				// cannot be paused or seeked, so a mid-roll would pause nothing.
				if ( streamUrl ) {
					return NativeAdapter.create( target, '', streamUrl, options );
				}
				// Bunny embed URLs are HTML player pages → must use an <iframe>.
				return sourceUrl ? IframeAdapter.create( target, sourceUrl, options ) : null;
			case 'self':
				return NativeAdapter.create( target, sourceUrl, streamUrl, options );
			default:
				// Unknown platform: a direct media file plays in a <video>
				// (full tracking); anything else is treated as an HTML embed
				// page and rendered in an <iframe> — a <video> element can't
				// render an HTML page (same class of bug the 'bunny' case
				// above guards against). Tracking is limited on cross-origin
				// iframes.
				if ( ! sourceUrl ) return null;
				return /\.(mp4|webm|ogg|ogv|mov|m3u8)(\?|#|$)/i.test( sourceUrl )
					? NativeAdapter.create( target, sourceUrl, streamUrl, options )
					: IframeAdapter.create( target, sourceUrl, options );
		}
	}

	// ─── Player Features (admin-configurable) ───────────────────

	/**
	 * Toggle fullscreen on the given container.
	 */
	function toggleFullscreen( container ) {
		if ( document.fullscreenElement ) {
			document.exitFullscreen();
		} else if ( container.requestFullscreen && ! container.classList.contains( 'ms-is-fullscreen' ) ) {
			container.requestFullscreen().catch( function ( err ) {
				// Refused (a permissions policy, no user gesture): say why
				// and fill the window with the player instead of doing nothing.
				// eslint-disable-next-line no-console
				console.warn( 'MediaShield: fullscreen was refused; filling the window instead.', err );
				container.classList.add( 'ms-is-fullscreen' );
			} );
		} else {
			// iPhone Safari can fullscreen only a <video>, which drops the
			// watermark; fill the window with the player instead. A second
			// press leaves that window-filling mode.
			container.classList.toggle( 'ms-is-fullscreen' );
		}
	}

	/**
	 * A small pop-up menu button (speed, quality): one button, a list of
	 * choices, the current one marked. Safe DOM methods only.
	 *
	 * @param {HTMLElement} parent   Where the control goes (the control bar).
	 * @param {string}      cls      Class of the wrapper, e.g. 'ms-speed-control'.
	 * @param {string}      label    Accessible name of the button.
	 * @param {Array}       choices  [ { label, value } ].
	 * @param {*}           current  Value marked as chosen.
	 * @param {Function}    onPick   Called with the chosen value.
	 */
	function buildMenuControl( parent, cls, label, choices, current, onPick ) {
		var control = document.createElement( 'div' );
		control.className = cls + ' ms-menu-control';

		var btn = document.createElement( 'button' );
		btn.type = 'button';
		btn.className = cls.replace( '-control', '-btn' ) + ' ms-menu-control__btn';
		btn.setAttribute( 'aria-label', label );
		btn.setAttribute( 'aria-haspopup', 'true' );
		btn.setAttribute( 'aria-expanded', 'false' );
		control.appendChild( btn );

		var menu = document.createElement( 'div' );
		menu.className = cls.replace( '-control', '-menu' ) + ' ms-menu-control__menu';
		menu.setAttribute( 'role', 'menu' );

		var close = function () {
			control.classList.remove( 'is-open' );
			btn.setAttribute( 'aria-expanded', 'false' );
		};

		choices.forEach( function ( c ) {
			var opt = document.createElement( 'button' );
			opt.type = 'button';
			opt.setAttribute( 'role', 'menuitemradio' );
			opt.className = cls.replace( '-control', '-option' ) + ' ms-menu-control__option';
			opt.textContent = c.label;
			var mark = function ( on ) {
				opt.classList.toggle( 'is-active', on );
				opt.setAttribute( 'aria-checked', on ? 'true' : 'false' );
				if ( on ) btn.textContent = c.short || c.label;
			};
			mark( c.value === current );
			opt.addEventListener( 'click', function ( e ) {
				e.stopPropagation();
				menu.querySelectorAll( '.ms-menu-control__option' ).forEach( function ( o ) {
					o.classList.remove( 'is-active' );
					o.setAttribute( 'aria-checked', 'false' );
				} );
				mark( true );
				onPick( c.value );
				close();
				btn.focus();
			} );
			menu.appendChild( opt );
		} );
		control.appendChild( menu );

		btn.addEventListener( 'click', function ( e ) {
			e.stopPropagation();
			var open = ! control.classList.contains( 'is-open' );
			control.classList.toggle( 'is-open', open );
			btn.setAttribute( 'aria-expanded', open ? 'true' : 'false' );
		} );
		control.addEventListener( 'keydown', function ( e ) {
			if ( 'Escape' === e.key && control.classList.contains( 'is-open' ) ) {
				e.stopPropagation();
				close();
				btn.focus();
			}
		} );
		document.addEventListener( 'click', close );

		parent.appendChild( control );
		return control;
	}

	/**
	 * Playback-speed menu for a native <video>.
	 */
	function buildSpeedControl( el, parent ) {
		buildMenuControl(
			parent,
			'ms-speed-control',
			t( 'speed', 'Playback speed' ),
			[ 0.5, 0.75, 1, 1.25, 1.5, 2 ].map( function ( s ) { return { label: s + 'x', value: s }; } ),
			1,
			function ( s ) {
				if ( el._msAdapter && el._msAdapter._video ) {
					el._msAdapter._video.playbackRate = s;
				}
			}
		);
	}

	// Lucide icons (stroke 1.75) for the control bar. Constant markup, never
	// built from data.
	var ICONS = {
		play: '<polygon points="6 3 20 12 6 21 6 3"/>',
		pause: '<rect x="14" y="4" width="4" height="16" rx="1"/><rect x="6" y="4" width="4" height="16" rx="1"/>',
		volume: '<path d="M11 4.702a.705.705 0 0 0-1.203-.498L6.413 7.587A1.4 1.4 0 0 1 5.416 8H3a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2.416a1.4 1.4 0 0 1 .997.413l3.383 3.384A.705.705 0 0 0 11 19.298z"/><path d="M16 9a5 5 0 0 1 0 6"/><path d="M19.364 18.364a9 9 0 0 0 0-12.728"/>',
		muted: '<path d="M11 4.702a.705.705 0 0 0-1.203-.498L6.413 7.587A1.4 1.4 0 0 1 5.416 8H3a1 1 0 0 0-1 1v6a1 1 0 0 0 1 1h2.416a1.4 1.4 0 0 1 .997.413l3.383 3.384A.705.705 0 0 0 11 19.298z"/><line x1="22" x2="16" y1="9" y2="15"/><line x1="16" x2="22" y1="9" y2="15"/>',
		captions: '<rect width="18" height="14" x="3" y="5" rx="2" ry="2"/><path d="M7 15h4M15 15h2M7 11h2M13 11h4"/>',
		lock: '<rect width="18" height="11" x="3" y="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/>',
	};

	function setIcon( btn, name, size ) {
		var px = size || 20;
		btn.innerHTML = '<svg class="ms-icon" width="' + px + '" height="' + px + '" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">' + ICONS[ name ] + '</svg>';
	}

	function clock( s ) {
		s = Math.max( 0, Math.floor( s || 0 ) );
		var h = Math.floor( s / 3600 );
		var m = Math.floor( ( s % 3600 ) / 60 );
		var sec = s % 60;
		return ( h ? h + ':' + ( m < 10 ? '0' : '' ) : '' ) + m + ':' + ( sec < 10 ? '0' : '' ) + sec;
	}

	/**
	 * Make a native <video> startable without a control bar: a central play
	 * button, and a click or tap on the picture that plays or pauses, as on
	 * every video site.
	 *
	 * With the bar, the button shows whenever the video is paused (the bar
	 * sets .ms-is-playing). Without it (the owner switched Show player
	 * controls off) the button shows only until the first play, so the
	 * picture stays clean afterwards; a click still pauses and resumes.
	 * Without this, controls off and autoplay off left a video nobody could
	 * start.
	 *
	 * @param {HTMLElement} el            Player container.
	 * @param {Object}      adapter       Native adapter.
	 * @param {boolean}     untilFirstPlay Remove the button once playback starts.
	 */
	function addTapToPlay( el, adapter, untilFirstPlay ) {
		var video = adapter._video;
		var big = document.createElement( 'button' );
		big.type = 'button';
		big.className = 'ms-bigplay';
		big.setAttribute( 'aria-label', t( 'playVideo', 'Play video' ) );
		setIcon( big, 'play', 32 );
		big.addEventListener( 'click', function () { adapter.play(); } );
		el.appendChild( big );

		video.addEventListener( 'click', function () {
			adapter.isPlaying() ? adapter.pause() : adapter.play();
		} );

		if ( untilFirstPlay ) {
			// An autoplaying video removes it at once; one the browser refused
			// to autoplay keeps it.
			video.addEventListener( 'play', function () { big.remove(); }, { once: true } );
		}
	}

	/**
	 * One MediaShield control bar for a native <video> (self-hosted, Bunny
	 * direct stream): play, scrubber, time, mute, captions and quality when
	 * the video has them, speed, and the one fullscreen button. The browser's
	 * controls stay off (NativeAdapter), so there is one set of controls and
	 * no picture-in-picture menu (Basecamp 10530930409). The bar hides while
	 * the video plays and nobody touches the player, and comes back on any
	 * pointer move, focus or pause.
	 *
	 * @param {HTMLElement} el        Player container.
	 * @param {Object}      adapter   Native adapter.
	 * @param {boolean}     withSpeed Owner's Speed Control setting.
	 */
	function buildControlBar( el, adapter, withSpeed ) {
		var video = adapter._video;
		if ( ! video || el.querySelector( '.ms-controls' ) ) return;
		el.classList.add( 'ms-has-controls' );

		var bar = document.createElement( 'div' );
		bar.className = 'ms-controls';
		bar.setAttribute( 'role', 'group' );
		bar.setAttribute( 'aria-label', t( 'videoControls', 'Video controls' ) );

		// Central play button, shown while the video is paused, and a click
		// on the picture plays or pauses.
		addTapToPlay( el, adapter, false );

		var play = document.createElement( 'button' );
		play.type = 'button';
		play.className = 'ms-controls__btn ms-controls__play';
		play.addEventListener( 'click', function () {
			adapter.isPlaying() ? adapter.pause() : adapter.play();
		} );
		bar.appendChild( play );

		var time = document.createElement( 'span' );
		time.className = 'ms-controls__time';
		time.setAttribute( 'aria-hidden', 'true' );
		bar.appendChild( time );

		var seek = document.createElement( 'input' );
		seek.type = 'range';
		seek.className = 'ms-controls__seek';
		seek.min = '0';
		seek.step = '0.1';
		seek.value = '0';
		seek.setAttribute( 'aria-label', t( 'seek', 'Seek' ) );
		seek.addEventListener( 'input', function () {
			video.currentTime = parseFloat( seek.value ) || 0;
		} );
		bar.appendChild( seek );

		var mute = document.createElement( 'button' );
		mute.type = 'button';
		mute.className = 'ms-controls__btn ms-controls__mute';
		mute.addEventListener( 'click', function () { video.muted = ! video.muted; } );
		bar.appendChild( mute );

		// Captions, when the video carries a text track.
		var tracks = Array.prototype.filter.call( video.textTracks || [], function ( tr ) {
			return 'subtitles' === tr.kind || 'captions' === tr.kind;
		} );
		if ( tracks.length ) {
			var cc = document.createElement( 'button' );
			cc.type = 'button';
			cc.className = 'ms-controls__btn ms-controls__captions';
			cc.setAttribute( 'aria-label', t( 'captions', 'Captions' ) );
			setIcon( cc, 'captions' );
			var syncCc = function () {
				cc.setAttribute( 'aria-pressed', 'showing' === tracks[ 0 ].mode ? 'true' : 'false' );
			};
			cc.addEventListener( 'click', function () {
				tracks[ 0 ].mode = 'showing' === tracks[ 0 ].mode ? 'hidden' : 'showing';
				syncCc();
			} );
			syncCc();
			bar.appendChild( cc );
		}

		// Quality, when an HLS stream offers more than one rendition.
		var hls = adapter._hls;
		if ( hls && hls.levels && hls.levels.length > 1 ) {
			var levels = hls.levels.map( function ( l, i ) {
				return { label: l.height ? l.height + 'p' : String( i + 1 ), value: i };
			} );
			levels.unshift( { label: t( 'auto', 'Auto' ), value: -1 } );
			buildMenuControl( bar, 'ms-quality-control', t( 'quality', 'Quality' ), levels, -1, function ( v ) {
				hls.currentLevel = v;
			} );
		}

		if ( withSpeed ) {
			buildSpeedControl( el, bar );
		}

		// The one fullscreen button (rendered by the server so the player has
		// it before scripts run) moves into the bar.
		var fs = el.querySelector( '.ms-fullscreen-btn' );
		if ( fs ) {
			fs.classList.add( 'ms-controls__btn' );
			bar.appendChild( fs );
		}

		el.appendChild( bar );

		var sync = function () {
			var playing = adapter.isPlaying();
			el.classList.toggle( 'ms-is-playing', playing );
			setIcon( play, playing ? 'pause' : 'play' );
			play.setAttribute( 'aria-label', playing ? t( 'pause', 'Pause' ) : t( 'play', 'Play' ) );
		};
		var syncTime = function () {
			var d = adapter.getDuration();
			var p = video.currentTime || 0;
			if ( d ) seek.max = String( d );
			seek.value = String( p );
			seek.setAttribute( 'aria-valuetext', clock( p ) + ' / ' + clock( d ) );
			time.textContent = clock( p ) + ' / ' + clock( d );
		};
		var syncMute = function () {
			setIcon( mute, video.muted || 0 === video.volume ? 'muted' : 'volume' );
			mute.setAttribute( 'aria-label', video.muted ? t( 'unmute', 'Unmute' ) : t( 'mute', 'Mute' ) );
		};

		// Hide the bar while playing and idle; any touch brings it back.
		var idle = null;
		var wake = function () {
			el.classList.remove( 'ms-controls-idle' );
			clearTimeout( idle );
			idle = setTimeout( function () {
				if ( adapter.isPlaying() && ! bar.contains( document.activeElement ) ) {
					el.classList.add( 'ms-controls-idle' );
				}
			}, 2500 );
		};

		[ 'play', 'pause', 'ended' ].forEach( function ( ev ) {
			video.addEventListener( ev, function () { sync(); wake(); } );
		} );
		// 'seeking' fires at once; the others wait for a stream to load the new part.
		[ 'timeupdate', 'durationchange', 'seeking', 'seeked' ].forEach( function ( ev ) {
			video.addEventListener( ev, syncTime );
		} );
		video.addEventListener( 'volumechange', syncMute );
		el.addEventListener( 'pointermove', wake );
		el.addEventListener( 'focusin', wake );

		sync();
		syncTime();
		syncMute();
	}

	/**
	 * Build an end screen overlay using safe DOM methods.
	 */
	function buildEndScreen( container, adapter, endscreenConfig ) {
		if ( container.querySelector( '.ms-endscreen' ) ) return;

		var overlay = document.createElement( 'div' );
		overlay.className = 'ms-endscreen';

		var content = document.createElement( 'div' );
		content.className = 'ms-endscreen__content';

		var msg = document.createElement( 'p' );
		msg.textContent = ( endscreenConfig && endscreenConfig.text ) || t( 'endscreen', 'Thanks for watching!' );
		content.appendChild( msg );

		var endUrl = endscreenConfig && endscreenConfig.url;
		if ( endUrl ) {
			var cta = document.createElement( 'a' );
			cta.href = endUrl;
			cta.className = 'ms-endscreen__cta';
			cta.textContent = t( 'continue', 'Continue' ) + ' \u2192';
			content.appendChild( cta );
		}

		var replayBtn = document.createElement( 'button' );
		replayBtn.className = 'ms-endscreen__replay';
		replayBtn.textContent = t( 'replay', 'Replay' );
		replayBtn.addEventListener( 'click', function () {
			overlay.remove();
			adapter.seekTo( 0 );
			adapter.play();
		} );
		content.appendChild( replayBtn );

		overlay.appendChild( content );
		container.appendChild( overlay );
	}

	/**
	 * Apply admin-configurable player features to a container/adapter pair.
	 * Speed control is ONLY for native <video> (self/bunny). Keyboard, sticky,
	 * and end screen work on ALL platforms.
	 */
	function applyPlayerFeatures( el, adapter ) {
		var playerConfig = config.player;
		if ( ! playerConfig ) return;

		// Per-video overrides from data-player-overrides JSON attribute.
		var target = el.querySelector( '.ms-player-target' );
		var overridesJson = target ? target.dataset.playerOverrides : '';
		var overrides = {};
		if ( overridesJson ) {
			try { overrides = JSON.parse( overridesJson ); } catch ( e ) { /* ignore */ }
		}

		// Helper: resolve per-video override (true/false) or fall back to global setting.
		function feat( key ) {
			if ( typeof overrides[ key ] !== 'undefined' ) return !! overrides[ key ];
			return !! playerConfig[ key ];
		}
		function featText( key ) {
			return overrides[ key ] || playerConfig[ key ] || '';
		}

		var container = el;

		// ── Control bar (native video only — YouTube/Vimeo/Wistia draw their own) ──
		// Speed sits in the bar. A video whose owner switched controls off
		// gets no bar and no Speed menu, only a way to start it (play button
		// until the first play, click to play or pause) and the Fullscreen
		// button the page already holds.
		if ( adapter._video && adapter._wantsControls ) {
			buildControlBar( el, adapter, feat( 'speedControl' ) );
		} else if ( adapter._video ) {
			addTapToPlay( el, adapter, true );
		}

		// ── Prevent forward skipping (watch enforcement / CLE compliance) ──
		// Allows rewind; clamps any forward seek past the furthest point the
		// learner has actually watched. Native <video> is controlled directly;
		// cross-origin embeds (Bunny / Vimeo / Wistia) are driven through the
		// player.js postMessage API. Additive — when the option is off nothing
		// here runs and playback is untouched. Keyboard ArrowRight is also
		// suppressed below so the 5s skip-forward can't bypass the clamp.
		var msPreventSeek = feat( 'preventForwardSeek' );
		if ( msPreventSeek ) {
			var msMaxWatched = 0;
			var MS_SEEK_TOL  = 1.5; // Slack so normal playback isn't clamped.

			var msAdvance = function ( pos ) {
				// Advance the high-water mark only in playback-sized steps so a
				// forward jump never counts as "watched".
				if ( pos > msMaxWatched && pos - msMaxWatched < 5 ) {
					msMaxWatched = pos;
				}
			};

			if ( adapter._video ) {
				adapter._video.addEventListener( 'timeupdate', function () {
					msAdvance( adapter._video.currentTime );
				} );
				adapter._video.addEventListener( 'seeking', function () {
					if ( adapter._video.currentTime > msMaxWatched + MS_SEEK_TOL ) {
						adapter._video.currentTime = msMaxWatched;
					}
				} );
			} else if ( adapter.onSeeked ) {
				// player.js-backed embed (Bunny etc.) — the adapter already owns
				// the player.js handshake; reuse it instead of opening a second.
				setInterval( function () { msAdvance( adapter.getPosition() ); }, 500 );
				adapter.onSeeked( function ( s ) {
					if ( s > msMaxWatched + MS_SEEK_TOL ) { adapter.seekTo( msMaxWatched ); }
				} );
			}
		}

		// ── Keyboard shortcuts (scoped to player focus — all platforms) ──
		if ( feat( 'keyboard' ) ) {
			container.setAttribute( 'tabindex', '0' );
			container.addEventListener( 'keydown', function ( e ) {
				var a = el._msAdapter;
				if ( ! a || el._msBlocked ) return;
				switch ( e.key ) {
					case ' ':
						e.preventDefault();
						a.isPlaying() ? a.pause() : a.play();
						break;
					case 'ArrowLeft':
						e.preventDefault();
						a.seekTo( Math.max( 0, a.getPosition() - 5 ) );
						break;
					case 'ArrowRight':
						e.preventDefault();
						if ( ! msPreventSeek ) { a.seekTo( a.getPosition() + 5 ); }
						break;
					case 'ArrowUp':
						e.preventDefault();
						if ( a._video ) { a._video.volume = Math.min( 1, a._video.volume + 0.1 ); }
						break;
					case 'ArrowDown':
						e.preventDefault();
						if ( a._video ) { a._video.volume = Math.max( 0, a._video.volume - 0.1 ); }
						break;
					case 'f':
					case 'F':
						e.preventDefault();
						toggleFullscreen( container );
						break;
					case 'm':
					case 'M':
						if ( a._video ) { a._video.muted = ! a._video.muted; }
						break;
				}
			} );
		}

		// ── Sticky / floating player on scroll (all platforms) ──
		// The observer must NOT watch the player itself: once `.ms-sticky-player`
		// applies `position: fixed`, the player re-enters the viewport in its
		// new corner, the observer fires `isIntersecting=true`, the class is
		// removed, the element falls back to its original off-screen position,
		// and the cycle restarts \u2014 visible to the user as flicker. Watching a
		// 1px in-flow sentinel placed just before the player avoids the loop.
		if ( feat( 'sticky' ) ) {
			var stickyDismissed = false;
			var sentinel = document.createElement( 'div' );
			sentinel.className = 'ms-sticky-sentinel';
			sentinel.setAttribute( 'aria-hidden', 'true' );
			sentinel.style.cssText = 'width:100%;height:1px;pointer-events:none;';
			container.parentNode.insertBefore( sentinel, container );

			var observer = new IntersectionObserver( function ( entries ) {
				entries.forEach( function ( entry ) {
					if ( stickyDismissed ) return;
					if ( ! entry.isIntersecting && adapter.isPlaying() ) {
						container.classList.add( 'ms-sticky-player' );
						if ( ! container.querySelector( '.ms-sticky-close' ) ) {
							var closeBtn = document.createElement( 'button' );
							closeBtn.className = 'ms-sticky-close';
							closeBtn.textContent = '\u00D7';
							closeBtn.setAttribute( 'aria-label', t( 'closeSticky', 'Close sticky player' ) );
							closeBtn.addEventListener( 'click', function ( e ) {
								e.stopPropagation();
								container.classList.remove( 'ms-sticky-player' );
								stickyDismissed = true;
								closeBtn.remove();
							} );
							container.appendChild( closeBtn );
						}
					} else {
						container.classList.remove( 'ms-sticky-player' );
						var existing = container.querySelector( '.ms-sticky-close' );
						if ( existing ) existing.remove();
					}
				} );
			} );
			observer.observe( sentinel );
		}

		// ── End screen overlay (all platforms) ──
		if ( feat( 'endscreen' ) ) {
			var endscreenConfig = {
				text: featText( 'endscreenText' ),
				url: featText( 'endscreenUrl' ),
			};
			el.addEventListener( 'mediashield:ended', function () {
				buildEndScreen( container, adapter, endscreenConfig );
			} );
		}
	}

	/**
	 * Resolve whether the Resume Playback prompt is enabled for a player.
	 *
	 * Reads the per-video `data-player-overrides` JSON `resume` flag first
	 * (true/false), falling back to the global `config.player.resume` setting —
	 * the same precedence `applyPlayerFeatures()` uses for every other feature.
	 */
	function resumeEnabled( el ) {
		var target = el.querySelector( '.ms-player-target' );
		var overridesJson = target ? target.dataset.playerOverrides : '';
		if ( overridesJson ) {
			try {
				var overrides = JSON.parse( overridesJson );
				if ( typeof overrides.resume !== 'undefined' ) return !! overrides.resume;
			} catch ( e ) { /* ignore malformed JSON, fall through to global */ }
		}
		return !! ( config.player && config.player.resume );
	}

	// ─── Player Init ─────────────────────────────────────────────

	function init() {
		var players = document.querySelectorAll( '.ms-protected-player' );
		players.forEach( initPlayer );
		observeDynamicEmbeds();
	}

	function initPlayer( el ) {
		if ( el.dataset.msInitialized ) return;
		el.dataset.msInitialized = '1';

		// The markup as printed, so Try again can start the player afresh
		// after a platform has replaced the target with its iframe.
		if ( ! el._msTarget ) {
			var printed = el.querySelector( '.ms-player-target' );
			if ( printed ) el._msTarget = printed.cloneNode( true );
		}

		var protectionLevel = el.dataset.protectionLevel || 'standard';
		var videoId = parseInt( el.dataset.videoId, 10 ) || 0;

		// Protection tiers (per-video `_ms_protection_level`):
		//   none     — free preview: adapter + player features, no gate.
		//   basic    — login gate + right-click block (protection.js); NO watermark,
		//              NO session tracking, NO milestones (we never start a session,
		//              so no token is issued and the watermark/tracker scripts — both
		//              keyed off the `player-ready` token event — stay dormant).
		//   standard — login gate + watermark + session tracking + milestones.
		//   strict   — everything in `standard` plus devtools detection + source
		//              hiding forced on regardless of the global toggles
		//              (protection.js reads data-protection-level for this).

		// The server withheld the video's address because this viewer may not
		// watch it. A visitor is asked to log in; a member gets the reason from
		// /session/start, whose denial path shows the access message and raises
		// mediashield:access-denied for integrations without a player adapter.
		// The refusal is on the page (AccessControl::refusal(), printed by
		// Renderer), so a refused member's player asks the server nothing.
		// A page cached before 1.4.4 carries no reason: ask, as before.
		if ( el.dataset.accessDenied ) {
			if ( ! config.isLoggedIn ) {
				showLoginOverlay( el );
			} else if ( undefined !== el.dataset.deniedMessage ) {
				showRefusal( el, videoId, el.dataset.deniedCode || 'access_denied', el.dataset.deniedMessage, {
					access_url: el.dataset.accessUrl || '',
					access_label: el.dataset.accessLabel || '',
				} );
			} else {
				startSession( el, videoId, null );
			}
			return;
		}

		// No protection — free preview. A lesson's watch rule is still
		// measured (measuresWatch()), with nothing else added.
		if ( protectionLevel === 'none' ) {
			var adapter = createAdapter( el );
			if ( adapter ) {
				el._msAdapter = adapter;
				adapter.onReady( function () {
					applyPlayerFeatures( el, adapter );
					if ( measuresWatch( el, videoId ) ) {
						el._msTrackingOnly = true;
						offerResume( el, adapter );
						startOnFirstPlay( el, videoId, adapter );
					}
				} );
			}
			return;
		}

		// Login gate (all non-none tiers).
		// Skip the client-side shortcut when the video opts into an alternative
		// access path (any data-access-type value) so /session/start can run and
		// return the proper reason for whichever extension owns that path.
		//
		// `requireLogin` is the operator's setting. When it is off we must NOT
		// short-circuit here: /session/start is the authoritative gate and it
		// still enforces per-video role rules, allowed domains and the
		// mediashield_can_watch filter chain. Returning early on `isLoggedIn`
		// alone made the setting inert - a guest never reached the server
		// decision that would have let them watch.
		// wp_localize_script stringifies the payload: PHP `true` arrives as
		// "1" and PHP `false` as "" - never as a JS boolean. So this is a
		// truthiness test, matching how `isLoggedIn` is read above, NOT a
		// `!== false` identity test (which "" would silently fail).
		// A missing key means an older cached config, so default to gating.
		// `data-guest-allowed` is the server saying this video lets guests past
		// the login gate (mediashield_guest_can_watch, e.g. a free preview).
		var requiresLogin = ( 'requireLogin' in config ) ? !! config.requireLogin : true;
		if ( requiresLogin && ! config.isLoggedIn && ! el.dataset.accessType && ! el.dataset.guestAllowed ) {
			showLoginOverlay( el );
			return;
		}

		// Create platform adapter.
		var playerAdapter = createAdapter( el );
		if ( ! playerAdapter ) return;
		el._msAdapter = playerAdapter;

		// Basic tier: player features only, no watermark. A viewing opens only
		// to measure a lesson's watch rule (measuresWatch()).
		if ( protectionLevel === 'basic' ) {
			playerAdapter.onReady( function () {
				applyPlayerFeatures( el, playerAdapter );
				if ( measuresWatch( el, videoId ) ) {
					el._msTrackingOnly = true;
					offerResume( el, playerAdapter );
					startOnFirstPlay( el, videoId, playerAdapter );
				}
			} );
			return;
		}

		// Standard / strict: full treatment (tracking + watermark + milestones).
		// The viewing starts at the first play, not on load (Basecamp
		// 10545260660): a page with several players opened one per player,
		// each counted as watching and sending a heartbeat every 30 s.
		playerAdapter.onReady( function () {
			applyPlayerFeatures( el, playerAdapter );
			if ( ! ( playerAdapter._video instanceof HTMLVideoElement ) && shielded( el ) ) {
				addPlatformShields( el, playerAdapter );
			}
			offerResume( el, playerAdapter );
			startOnFirstPlay( el, videoId, playerAdapter );
		} );
	}

	/**
	 * Offer "Resume from m:ss" where this member stopped, printed by the
	 * server so the offer needs no viewing (Renderer, data-resume-position).
	 * Standard and Strict always; None and Basic only when a lesson's watch
	 * rule measures watching, because only then is a stop point recorded
	 * (Basecamp 10549332499; plain Basic still records nothing).
	 *
	 * @param {HTMLElement} el      Player container.
	 * @param {Object}      adapter Platform adapter.
	 */
	function offerResume( el, adapter ) {
		var target   = el.querySelector( '.ms-player-target' );
		var resumeAt = target ? parseFloat( target.dataset.resumePosition ) || 0 : 0;
		if ( resumeAt > 0 && resumeEnabled( el ) ) {
			showResumePrompt( el, resumeAt, adapter );
		}
	}

	/**
	 * Must this player measure watch time although its level opens no viewing?
	 *
	 * Measuring a lesson's required watch is not protection (Basecamp
	 * 10541776164, 10537102216): at None and Basic a logged-in member's
	 * player records watched time when the lesson sets a % on it
	 * (data-watch-required) or the site's "Watch X% to complete" applies
	 * (data-watch-track, printed by Renderer). Nothing else of Standard is
	 * added: no watermark, no stream limit, no developer-tools detection.
	 *
	 * @param {HTMLElement} el      Player container.
	 * @param {number}      videoId Video ID.
	 * @return {boolean}
	 */
	function measuresWatch( el, videoId ) {
		if ( ! config.isLoggedIn || ! videoId ) return false;
		var target = el.querySelector( '.ms-player-target' );
		return parseInt( el.dataset.watchRequired, 10 ) > 0 || !! ( target && '1' === target.dataset.watchTrack );
	}

	/**
	 * Start the viewing (session) at the first real play, then play.
	 *
	 * Every way a video starts is caught: the player's own play (big Play,
	 * poster, keyboard, a click on the picture all call adapter.play()), a
	 * native <video> play event (autoplay), and for platform iframes their own
	 * play button, seen through adapter.isPlaying() once a second. The video
	 * is held still until the session answers, so it never plays without its
	 * watermark; a player that only measures watch time (el._msTrackingOnly,
	 * None and Basic) has no watermark to wait for and plays at once.
	 *
	 * @param {HTMLElement} el      Player container.
	 * @param {number}      videoId Video ID.
	 * @param {Object}      adapter Player adapter.
	 */
	function startOnFirstPlay( el, videoId, adapter ) {
		var started = false;
		var play = adapter.play;
		var gate = function () {
			if ( ! started ) {
				begin();
				// Only measuring watch time (None, Basic): never held.
				if ( ! el._msTrackingOnly ) return;
			}
			return play.apply( adapter, arguments );
		};
		var begin = function () {
			if ( started ) return;
			started = true;
			clearInterval( el._msFirstPlayWatch );
			if ( adapter.play === gate ) adapter.play = play;
			// None and Basic keep playing while the viewing starts in the
			// background: no watermark waits on it (Free review #7). The
			// tracker counts from where play began (tracker.js startTracking()).
			if ( el._msTrackingOnly ) {
				el._msPlayFrom = adapter.getPosition ? adapter.getPosition() || 0 : 0;
			} else {
				el._msPlayOnStart = true;
				blockPlayback( el, adapter );
			}
			startSession( el, videoId, adapter );
		};

		adapter.play = gate;
		if ( adapter._video ) {
			adapter._video.addEventListener( 'play', begin );
		}
		// A platform player started from inside its own frame. Once a second
		// is enough, and Try again (rebuildPlayer) clears it (Free review #13).
		clearInterval( el._msFirstPlayWatch );
		el._msFirstPlayWatch = setInterval( function () {
			if ( adapter.isPlaying() ) begin();
		}, 1000 );
	}

	function startSession( el, videoId, adapter ) {
		if ( ! videoId ) {
			window.dispatchEvent( new CustomEvent( 'mediashield:player-ready', {
				detail: { el: el, videoId: 0, adapter: adapter },
			} ) );
			return;
		}

		fetch( withEmbedToken( config.restUrl + 'session/start' ), {
			method: 'POST',
			headers: { 'Content-Type': 'application/json', 'X-WP-Nonce': config.nonce },
			// The page it is shown on, for a grant scoped to one page (a free
			// preview lesson): AccessControl::context().
			body: JSON.stringify( el.dataset.msContext ? { video_id: videoId, ms_context: el.dataset.msContext } : { video_id: videoId } ),
		} )
			.then( function ( res ) {
				// Refusals (403, 429) are JSON and handled below; an answer that
				// is not JSON (a 502 page) is a network failure.
				return res.json().catch( function () {
					var failure = new Error( window.mediashieldRequest.networkMessage );
					failure.code = 'network';
					throw failure;
				} ).then( function ( data ) {
					return { status: res.status, data: data || {} };
				} );
			} )
			.then( function ( result ) {
				var status = result.status;
				var data = result.data;

				// Only measuring a lesson's watch rule (None, Basic): a start
				// that fails never holds a video those levels always played.
				if ( el._msTrackingOnly && ! data.session_token ) {
					return;
				}

				// Concurrent-stream limit (HTTP 429) — show the operator-configured
				// message inline so the viewer knows why the player is idle. The
				// REST handler returns the localised text in `data.message`.
				if ( status === 429 || data.code === 'concurrent_limit' ) {
					blockPlayback( el, adapter );
					showErrorOverlay( el, data.message || t( 'concurrentLimit', 'You are playing too many videos at once. Close another video first.' ) );
					window.dispatchEvent( new CustomEvent( 'mediashield:concurrent-limit', {
						bubbles: true,
						detail: { el: el, videoId: videoId, message: data.message },
					} ) );
					return;
				}

				// Handle access-denied responses (403 or error codes).
				if ( status === 403 || data.code === 'access_denied' || data.code === 'login_required' ) {
					var reason = data.code || 'access_denied';
					blockPlayback( el, adapter );

					// Show login overlay for login_required when user is not logged in.
					if ( reason === 'login_required' && ! config.isLoggedIn ) {
						showLoginOverlay( el );
						return;
					}

					showRefusal( el, videoId, reason, data.message, data.data || {} );
					return;
				}

				// Rendered as denied but now allowed (the viewer logged in in
				// another tab): the address is not on this page, so say so.
				if ( ! adapter ) {
					showErrorOverlay( el, t( 'loadFailed', 'This video could not be loaded.' ) );
					return;
				}

				if ( data.session_token ) {
					el._msBlocked = false;
					el.dataset.sessionToken = data.session_token;

					// The member pressed play. A page cached before the resume
					// position was printed on the player still resumes: Play
					// means resume (Basecamp 10545260660).
					var printed = el.querySelector( '.ms-player-target' );
					if ( adapter && printed && undefined === printed.dataset.resumePosition && data.resume_position > 0 && resumeEnabled( el ) && resumeWorthOffering( data.resume_position, adapter.getDuration() ) ) {
						adapter.seekTo( data.resume_position );
					}
					if ( adapter && el._msPlayOnStart ) {
						el._msPlayOnStart = false;
						adapter.play();
					}

					window.dispatchEvent( new CustomEvent( 'mediashield:player-ready', {
						detail: {
							el: el,
							videoId: videoId,
							token: data.session_token,
							resumePosition: data.resume_position,
							watch: data.watch || null,
							watermarkConfig: data.watermark_config,
							// None or Basic measuring a watch rule: no watermark,
							// protection or ads attach (watermark.js, protection.js,
							// ad-breaks.js).
							trackingOnly: !! el._msTrackingOnly,
							video: data.video,
							adapter: adapter,
						},
					} ) );
					return;
				}

				// Any other answer without a session token (a JSON 5xx is what
				// WordPress sends for a fatal in REST) is a failed start: no
				// token means no watermark, so keep the video stopped and say so.
				// The server's own words only when it says the session could
				// not be recorded (a busy database); a fatal's text is not for
				// viewers.
				blockPlayback( el, adapter );
				showErrorOverlay( el, ( data.code === 'mediashield_session_failed' && data.message ) || window.mediashieldRequest.networkMessage, function () {
					startSession( el, videoId, adapter );
				} );
			} )
			.catch( function ( err ) {
				if ( el._msTrackingOnly ) {
					return;
				}
				// No session means no watermark: never leave a protected video
				// playing unmarked. Say why, calmly, keep it stopped until a
				// session starts, and offer a retry (the failure may pass).
				blockPlayback( el, adapter );
				showErrorOverlay( el, window.mediashieldRequest.message( err ), function () {
					startSession( el, videoId, adapter );
				} );
			} );
	}

	// Viewers > Stop playback (tracker.js): pause, and cover the player with a calm line.
	document.addEventListener( 'mediashield:session-ended', function ( e ) {
		var el = e.target;
		if ( el._msAdapter && el._msAdapter.pause ) {
			try { el._msAdapter.pause(); } catch ( err ) { console.warn( 'MediaShield: pause failed', err ); }
		}
		el.querySelectorAll( 'video' ).forEach( function ( v ) { v.pause(); } );
		showErrorOverlay( el, t( 'sessionEnded', 'This video was stopped by the site. Reload the page to watch it again if you still have access.' ) );
	} );

	/**
	 * A member may not watch: the reason and one next step.
	 *
	 * Upstream listeners (custom access integrations) get the denial first
	 * and suppress the built-in overlay with event.preventDefault(), so their
	 * own UI does not sit under a redundant one. Otherwise: the message, then
	 * the course or membership page when the server named one, else "Ask the
	 * site owner for access."
	 *
	 * @param {HTMLElement} el      Player container.
	 * @param {number}      videoId Video ID.
	 * @param {string}      reason  Refusal code.
	 * @param {string}      message Refusal message.
	 * @param {Object}      access  { access_url, access_label }.
	 */
	function showRefusal( el, videoId, reason, message, access ) {
		var ev = new CustomEvent( 'mediashield:access-denied', {
			bubbles: true,
			cancelable: true,
			detail: { el: el, videoId: videoId, reason: reason },
		} );
		if ( ! window.dispatchEvent( ev ) ) return;

		showErrorOverlay( el, message || t( 'accessDenied', 'You do not have access to this video.' ), null, access.access_url ? {} : { sub: t( 'askOwner', 'Ask the site owner for access.' ) } );
		if ( access.access_url ) {
			addOverlayAction( el, access.access_url, access.access_label || t( 'viewCourse', 'View course' ) );
		}
	}

	/**
	 * Stop the player and keep it stopped until a session starts.
	 *
	 * Session start runs when the player is ready, usually before the viewer
	 * presses play, so a one-off pause() did nothing: Space (our shortcut) or
	 * the native controls started the video unmarked behind the message.
	 * el._msBlocked gates the shortcut; a play listener re-pauses a <video>.
	 * startSession() clears it once a session token arrives.
	 *
	 * @param {HTMLElement} el      Player container.
	 * @param {Object}      adapter Player adapter, when there is one.
	 */
	function blockPlayback( el, adapter ) {
		el._msBlocked = true;
		if ( adapter ) adapter.pause();
		var video = el.querySelector( 'video' );
		if ( ! video ) return;
		video.pause();
		if ( ! video._msBlockListener ) {
			video._msBlockListener = true;
			video.addEventListener( 'play', function () {
				if ( el._msBlocked ) video.pause();
			} );
		}
	}

	// ─── Load-failure watchdog ──────────────────────────────────
	//
	// A source that will not play fails in one of two ways, and the viewer
	// must be told either way. Both used to end in the same place: a player
	// that never starts, a clean console, and nothing in the admin to say so.
	// That is how 19 of 26 videos on one site were broken for weeks and
	// reported only as "videos are not playing" (BC#10225483994).
	//
	//   1. It ERRORS. The browser can tell the bytes are not media, fires
	//      `error`, and sets video.error — e.g. an HTML page served where an
	//      mp4 was expected gives MEDIA_ERR_SRC_NOT_SUPPORTED.
	//   2. It HANGS. The browser cannot tell, so it sits in networkState 2
	//      (NETWORK_LOADING) with readyState 0 and duration NaN, and never
	//      fires anything at all.
	//
	// Case 1 is handled immediately, because waiting out a timeout when the
	// browser has already given a verdict just makes the viewer wait longer.
	// Case 2 needs a timeout, generous enough not to fire on a slow
	// connection, and checking for ANY progress (metadata, or bytes buffered)
	// rather than requiring playback to have begun.
	var STALL_TIMEOUT_MS = 15000;

	function watchForLoadFailure( video, target ) {
		var container = target.closest ? target.closest( '.ms-protected-player' ) : null;
		if ( ! container ) return;

		var settled = false;

		function fail() {
			if ( settled ) return;
			settled = true;
			clearTimeout( timer );
			showErrorOverlay( container, t( 'loadFailed', 'This video could not be loaded.' ) );
		}

		var timer = setTimeout( function () {
			if ( settled ) return;

			// HAVE_NOTHING and nothing buffered: no metadata arrived at all.
			var progressed = video.readyState > 0 || ( video.buffered && video.buffered.length > 0 );
			if ( progressed ) {
				settled = true;
				return;
			}

			fail();
		}, STALL_TIMEOUT_MS );

		// The browser reached a verdict: say so now rather than in 15 seconds.
		video.addEventListener( 'error', fail, { once: true } );

		// Any sign of life stands the watchdog down.
		[ 'loadedmetadata', 'loadeddata', 'canplay', 'playing' ].forEach( function ( ev ) {
			video.addEventListener( ev, function () {
				settled = true;
				clearTimeout( timer );
			}, { once: true } );
		} );
	}

	// ─── Playback stall watchdog (single-file sources) ─────────
	//
	// Safari can start a direct MP4 (Bunny's MP4 fallback) and then sit
	// frozen at 0:00: playing, readyState 1, no error event, play() never
	// settles (Basecamp 10506484970). Nothing else notices, so the viewer
	// faces a dead player. After STALL_RECOVER_MS of "playing" with no
	// progress and no usable data, reset the source once at the same time
	// with "Reconnecting…" on screen; if it stalls again, say so and offer
	// Try again. Adaptive streams are left to hls.js, which recovers itself.
	var STALL_RECOVER_MS = 8000;

	function watchForPlaybackStall( video, playerEl, reset ) {
		if ( ! playerEl || 'function' !== typeof reset ) return;

		var lastTime  = -1;
		var stuckFor  = 0;
		var attempts  = 0;
		var tick      = 1000;
		// A new source pauses the element until its metadata arrives; the
		// viewer still wants it to play, so the watch carries on.
		var expecting = false;

		var restart = function () {
			expecting = true;
			// Recovery under way: other failure paths hold their error until
			// it succeeds or this watchdog gives up (showErrorOverlay).
			playerEl.dataset.msRecovering = '1';
			reset();
			var p = video.play();
			if ( p && p.catch ) {
				// ms-silent-ok: play() is not a request; a refusal is the stall this watchdog counts.
				p.catch( function () {} );
			}
		};

		video.addEventListener( 'playing', function () {
			expecting = false;
		} );

		// A source reset (a refreshed address, a reload) pauses the element
		// without a 'pause' event, and the play() queued for after it can be
		// refused, leaving a stopped player with no message. When the video
		// was playing - not paused by the viewer - keep wanting it to play,
		// so the watch below picks it up.
		// Some browsers fire 'pause' as part of the reset itself, just before
		// 'emptied', so a pause only counts as the viewer's once the same
		// task has passed without a reset.
		var playingIntent = false;
		var resetAt       = 0;
		var hasPlayed     = false;
		video.addEventListener( 'play', function () {
			playingIntent = true;
			// Until the first frame moves, a refused or stalled start is
			// this watch's to recover (Safari can refuse twice in a row at
			// 0:00 and then play); hold the generic load error meanwhile.
			if ( ! hasPlayed ) {
				playerEl.dataset.msRecovering = '1';
			}
		} );
		video.addEventListener( 'pause', function () {
			var pausedAt = Date.now();
			setTimeout( function () {
				if ( resetAt < pausedAt ) {
					playingIntent = false;
					// Paused before it ever played (autoplay refused, or the
					// viewer): nothing is being recovered any more.
					if ( ! hasPlayed && ! expecting ) {
						delete playerEl.dataset.msRecovering;
					}
				}
			}, 0 );
		} );
		video.addEventListener( 'emptied', function () {
			resetAt = Date.now();
			if ( playingIntent ) {
				expecting = true;
			}
		} );

		var clearNotice = function () {
			var notice = playerEl.querySelector( '.ms-error-overlay[data-ms-stall]' );
			if ( notice ) notice.remove();
		};

		var timer = setInterval( function () {
			if ( ! document.body.contains( video ) ) {
				clearInterval( timer );
				return;
			}

			var waitingToPlay = ( ! video.paused || expecting ) && ! video.ended;
			var advanced      = video.currentTime > lastTime + 0.05;
			lastTime          = video.currentTime;

			// A reset left it paused with data ready: just carry on playing.
			// If the browser keeps refusing, the count below runs on.
			if ( waitingToPlay && video.paused && video.readyState >= 2 ) {
				var resumed = video.play();
				if ( resumed && resumed.catch ) {
					// ms-silent-ok: play() is not a request; if the browser keeps refusing, the count below runs on.
					resumed.catch( function () {} );
				}
			}

			// HAVE_FUTURE_DATA or better while playing, or the clock moved: it plays.
			if ( ! waitingToPlay || advanced || ( video.readyState >= 3 && ! video.paused ) ) {
				stuckFor = 0;
				if ( advanced ) {
					// Recovered only once the clock moves: Safari reports
					// 'playing' before any frame plays, and a refusal in that
					// gap is still part of this reconnect.
					attempts  = 0;
					hasPlayed = true;
					delete playerEl.dataset.msRecovering;
					clearNotice();
				}
				return;
			}

			stuckFor += tick;
			if ( stuckFor < STALL_RECOVER_MS ) return;
			stuckFor = 0;

			if ( 0 === attempts ) {
				attempts = 1;
				showErrorOverlay( playerEl, t( 'reconnecting', 'Reconnecting…' ) );
				var notice = playerEl.querySelector( '.ms-error-overlay' );
				if ( notice ) notice.setAttribute( 'data-ms-stall', '1' );
				restart();
				return;
			}

			attempts  = 2;
			expecting = false;
			delete playerEl.dataset.msRecovering;
			video.pause();
			showErrorOverlay( playerEl, t( 'loadFailed', 'This video could not be loaded.' ), function () {
				attempts = 0;
				restart();
			} );
		}, tick );
	}

	// ─── Error Overlay (generic) ────────────────────────────────
	//
	// Used for non-recoverable session-start errors: concurrent stream limit,
	// access denied when no upstream listener handles the dispatch, etc. Sits
	// on top of the player container so the viewer can read why the player
	// isn't loading. Single instance per container — repeated calls replace.
	/**
	 * Show a state over the player: what happened, and one next step.
	 *
	 * Every refusal and failure goes through here (Basecamp 10545260568):
	 * the message, an optional second line, a Try again button when the
	 * failure may pass, and for someone who may edit the video (the server
	 * printed data-edit-url) the cause and an Edit video link. A notice, not
	 * a dialog: it never takes focus or traps Tab.
	 *
	 * @param {HTMLElement} el       Player container.
	 * @param {string}      message  What happened.
	 * @param {Function}    [onRetry] Offers Try again when given.
	 * @param {Object}      [extra]   { sub: second line, cause: admin-only cause }.
	 */
	function showErrorOverlay( el, message, onRetry, extra ) {
		extra = extra || {};
		// The stall watchdog is reconnecting: a load or refresh failure seen in
		// the meantime is part of that attempt, not a verdict. Keep showing
		// "Reconnecting…"; the watchdog shows the error itself if it gives up.
		// Only the generic load failure is held: any other message (access
		// denied, unavailable, stream limit) always shows.
		if ( el.dataset && '1' === el.dataset.msRecovering && String( message ) === t( 'loadFailed', 'This video could not be loaded.' ) ) {
			return;
		}

		var existing = el.querySelector( '.ms-error-overlay' );
		if ( existing ) existing.remove();

		var overlay = document.createElement( 'div' );
		overlay.className = 'ms-error-overlay';
		overlay.setAttribute( 'role', 'alert' );
		overlay.setAttribute( 'aria-live', 'polite' );

		var inner = document.createElement( 'div' );
		inner.className = 'ms-error-message';

		var text = document.createElement( 'p' );
		text.className = 'ms-error-title';
		text.textContent = String( message || '' );

		inner.appendChild( text );

		if ( extra.sub ) {
			var sub = document.createElement( 'p' );
			sub.className = 'ms-error-sub';
			sub.textContent = String( extra.sub );
			inner.appendChild( sub );
		}

		// A failure that may pass (a dropped connection, an expired stream
		// address) offers a retry instead of a dead end.
		if ( 'function' === typeof onRetry ) {
			var retry = document.createElement( 'button' );
			retry.type = 'button';
			retry.className = 'ms-error-retry';
			retry.textContent = t( 'retry', 'Try again' );
			retry.addEventListener( 'click', function () {
				overlay.remove();
				onRetry();
			} );
			inner.appendChild( retry );
		}

		addAdminNote( el, inner, extra.cause );

		overlay.appendChild( inner );
		el.appendChild( overlay );
	}

	/**
	 * For someone who may edit the video: the cause, and a link to fix it.
	 *
	 * The server prints data-edit-url only for a user with edit_post on the
	 * video, so viewers never see it.
	 *
	 * @param {HTMLElement} el    Player container.
	 * @param {HTMLElement} inner Message box to add to.
	 * @param {string}      cause What went wrong, '' when not known.
	 */
	function addAdminNote( el, inner, cause ) {
		var editUrl = el.dataset ? el.dataset.editUrl : '';
		if ( ! editUrl ) return;
		var note = document.createElement( 'p' );
		note.className = 'ms-error-admin';
		var label = document.createElement( 'span' );
		label.textContent = t( 'adminNote', 'Only editors see this:' ) + ' ' + ( cause ? String( cause ) + ' ' : '' );
		note.appendChild( label );
		var link = document.createElement( 'a' );
		link.href = editUrl;
		link.textContent = t( 'editVideo', 'Edit video' );
		note.appendChild( link );
		inner.appendChild( note );
	}

	/**
	 * Add a link button under the message of the error overlay on screen.
	 *
	 * @param {HTMLElement} el    Player container.
	 * @param {string}      url   Where it goes.
	 * @param {string}      label Button text.
	 */
	function addOverlayAction( el, url, label ) {
		var inner = el.querySelector( '.ms-error-overlay .ms-error-message' );
		if ( ! inner ) return;
		var link = document.createElement( 'a' );
		link.className = 'ms-error-action';
		link.href = url;
		link.textContent = label;
		inner.insertBefore( link, inner.querySelector( '.ms-error-admin' ) );
	}

	/**
	 * The platform removed the video, made it private or refuses to embed it
	 * (Basecamp 10530930631, 10545260568).
	 *
	 * The viewer reads that the owner has been told and can try again; the
	 * owner also reads the cause. The report lets the Videos list show
	 * "Unavailable at platform"; the server checks with the platform before
	 * it records anything.
	 *
	 * @param {HTMLElement} el       Player container.
	 * @param {string}      code     'removed', 'private', 'not_embeddable' or 'unknown'.
	 * @param {string}      platform Platform name for the cause, e.g. 'YouTube'.
	 */
	function showUnavailable( el, code, platform ) {
		code = code || 'unknown';
		var cause = 'not_embeddable' === code
			? t( 'causeNoEmbed', '%s will not play this video here. It may be private, removed, or not allowed on other sites.' )
			: t( 'causeRemoved', '%s says this video was removed or is private.' );
		showErrorOverlay(
			el,
			t( 'unavailable', 'This video is unavailable.' ),
			function () { rebuildPlayer( el ); },
			{
				sub: t( 'unavailableSub', 'The site owner has been told. Please try again later.' ),
				cause: cause.replace( '%s', platform || t( 'thePlatform', 'The video platform' ) ),
			}
		);
		// Opaque, so the host's own error text does not show through.
		var overlay = el.querySelector( '.ms-error-overlay' );
		if ( overlay ) overlay.classList.add( 'ms-error-overlay--solid' );

		// A beacon: nothing waits on the answer, and the viewer's screen is
		// the same whatever the server decides. The nonce rides in the URL so
		// a logged-in editor's report counts as theirs.
		var videoId = parseInt( el.dataset.videoId, 10 ) || 0;
		if ( videoId && config.restUrl && navigator.sendBeacon && ! el._msReported ) {
			el._msReported = true;
			var reportUrl = config.restUrl + 'videos/' + videoId + '/unavailable';
			reportUrl += ( reportUrl.indexOf( '?' ) > -1 ? '&' : '?' ) + '_wpnonce=' + encodeURIComponent( config.nonce || '' );
			navigator.sendBeacon( reportUrl, new Blob( [ JSON.stringify( { code: code } ) ], { type: 'application/json' } ) );
		}
	}

	/**
	 * Start a player again from the markup the page printed (Try again).
	 *
	 * @param {HTMLElement} el Player container.
	 */
	function rebuildPlayer( el ) {
		clearInterval( el._msFirstPlayWatch );
		clearInterval( el._msShieldWatch );
		el.classList.remove( 'ms-shield-paused', 'ms-shield-ended' );
		Array.prototype.forEach.call( el.querySelectorAll( '.ms-shield' ), function ( node ) { node.remove(); } );
		if ( el._msAdapter && el._msAdapter.destroy ) {
			try { el._msAdapter.destroy(); } catch ( e ) {}
		}
		el._msAdapter = null;
		var fresh = el._msTarget ? el._msTarget.cloneNode( true ) : null;
		if ( ! fresh ) {
			window.location.reload();
			return;
		}
		// The platform swapped its iframe in for the target; put the target back.
		Array.prototype.forEach.call( el.children, function ( child ) {
			if ( child.matches( '.ms-player-target, iframe, .ms-iframe-poster, .ms-error-overlay' ) ) {
				child.remove();
			}
		} );
		el.insertBefore( fresh, el.firstChild );
		delete el.dataset.msInitialized;
		initPlayer( el );
	}

	// ─── Login Overlay ───────────────────────────────────────────

	function showLoginOverlay( el ) {
		var overlay = document.createElement( 'div' );
		overlay.className = 'ms-login-overlay';
		// A notice in the player, shown on page load, not a dialog the
		// viewer opened: it neither takes focus nor traps Tab, so a page with
		// videos below the fold opens at the top (it jumped to the last
		// player's Log In link). The link stays in the normal Tab order.
		overlay.setAttribute( 'role', 'region' );
		// Screen-reader label mirrors the admin-configured overlay text so it
		// stays in sync with the visible message (not a separate hardcoded key).
		overlay.setAttribute( 'aria-label', t( 'loginOverlay', 'Login required' ) );

		// The video's poster behind the message, darkened so the text stays
		// readable, instead of an empty black box.
		var posterTarget = el.querySelector( '.ms-player-target' );
		var poster = posterTarget ? posterTarget.dataset.poster : '';
		if ( poster ) {
			overlay.style.backgroundImage = 'linear-gradient(rgba(0,0,0,.7),rgba(0,0,0,.7)),url("' + poster.replace( /"/g, '%22' ) + '")';
		}

		var message = document.createElement( 'div' );
		message.className = 'ms-login-message';

		// A lock and the video's title, so the wall says what is behind it
		// (UX test MSUX-07). The title is printed by the server (data-title).
		var lock = document.createElement( 'span' );
		lock.className = 'ms-login-lock';
		setIcon( lock, 'lock', 28 );
		message.appendChild( lock );
		if ( el.dataset.title ) {
			var heading = document.createElement( 'p' );
			heading.className = 'ms-login-title';
			heading.textContent = el.dataset.title;
			message.appendChild( heading );
		}

		var text = document.createElement( 'p' );
		text.textContent = t( 'loginOverlay', 'Please log in to watch this video.' );

		var link = document.createElement( 'a' );
		link.href = config.loginUrl || '/wp-login.php';
		link.className = 'ms-login-button';
		link.textContent = t( 'loginButton', 'Log in' );

		// Who it is for, so the viewer knows logging in is the way in.
		var sub = document.createElement( 'p' );
		sub.className = 'ms-login-sub';
		sub.textContent = t( 'loginSub', 'Already a member? Log in to continue.' );

		message.appendChild( text );
		message.appendChild( sub );
		message.appendChild( link );
		overlay.appendChild( message );
		el.appendChild( overlay );
	}

	// ─── Resume Prompt ───────────────────────────────────────────

	/**
	 * Is a stopping point worth offering to resume from?
	 *
	 * Only between 10 seconds in and 95% of the length: a viewer who stopped
	 * 3 seconds in, or who finished, starts from the top (Basecamp
	 * 10530930523). On a short video the floor is a tenth of it, at least
	 * 3 seconds: half of an 18 s clip was never offered (UX test MSUX-03).
	 * With no known length only the 10 second floor applies.
	 *
	 * @param {number} position Seconds where the viewer stopped.
	 * @param {number} duration Video length in seconds, 0 when unknown.
	 * @return {boolean}
	 */
	function resumeWorthOffering( position, duration ) {
		var known = duration > 0;
		var floor = known ? Math.min( 10, Math.max( 3, duration * 0.1 ) ) : 10;
		if ( ! ( position >= floor ) ) return false;
		return ! known || position < duration * 0.95;
	}

	/**
	 * "Resume from 4:12 · Start over", above the control bar (Basecamp 10545260660).
	 *
	 * Play means resume: the big Play, the poster, the keyboard and the
	 * platform's own play button all continue from the saved position. The
	 * chip stays until the member picks: Resume, Start over, or Play.
	 *
	 * @param {HTMLElement} el       Player container.
	 * @param {number}      position Saved position in seconds.
	 * @param {Object}      adapter  Player adapter.
	 */
	function showResumePrompt( el, position, adapter ) {
		var target = el.querySelector( '.ms-player-target' );
		var duration = adapter.getDuration() || parseFloat( target ? target.dataset.duration : 0 ) || 0;
		if ( ! resumeWorthOffering( position, duration ) ) return;

		var label = t( 'resumeFrom', 'Resume from %s' ).replace( '%s', clock( position ) );
		var pending = true;
		var watch = null;
		var play = adapter.play;
		var big = el.querySelector( '.ms-bigplay' );
		var cover = el.querySelector( '.ms-iframe-poster' );
		var labels = [];

		var chip = document.createElement( 'div' );
		chip.className = 'ms-resume-chip';

		var go = document.createElement( 'button' );
		go.type = 'button';
		go.className = 'ms-resume-chip__go';
		go.textContent = label;

		var over = document.createElement( 'button' );
		over.type = 'button';
		over.className = 'ms-resume-chip__over';
		over.textContent = t( 'startOver', 'Start over' );

		var resumePlay = function () {
			if ( pending ) {
				done();
				adapter.seekTo( position );
			}
			return play.apply( adapter, arguments );
		};
		var done = function () {
			pending = false;
			clearInterval( watch );
			// Only our own wrapper: the first-play gate may sit on top of it.
			if ( adapter.play === resumePlay ) adapter.play = play;
			labels.forEach( function ( pair ) { pair[ 0 ].setAttribute( 'aria-label', pair[ 1 ] ); } );
			el.classList.remove( 'ms-has-resume' );
			if ( chip.parentNode ) chip.remove();
		};

		// Every play while the choice is open starts at the saved position.
		adapter.play = resumePlay;

		go.addEventListener( 'click', function () { adapter.play(); } );
		over.addEventListener( 'click', function () {
			done();
			adapter.seekTo( 0 );
			adapter.play();
		} );

		chip.appendChild( go );
		chip.appendChild( over );

		// The big Play and the poster say what they do.
		[ big, cover ].forEach( function ( button ) {
			if ( ! button ) return;
			labels.push( [ button, button.getAttribute( 'aria-label' ) || '' ] );
			button.setAttribute( 'aria-label', label );
		} );

		// Above MediaShield's control bar when there is one; platform players
		// keep their own bar in the bottom 52px, which the CSS default clears.
		var bar = el.querySelector( '.ms-controls' );
		if ( bar && bar.offsetHeight ) {
			chip.style.bottom = ( bar.offsetHeight + 8 ) + 'px';
		} else if ( cover && ! cover.classList.contains( 'ms-iframe-poster--clear' ) ) {
			// A Featured Image poster hides the platform's bar until play: sit
			// low, clear of the poster's play mark (a phone player is only
			// 186px tall). A clear cover shows the platform's bar through it,
			// so the default height above that bar stays (Basecamp 10611676521).
			chip.classList.add( 'ms-resume-chip--low' );
		}
		el.appendChild( chip );
		el.classList.add( 'ms-has-resume' );

		// Started some other way (the platform's own button inside its iframe,
		// autoplay): jump to the saved position once it plays.
		watch = setInterval( function () {
			if ( pending && adapter.isPlaying() ) {
				done();
				if ( adapter.getPosition() < position - 2 ) adapter.seekTo( position );
			}
		}, 250 );
	}

	// ─── Custom Fullscreen ───────────────────────────────────────

	// Delegated, so a player added after page load (a playlist switching
	// video) gets a working button without being wired up one by one.
	function initFullscreenButtons() {
		document.addEventListener( 'click', function ( e ) {
			var btn = e.target.closest ? e.target.closest( '.ms-fullscreen-btn' ) : null;
			var container = btn ? btn.closest( '.ms-protected-player' ) : null;
			if ( ! container ) return;

			toggleFullscreen( container );
		} );

		// Last guard for any other way into native fullscreen (a browser that
		// ignores controlsList, a context menu, another script): a bare
		// protected <video> is never left fullscreen, because it shows no
		// watermark. Swapping to the player is refused without a fresh user
		// gesture, so it exits; the player's own button still works.
		document.addEventListener( 'fullscreenchange', function () {
			var fs = document.fullscreenElement;
			if ( fs && 'VIDEO' === fs.tagName && fs.closest( '.ms-protected-player' ) ) {
				document.exitFullscreen().catch( function () {} );
			}
		} );
	}

	// A player about to be removed from the page: release what its adapter holds.
	window.addEventListener( 'mediashield:player-destroy', function ( e ) {
		var adapter = e.detail && e.detail.el && e.detail.el._msAdapter;
		if ( adapter && adapter.destroy ) {
			try { adapter.destroy(); } catch ( err ) {} // eslint-disable-line no-empty
		}
	} );

	// ─── Dynamic Embed Observer ──────────────────────────────────

	function observeDynamicEmbeds() {
		var observer = new MutationObserver( function ( mutations ) {
			mutations.forEach( function ( mutation ) {
				mutation.addedNodes.forEach( function ( node ) {
					if ( node.nodeType !== 1 ) return;
					if ( node.classList && node.classList.contains( 'ms-protected-player' ) ) {
						initPlayer( node );
					}
					var nested = node.querySelectorAll ? node.querySelectorAll( '.ms-protected-player' ) : [];
					nested.forEach( initPlayer );
				} );
			} );
		} );

		observer.observe( document.body, { childList: true, subtree: true } );
	}

	// ─── Boot ────────────────────────────────────────────────────

	if ( document.readyState === 'loading' ) {
		document.addEventListener( 'DOMContentLoaded', function () {
			init();
			initFullscreenButtons();
		} );
	} else {
		init();
		initFullscreenButtons();
	}
})();
