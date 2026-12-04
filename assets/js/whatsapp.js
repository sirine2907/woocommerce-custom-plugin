/**
 * Product page: puts the chosen quantity and variation into the WhatsApp button link
 * just before it opens, so the message matches what the customer picked.
 *
 * No jQuery: the form values are read with FormData.
 */
( function () {
	'use strict';

	document.addEventListener( 'click', function ( event ) {
		var button = event.target.closest( '[data-souk-tools-whatsapp="product"]' );
		if ( ! button ) {
			return;
		}

		var form = button.closest( 'form.cart' );
		if ( ! form ) {
			return;
		}

		var data = new FormData( form );
		var url = new URL( button.href );

		var quantity = parseInt( data.get( 'quantity' ), 10 );
		url.searchParams.set( 'quantity', quantity > 0 ? quantity : 1 );

		// Variable products: a variation must be chosen first, like for "Add to cart".
		if ( form.querySelector( 'input[name="variation_id"]' ) ) {
			var variationId = parseInt( data.get( 'variation_id' ), 10 );
			if ( ! variationId ) {
				event.preventDefault();
				window.alert( window.soukToolsWhatsApp ? window.soukToolsWhatsApp.chooseOptions : '' );
				var firstSelect = form.querySelector( '.variations select' );
				if ( firstSelect ) {
					firstSelect.focus();
				}
				return;
			}
			url.searchParams.set( 'variation_id', variationId );
		}

		// The browser follows the updated link because the default action was not stopped.
		button.href = url.toString();
	} );
} )();
