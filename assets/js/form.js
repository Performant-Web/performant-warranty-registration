/**
 * Enhances the registration form: sends the same fields to the REST route and shows the answer in
 * place. Without JavaScript or fetch the plain post to admin-post.php works unchanged (SPEC F1).
 * No cookie, no storage, no request but the route.
 */
( function () {
	'use strict';

	if ( ! window.fetch ) {
		return;
	}

	function messages( root ) {
		return root.querySelectorAll( '.perfwarranty-message' );
	}

	function hideAll( root ) {
		messages( root ).forEach( function ( el ) {
			el.hidden = true;
		} );
		root.querySelectorAll( '[aria-invalid]' ).forEach( function ( input ) {
			input.removeAttribute( 'aria-invalid' );
			input.removeAttribute( 'aria-describedby' );
		} );
	}

	function show( root, id ) {
		const el = root.querySelector( '[id^="perfwarranty-' + id + '"]' );
		if ( el ) {
			el.hidden = false;
			el.focus();
		}
		return el;
	}

	function suffixOf( root ) {
		const m = /^perfwarranty(-\d+)?$/.exec( root.id );
		return m && m[ 1 ] ? m[ 1 ] : '';
	}

	function collect( form ) {
		const data = {};
		Array.prototype.forEach.call( form.elements, function ( input ) {
			if (
				! input.name ||
				input.type === 'submit' ||
				input.name === 'action' ||
				( input.name.indexOf( 'perfwarranty_' ) === 0 &&
					input.name !== 'perfwarranty_extra' )
			) {
				return;
			}
			if ( input.type === 'checkbox' ) {
				if ( input.checked ) {
					data[ input.name ] = input.value;
				}
				return;
			}
			data[ input.name ] = input.value;
		} );
		return data;
	}

	function showErrors( root, form, errors ) {
		const sfx = suffixOf( root );
		let first = null;
		Object.keys( errors ).forEach( function ( field ) {
			const hint = root.querySelector(
				'#perfwarranty-error-' + field + sfx
			);
			const input = form.elements[ field ];
			if ( ! hint ) {
				return;
			}
			hint.textContent = errors[ field ];
			hint.hidden = false;
			if ( input ) {
				input.setAttribute( 'aria-invalid', 'true' );
				input.setAttribute( 'aria-describedby', hint.id );
				first = first || input;
			}
		} );
		if ( first ) {
			first.focus();
		}
		return !! first;
	}

	function answer( root, form, status, body ) {
		const sfx = suffixOf( root );
		if ( status === 201 ) {
			show( root, 'done' + sfx );
			form.reset();
		} else if (
			status === 400 &&
			body &&
			body.data &&
			body.data.errors &&
			showErrors( root, form, body.data.errors )
		) {
			// The errors are shown next to their fields.
		} else if ( body && body.code === 'perfwarranty_try_later' ) {
			show( root, 'later' + sfx );
		} else {
			show( root, 'error' + sfx );
		}
	}

	function enhance( form ) {
		const root = form.closest( '.perfwarranty' ) || form;
		const url = form.dataset.perfwarrantyRest;
		if ( ! url ) {
			return;
		}
		form.addEventListener( 'submit', function ( event ) {
			event.preventDefault();
			const button = form.querySelector( 'button[type="submit"]' );
			hideAll( root );
			button.disabled = true;
			fetch( url, {
				method: 'POST',
				headers: { 'Content-Type': 'application/json' },
				body: JSON.stringify( collect( form ) ),
				credentials: 'omit',
			} )
				.then( function ( response ) {
					return response
						.json()
						.catch( function () {
							return null;
						} )
						.then( function ( body ) {
							answer( root, form, response.status, body );
						} );
				} )
				.catch( function () {
					show( root, 'error' + suffixOf( root ) );
				} )
				.then( function () {
					button.disabled = false;
				} );
		} );
	}

	document.querySelectorAll( '.perfwarranty-form' ).forEach( enhance );
} )();
