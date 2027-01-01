/**
 * MediaShield — video edit screen meta-box behavior.
 *
 * Extracted from inline <script> blocks in CPT\VideoPostType so the markup
 * carries no inline scripts or onclick handlers (ux-foundation BLOCK gate F2).
 * Platform labels are passed in via wp_localize_script as mediashieldVideoAdmin.
 */
( function () {
	'use strict';

	var data = window.mediashieldVideoAdmin || {};
	var labels = data.labels || {};
	var pullZones = data.bunnyPullZones || {};

	// 1) Auto-detect the platform + video id from the source URL.
	var urlField = document.getElementById( 'ms-video-url' );
	var platformField = document.getElementById( 'ms-platform' );
	var videoIdField = document.getElementById( 'ms-platform-video-id' );
	var platformRow = document.getElementById( 'ms-detected-platform-row' );
	var platformLabel = document.getElementById( 'ms-detected-platform-label' );
	var note = document.getElementById( 'ms-detect-note' );

	var patterns = {
		youtube: [ /(?:youtube\.com\/watch\?v=|youtu\.be\/|youtube\.com\/embed\/)([a-zA-Z0-9_-]{11})/ ],
		vimeo: [ /(?:vimeo\.com\/|player\.vimeo\.com\/video\/)(\d+)/ ],
		wistia: [ /(?:wistia\.com\/medias\/|fast\.wistia\.net\/embed\/iframe\/)([a-z0-9]+)/ ],
		bunny: [
			// Mirrors Platforms::bunny_from_url() in PHP, which re-derives and
			// stores the canonical shape on save; this only drives the label.
			/(?:(?:iframe|player)\.mediadelivery\.net|video\.bunnycdn\.com)\/(?:embed|play)\/\d+\/([a-f0-9-]{36})/i,
			// The Bunny dashboard URL — what you get by copying the address bar
			// while looking at a video in Bunny Stream. It is the single most
			// common thing a customer pastes, and it used to match nothing and
			// fall through to "Self-hosted" with an empty video id, producing a
			// player that hung forever (BC#10225483994). The last path segment
			// is the video GUID, the same shape the working records carry.
			/dash\.bunny\.net\/stream\/\d+\/library\/(?!collections\b)([a-f0-9-]{36})/,
		],
	};

	// Known hosts we can recognise but cannot play from. Matching one of these
	// means "we understood you and this specific URL is not playable", which is
	// a different answer from "unknown URL, assuming self-hosted" — and the one
	// the operator can act on.
	var unplayable = [
		{
			re: /dash\.bunny\.net\/stream\/\d+\/library\/collections\//,
			// A collection is a folder of videos. Its GUID is not a video GUID,
			// so extracting it would save a confidently wrong id — the same
			// silent-bad-data failure this fix exists to end, in a new place.
			msg: labels.bunnyCollection,
		},
		{
			re: /dash\.bunny\.net\//,
			msg: labels.bunnyDashboard,
		},
	];

	if ( urlField && platformField && videoIdField && platformRow && platformLabel ) {
		urlField.addEventListener( 'input', function () {
			var url = this.value.trim();
			var detected = 'self';
			var vid = '';

			for ( var p in patterns ) {
				for ( var i = 0; i < patterns[ p ].length; i++ ) {
					var m = url.match( patterns[ p ][ i ] );
					if ( m ) {
						detected = p;
						vid = m[ 1 ];
						break;
					}
				}
				if ( vid ) {
					break;
				}
			}

			// A pull-zone file (vz-xxxx.b-cdn.net/{guid}/...) names no library,
			// so it is Bunny only when the host is one of this site's connected
			// pull zones - the same map Platforms::bunny_from_url() reads.
			if ( ! vid ) {
				var zone = url.match( /^https?:\/\/([^\/?#]+)\/([a-f0-9-]{36})(?:[\/?#]|$)/i );
				if ( zone && pullZones[ zone[ 1 ].toLowerCase() ] ) {
					detected = 'bunny';
					vid = zone[ 2 ].toLowerCase();
				}
			}

			platformField.value = detected;
			videoIdField.value = vid;
			platformLabel.textContent = ( labels[ detected ] || detected ) + ( vid ? ' (' + vid + ')' : '' );
			platformRow.style.display = url ? '' : 'none';

			// Say what happened. "Self-hosted" on its own reads like a
			// successful detection even when it is really "no idea".
			if ( note ) {
				var message = '';

				// Only when detection did NOT produce a usable id. A dashboard URL
				// we successfully read the video GUID out of is a success, and
				// warning about it anyway would train operators to ignore the
				// notice — which is how the silent version of this bug survived.
				if ( url && ! vid ) {
					for ( var u = 0; u < unplayable.length; u++ ) {
						if ( unplayable[ u ].re.test( url ) ) {
							message = unplayable[ u ].msg || '';
							break;
						}
					}

					if ( ! message && /\.b-cdn\.net\//i.test( url ) ) {
						message = labels.bunnyStreamFile || '';
					}

					if ( ! message && 'self' === detected && ! /\.(mp4|webm|ogg|ogv|mov|m4v|m3u8|mpd)(\?|#|$)/i.test( url ) && ! /mediashield\/v1\/stream\//.test( url ) ) {
						// Not a link MediaShield can play. The server refuses to
						// save it (Platforms::recognise()); say so now, with what
						// to use instead (Basecamp 10545260436).
						message = labels.unrecognised || '';
					}
				}

				note.textContent = message;
				note.style.display = message ? '' : 'none';
			}
		} );
	}

	// 1b) Upload a video file straight from this screen.
	//
	// "Add New Video" was URL-paste only, so self-hosting meant uploading
	// through the Media Library separately and pasting the URL back - the one
	// thing a buyer tries first, and the one thing the screen could not do
	// (BC#10143668243). The REST route and driver behind this already existed
	// and were already exercised by Pro's frontend upload form; nothing in the
	// admin was calling them.
	//
	// XMLHttpRequest rather than fetch() because it is the only one of the two
	// that reports upload progress, and a large video with no progress bar looks
	// indistinguishable from a page that has hung.
	var fileField = document.getElementById( 'ms-video-file' );
	var uploadBtn = document.getElementById( 'ms-upload-btn' );
	var uploadBar = document.getElementById( 'ms-upload-progress' );
	var uploadWrap = document.getElementById( 'ms-upload-progress-wrap' );
	var uploadPct = document.getElementById( 'ms-upload-pct' );
	var uploadMsg = document.getElementById( 'ms-upload-status' );

	if ( fileField && uploadBtn && uploadBar && uploadMsg ) {
		// True from the moment a request starts until it finishes or fails.
		// Every control checks it: in Chrome a disabled file input still
		// takes a file dropped or set on it and fires `change`, which used to
		// re-enable Upload mid-upload, and a second click then created a
		// second (orphaned, billed) Bunny video (Basecamp 10530929713).
		var busy = false;

		var fill = function ( template, values ) {
			var i = 0;
			return String( template || '' ).replace( /%(\d+\$)?s/g, function ( m, pos ) {
				var idx = pos ? parseInt( pos, 10 ) - 1 : i++;
				return values[ idx ] !== undefined ? values[ idx ] : '';
			} );
		};

		var sizeLabel = function ( bytes ) {
			var mb = bytes / ( 1024 * 1024 );
			return ( mb >= 10 ? Math.round( mb ) : Math.round( mb * 10 ) / 10 ) + ' MB';
		};

		// The file is over the server's limit: say so with both numbers and
		// what to do, and send nothing.
		var tooLarge = function ( file ) {
			var max = parseInt( data.maxUploadBytes, 10 ) || 0;
			if ( ! max || file.size <= max ) {
				return false;
			}
			uploadMsg.textContent = fill( labels.tooLarge, [ sizeLabel( file.size ), data.maxUploadLabel || sizeLabel( max ) ] ) + ' ';
			if ( 'bunny' === data.uploadDriver && data.browseUrl ) {
				var link = document.createElement( 'a' );
				link.href = data.browseUrl;
				link.textContent = labels.tooLargeBunny || '';
				uploadMsg.appendChild( link );
			} else {
				uploadMsg.appendChild( document.createTextNode( labels.tooLargeOther || '' ) );
			}
			return true;
		};

		var showProgress = function ( pct ) {
			if ( uploadWrap ) {
				uploadWrap.hidden = false;
			}
			if ( null === pct ) {
				// Indeterminate: the site is handing the file to the platform
				// and cannot report how far that has got.
				uploadBar.removeAttribute( 'value' );
				if ( uploadPct ) {
					uploadPct.textContent = '';
				}
				return;
			}
			uploadBar.value = pct;
			if ( uploadPct ) {
				uploadPct.textContent = pct + '%';
			}
		};

		fileField.addEventListener( 'change', function () {
			if ( busy ) {
				return;
			}
			uploadMsg.textContent = '';
			var file = this.files.length ? this.files[ 0 ] : null;
			uploadBtn.disabled = ! file || tooLarge( file );
		} );

		// An uploaded file's poster: its frame at one second (or a tenth of a
		// short clip), drawn from the file still in the browser and saved as
		// the video's featured image, unless the owner set one (MSUX-11).
		// Best effort: any failure leaves the video without a poster.
		var root = String( data.restUrl || '/wp-json/mediashield/v1/' ).replace( /mediashield\/v1\/?$/, '' );
		var posterId = function () {
			var thumb = document.getElementById( '_thumbnail_id' ); // Core redraws the box, so look it up each time.
			return thumb ? Math.max( 0, parseInt( thumb.value, 10 ) || 0 ) : 0;
		};
		var api = function ( path, options ) {
			options.credentials = 'same-origin';
			options.headers = Object.assign( { 'X-WP-Nonce': data.nonce || '' }, options.headers );
			return fetch( root + path, options ).then( function ( r ) {
				return window.mediashieldRequest.readJSON( r );
			} );
		};
		var capturePoster = function ( file, name ) {
			if ( ! window.URL || ! window.fetch || ! data.postId ) {
				return;
			}
			var old = posterId();
			if ( ! old ) {
				drawPoster( file, name, 0 );
				return;
			}
			// Only the picture MediaShield made for this video makes way for the new file's.
			api( 'wp/v2/media/' + old, { method: 'GET' } )
				.then( function ( media ) {
					if ( media && media.meta && media.meta._ms_platform_poster && Number( media.post ) === Number( data.postId ) ) {
						drawPoster( file, name, old );
					}
				} )
				.catch( function () {} ); // ms-silent-ok: cannot tell whose picture it is, so it stays.
		};
		var drawPoster = function ( file, name, old ) {
			var src = URL.createObjectURL( file );
			var video = document.createElement( 'video' );
			video.muted = true;
			video.preload = 'auto';
			video.playsInline = true;
			video.addEventListener( 'error', function () {
				URL.revokeObjectURL( src );
			} );
			video.addEventListener( 'loadeddata', function () {
				video.currentTime = Math.min( 1, ( video.duration || 2 ) / 10 );
			}, { once: true } );
			video.addEventListener( 'seeked', function () {
				var w = video.videoWidth;
				var h = video.videoHeight;
				if ( ! w || ! h ) {
					URL.revokeObjectURL( src );
					return;
				}
				var scale = Math.min( 1, 1280 / w );
				var canvas = document.createElement( 'canvas' );
				canvas.width = Math.round( w * scale );
				canvas.height = Math.round( h * scale );
				canvas.getContext( '2d' ).drawImage( video, 0, 0, canvas.width, canvas.height );
				URL.revokeObjectURL( src );
				canvas.toBlob( function ( blob ) {
					if ( ! blob ) {
						return;
					}
					var body = new FormData();
					body.append( 'file', blob, String( name || 'video' ).replace( /\.[^.]+$/, '' ) + '-poster.jpg' );
					body.append( 'post', String( data.postId ) );
					// MediaShield made this poster, so it goes when the video is deleted.
					body.append( 'meta[_ms_platform_poster]', '1' );
					api( 'wp/v2/media', { method: 'POST', body: body } )
						.then( function ( media ) {
							if ( ! media || ! media.id ) {
								return;
							}
							// The owner picked or removed a picture meanwhile: theirs stands.
							if ( posterId() !== old ) {
								return api( 'wp/v2/media/' + media.id + '?force=true', { method: 'DELETE' } );
							}
							// The edit form posts _thumbnail_id on save; keep it in step.
							var thumb = document.getElementById( '_thumbnail_id' );
							if ( thumb ) {
								thumb.value = String( media.id );
							}
							// Core's own redraw of the Featured image box.
							if ( window.wp && window.wp.media && window.wp.media.featuredImage ) {
								window.wp.media.featuredImage.set( media.id );
							}
							return api( 'wp/v2/mediashield-videos/' + data.postId, {
								method: 'POST',
								headers: { 'Content-Type': 'application/json' },
								body: JSON.stringify( { featured_media: media.id } ),
							} );
						} )
						.catch( function ( err ) {
							// The video is uploaded; only the poster failed. Say so and why.
							uploadMsg.appendChild( document.createTextNode( ' ' + ( labels.posterFailed || '' ) + ' ' + window.mediashieldRequest.message( err ) ) );
						} );
				}, 'image/jpeg', 0.85 );
			}, { once: true } );
			video.src = src;
		};

		// done (optional) runs only after a successful upload.
		var startUpload = function ( done ) {
			if ( busy || ! fileField.files.length ) {
				return;
			}

			var file = fileField.files[ 0 ];
			if ( tooLarge( file ) ) {
				uploadBtn.disabled = true;
				return;
			}

			var form = new FormData();
			form.append( 'file', file );
			// Fill in the video being edited instead of creating a second one.
			form.append( 'video_id', String( data.postId || 0 ) );

			var titleField = document.getElementById( 'title' );
			if ( titleField && titleField.value ) {
				form.append( 'title', titleField.value );
			}

			var xhr = new XMLHttpRequest();
			xhr.open( 'POST', ( data.restUrl || '/wp-json/mediashield/v1/' ) + 'upload/init' );
			xhr.setRequestHeader( 'X-WP-Nonce', data.nonce || '' );

			busy = true;
			uploadBtn.disabled = true;
			fileField.disabled = true;
			showProgress( 0 );
			uploadMsg.textContent = fill( labels.uploadSending, [ '0%' ] );

			xhr.upload.addEventListener( 'progress', function ( e ) {
				if ( ! e.lengthComputable ) {
					return;
				}
				var pct = Math.min( 100, Math.floor( ( e.loaded / e.total ) * 100 ) );
				showProgress( pct );
				uploadMsg.textContent = fill( labels.uploadSending, [ pct + '%' ] );
			} );

			// Every byte reached the site; the server now sends it on to the
			// target, which on a large file takes minutes. Say where it is.
			xhr.upload.addEventListener( 'load', function () {
				if ( 'self_hosted' === data.uploadDriver ) {
					return;
				}
				showProgress( null );
				uploadMsg.textContent = fill( labels.uploadHandoff, [ data.uploadTarget || '' ] );
			} );

			var finish = function () {
				busy = false;
				uploadBtn.disabled = ! fileField.files.length;
				fileField.disabled = false;
				if ( uploadWrap ) {
					uploadWrap.hidden = true;
				}
			};

			xhr.addEventListener( 'load', function () {
				finish();

				var body = null;
				try {
					body = JSON.parse( xhr.responseText );
				} catch ( err ) {
					body = null;
				}

				if ( xhr.status < 200 || xhr.status >= 300 || ! body ) {
					// Show the server's own reason. A bare "upload failed" sends
					// the owner hunting for a cause the response already named -
					// wrong file type, too large, no permission. An answer that
					// is not JSON (a 502 page) gets the calm network sentence,
					// not "Upload failed: 502".
					var failure = body || { code: 'invalid_json' };
					if ( ! body ) {
						failure.code = 'invalid_json';
					}
					uploadMsg.textContent = ( labels.uploadFailed || 'Upload failed:' ) + ' ' +
						window.mediashieldRequest.message( failure );
					return;
				}

				// Reflect the result in the fields the operator can see, so the
				// screen agrees with what was just stored rather than needing a
				// reload to tell the truth.
				// A file this site holds shows by its name; its internal
				// /stream/ address never goes in the field (MSUX-09). The field
				// stays empty and the held-file marker keeps the file on save,
				// as on the screen shown after a reload.
				var heldName = 'self' === body.platform && body.file_name ? body.file_name : '';
				if ( urlField && heldName ) {
					urlField.value = '';
					var postForm = urlField.form;
					if ( postForm && ! postForm.querySelector( 'input[name="_ms_source_held"]' ) ) {
						var held = document.createElement( 'input' );
						held.type = 'hidden';
						held.name = '_ms_source_held';
						held.value = '1';
						postForm.appendChild( held );
					}
				} else if ( urlField && body.embed_url ) {
					urlField.value = body.embed_url;
				}
				// The driver the server chose - Pro's default upload target may
				// be Bunny or Vimeo, not this site.
				var uploaded = body.platform || 'self';
				if ( platformField ) {
					platformField.value = uploaded;
				}
				if ( videoIdField && body.platform_video_id ) {
					videoIdField.value = body.platform_video_id;
				}
				// The length read from the file; left at 0 the next save
				// would have overwritten it.
				var durationField = document.getElementById( 'ms-duration' );
				if ( durationField && parseInt( body.duration, 10 ) > 0 ) {
					durationField.value = String( parseInt( body.duration, 10 ) );
				}
				if ( platformLabel ) {
					platformLabel.textContent = labels[ uploaded ] || uploaded;
				}
				if ( platformRow ) {
					platformRow.style.display = '';
				}
				if ( note ) {
					note.textContent = '';
					note.style.display = 'none';
				}

				uploadMsg.textContent = heldName
					? ( labels.uploadedFile || 'Uploaded file:' ) + ' ' + heldName
					: ( labels.uploadDone || 'Uploaded.' );
				if ( heldName ) {
					capturePoster( file, heldName );
				}
				// The file is stored now; clear it so a later save does not
				// upload it a second time.
				fileField.value = '';
				uploadBtn.disabled = true;
				if ( done ) {
					done();
				}
			} );

			var failed = function () {
				finish();
				uploadMsg.textContent = ( labels.uploadFailed || 'Upload failed:' ) + ' ' + window.mediashieldRequest.message( { code: 'network' } );
			};
			xhr.addEventListener( 'error', failed );
			xhr.addEventListener( 'abort', failed );
			xhr.addEventListener( 'timeout', failed );

			xhr.send( form );
		};

		uploadBtn.addEventListener( 'click', function () {
			startUpload( null );
		} );

		// Pressing Publish or Update with a file chosen but not uploaded used to
		// save an empty video with no warning. Upload first, then save with the
		// same button the owner pressed.
		var postForm = fileField.form;
		if ( postForm ) {
			postForm.addEventListener( 'submit', function ( e ) {
				if ( busy ) {
					// Already uploading; saving now would store an empty video.
					e.preventDefault();
					return;
				}
				if ( ! fileField.files.length ) {
					return;
				}
				e.preventDefault();
				var submitter = e.submitter || null;
				startUpload( function () {
					if ( postForm.requestSubmit ) {
						postForm.requestSubmit( submitter );
					} else {
						postForm.submit();
					}
				} );
			} );
		}
	}

	// 2) Copy-to-clipboard buttons (replaces inline onclick + script).
	document.querySelectorAll( '.ms-embed-copy-btn' ).forEach( function ( btn ) {
		btn.addEventListener( 'click', function () {
			var input = document.getElementById( btn.dataset.copy );
			if ( ! input ) {
				return;
			}
			input.select();
			navigator.clipboard.writeText( input.value ).then( function () {
				// .copied swaps the clipboard icon for the check icon via CSS.
				btn.classList.add( 'copied' );
				setTimeout( function () {
					btn.classList.remove( 'copied' );
				}, 2000 );
			} );
		} );
	} );

	// Select the field contents on focus/click (replaces inline onclick="this.select()").
	document.querySelectorAll( '.ms-embed-input' ).forEach( function ( input ) {
		var selectAll = function () {
			input.select();
		};
		input.addEventListener( 'focus', selectAll );
		input.addEventListener( 'click', selectAll );
	} );

	// 3) Toggle end-screen fields when the end-screen option changes.
	var endscreenSelect = document.querySelector( 'select[name="_ms_player_endscreen"]' );
	var endscreenFields = document.getElementById( 'ms-endscreen-fields' );
	if ( endscreenSelect && endscreenFields ) {
		endscreenSelect.addEventListener( 'change', function () {
			endscreenFields.style.display = this.value === 'on' ? '' : 'none';
		} );
	}

	// Tags: suggestions for the tag being typed after a comma. A datalist
	// matches the whole field, so after "one, t" nothing matched and only the
	// first tag could be picked (Basecamp 10536871245). Each suggestion keeps
	// what is already typed and offers only tags not typed yet.
	var tagsField = document.getElementById( 'ms-add-tags' );
	var tagsList  = document.getElementById( 'ms-tag-names' );
	if ( tagsField && tagsList ) {
		var tagNames = Array.prototype.map.call( tagsList.options, function ( o ) { return o.value; } );
		tagsField.addEventListener( 'input', function () {
			var value  = tagsField.value;
			var cut    = value.lastIndexOf( ',' );
			// What is typed up to the tag being written, spaces after the comma
			// included, so each suggestion starts with exactly the typed text.
			var prefix = cut === -1 ? '' : value.slice( 0, cut + 1 ) + value.slice( cut + 1 ).match( /^\s*/ )[ 0 ];
			var typed  = value.slice( 0, cut === -1 ? 0 : cut ).split( ',' ).map( function ( t ) {
				return t.trim().toLowerCase();
			} );
			while ( tagsList.firstChild ) {
				tagsList.removeChild( tagsList.firstChild );
			}
			tagNames.forEach( function ( name ) {
				if ( typed.indexOf( name.toLowerCase() ) !== -1 ) {
					return;
				}
				var option   = document.createElement( 'option' );
				option.value = prefix + name;
				tagsList.appendChild( option );
			} );
		} );
	}
} )();

// The chosen protection level's words under the select (Protection::levels()).
( function () {
	'use strict';

	var select = document.getElementById( 'ms-protection-level' );
	var summary = document.getElementById( 'ms-protection-summary' );
	if ( ! select || ! summary ) {
		return;
	}
	select.addEventListener( 'change', function () {
		var option = select.options[ select.selectedIndex ];
		summary.textContent = option ? option.getAttribute( 'data-summary' ) || '' : '';
	} );
}() );
