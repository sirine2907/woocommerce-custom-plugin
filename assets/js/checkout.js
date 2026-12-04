/**
 * Checkout: when a delivery day is chosen, greys out the times that are full or already
 * started on that day. Works on the classic checkout and on the checkout block.
 *
 * soukToolsSlots.availability comes from PHP: { "2026-12-07": [ "09:00-12:00", ... ], ... }
 * lists the free times of every day on offer. The server checks the choice again anyway.
 */
( function () {
	'use strict';

	var settings = window.soukToolsSlots;
	if ( ! settings ) {
		return;
	}

	// Day select id => time select id, for the classic checkout and the checkout block.
	var fieldPairs = {
		souk_tools_delivery_date: 'souk_tools_delivery_slot',
		'order-souk-tools-delivery-date': 'order-souk-tools-delivery-slot',
	};

	function updateTimes( dayId ) {
		var daySelect = document.getElementById( dayId );
		var timeSelect = document.getElementById( fieldPairs[ dayId ] );
		if ( ! daySelect || ! timeSelect ) {
			return;
		}

		var freeTimes = settings.availability[ daySelect.value ] || null;

		Array.prototype.forEach.call( timeSelect.options, function ( option ) {
			if ( '' === option.value ) {
				return;
			}

			// Keep the original label so the suffix is not added twice.
			if ( ! option.dataset.label ) {
				option.dataset.label = option.textContent;
			}

			var isFree = ! freeTimes || freeTimes.indexOf( option.value ) !== -1;
			option.disabled = ! isFree;
			option.textContent = isFree ? option.dataset.label : option.dataset.label + ' ' + settings.fullLabel;
		} );

		// Classic checkout: the chosen time is not free on the new day, so ask again.
		// (The checkout block keeps its own state; there the server message explains it.)
		if ( 'souk_tools_delivery_date' === dayId && timeSelect.selectedOptions.length && timeSelect.selectedOptions[ 0 ].disabled ) {
			timeSelect.value = '';
		}
	}

	function dayIdFor( element ) {
		if ( ! element || ! element.id ) {
			return null;
		}
		if ( fieldPairs[ element.id ] ) {
			return element.id;
		}
		for ( var dayId in fieldPairs ) {
			if ( fieldPairs[ dayId ] === element.id ) {
				return dayId;
			}
		}
		return null;
	}

	// "change" on the day, and "focusin" on the time: the block checkout draws its fields
	// after this script runs, and may bring back a day chosen earlier.
	[ 'change', 'focusin' ].forEach( function ( type ) {
		document.addEventListener( type, function ( event ) {
			var dayId = dayIdFor( event.target );
			if ( dayId ) {
				updateTimes( dayId );
			}
		} );
	} );

	updateTimes( 'souk_tools_delivery_date' );
} )();
