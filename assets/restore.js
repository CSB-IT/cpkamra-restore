/**
 * cpKamra Restore: follows a job on the Restore screen
 * (includes/Admin/JobView.php). Asks GET cpkamra/v1/job/<id> every few
 * seconds, says what changed with wp.a11y.speak, and loads the page again
 * once the job has ended: the page shows the result. Its texts come
 * translated from the page (cpkamraRestore.text).
 *
 * A restore puts the site into maintenance (503) and can end the login, so an
 * error is a normal answer here. What it means is read from its status only,
 * never from its body: a 503 can be JSON, a page or plain text.
 */
( function ( root ) {
	'use strict';

	/**
	 * What a rejection of wp.apiFetch means: 'loggedOut', 'maintenance',
	 * 'unclear' (most likely the maintenance) or 'retry'.
	 *
	 * After a logout WordPress 5.3 to 6.8 reject with the answer to their
	 * question for a new nonce: a Response with the status 400. Since 6.9 it
	 * is the first error, with its status in data. Before 6.9 a body that is
	 * no JSON gives an error without any status.
	 */
	function meaning( err ) {
		var status = 0;
		if ( err && typeof err === 'object' ) {
			status = Number( err.status || ( err.data && err.data.status ) ) || 0;
			if ( 'rest_cookie_invalid_nonce' === err.code || ( 400 === status && ! err.code ) ) {
				status = 401;
			}
		}
		if ( 401 === status || 403 === status ) {
			return 'loggedOut';
		}
		if ( 503 === status ) {
			return 'maintenance';
		}
		return err && 'invalid_json' === err.code && ! status ? 'unclear' : 'retry';
	}

	var cfg = root.cpkamraRestore;
	var doc = root.document;
	var wp = root.wp;
	var NEXT = 4000, LATER = 8000, LOST = 5 * 60 * 1000;

	function speak( text, how ) {
		if ( wp && wp.a11y && wp.a11y.speak ) {
			wp.a11y.speak( text, how );
		}
	}

	function start() {
		var result = doc.getElementById( 'cpkamra-result' );
		var line = doc.getElementById( 'cpkamra-line' );
		var bar = doc.getElementById( 'cpkamra-progress' );
		var cancel = doc.getElementById( 'cpkamra-cancel' );
		var silent = 0; // since when there is no answer
		if ( result ) {
			speak( result.textContent, 'assertive' );
			return;
		}
		if ( ! cfg || ! line || ! wp || ! wp.apiFetch ) {
			return;
		}

		function say( text ) {
			if ( text && text !== line.textContent ) {
				line.textContent = text;
				speak( text, 'polite' );
			}
		}

		function loggedOut() {
			var box = doc.createElement( 'div' );
			var p = doc.createElement( 'p' );
			var a = doc.createElement( 'a' );
			box.className = 'notice notice-info inline';
			p.textContent = cfg.text.loggedOut + ' ';
			a.href = cfg.loginUrl;
			a.className = 'button button-primary';
			a.textContent = cfg.text.logIn;
			box.appendChild( p );
			p = doc.createElement( 'p' );
			p.appendChild( a );
			box.appendChild( p );
			doc.getElementById( 'cpkamra-notice' ).appendChild( box );
			line.hidden = true;
			if ( bar ) {
				bar.hidden = true;
			}
			if ( cancel ) {
				cancel.hidden = true;
			}
			speak( cfg.text.loggedOut, 'assertive' );
		}

		function poll() {
			wp.apiFetch( { path: cfg.path } ).then( function ( job ) {
				silent = 0;
				if ( job && job.finished ) {
					root.location.assign( cfg.pageUrl );
					return;
				}
				if ( cancel ) {
					cancel.hidden = ! ( job && job.cancelable );
				}
				say( job && job.text );
				root.setTimeout( poll, NEXT );
			}, function ( err ) {
				var why = meaning( err );
				if ( 'loggedOut' === why ) {
					loggedOut();
					return;
				}
				// a long maintenance is an answer, and no reason to worry
				silent = 'maintenance' === why ? 0 : silent || Date.now();
				if ( cancel ) {
					cancel.hidden = true;
				}
				if ( silent && Date.now() - silent > LOST ) {
					why = 'lost';
				}
				say( cfg.text[ 'unclear' === why ? 'maintenance' : why ] );
				root.setTimeout( poll, LATER );
			} );
		}

		root.setTimeout( poll, NEXT );
	}

	if ( 'object' === typeof module && module.exports ) {
		module.exports = { meaning: meaning, start: start }; // the tests
		return;
	}
	if ( 'loading' === doc.readyState ) {
		doc.addEventListener( 'DOMContentLoaded', start );
	} else {
		start();
	}
}( typeof window === 'undefined' ? globalThis : window ) );
