<?php
/**
 * Plugin options: default values, reading and cleaning.
 *
 * Every option is stored in wp_options with the souk_tools_ prefix. The form that edits them
 * is Souk_Tools_Settings_Page.
 *
 * @package Souk_Tools
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and cleans the plugin options.
 */
class Souk_Tools_Settings {

	/**
	 * Prefix of every option name.
	 */
	const PREFIX = 'souk_tools_';

	/**
	 * Default values, used until the shop owner saves the settings.
	 *
	 * Text defaults are not here because they must be translated: see default_value().
	 *
	 * @var array<string, mixed>
	 */
	const DEFAULTS = array(
		'whatsapp_enabled'         => 'no',
		'whatsapp_number'          => '',
		'whatsapp_on_product'      => 'yes',
		'whatsapp_on_cart'         => 'yes',
		'slots_enabled'            => 'no',
		'slots_required'           => 'yes',
		'slots_times'              => "09:00-12:00\n12:00-15:00\n15:00-18:00",
		'slots_days_ahead'         => 7,
		'slots_cutoff'             => '12:00',
		'slots_max_orders'         => 5,
		'slots_blocked_weekdays'   => array( '7' ), // Sunday. Days are numbered 1 (Monday) to 7.
		'slots_blocked_dates'      => '',
		'whatsapp_label'           => null,
		'whatsapp_product_message' => null,
		'whatsapp_cart_message'    => null,
	);

	/**
	 * Returns the default value of an option.
	 *
	 * @param string $key Option name without the prefix.
	 * @return mixed
	 */
	public static function default_value( $key ) {
		switch ( $key ) {
			case 'whatsapp_label':
				return __( 'Order on WhatsApp', 'souk-tools' );

			case 'whatsapp_product_message':
				/* translators: Default WhatsApp message. Keep the words in {braces}, they are replaced by the order details. */
				return __( "Hello {site}, I would like to order:\n{quantity} x {product} ({price} each)\nTotal: {total}\n{url}", 'souk-tools' );

			case 'whatsapp_cart_message':
				/* translators: Default WhatsApp message. Keep the words in {braces}, they are replaced by the order details. */
				return __( "Hello {site}, I would like to order:\n{items}\nTotal: {total}", 'souk-tools' );
		}

		return self::DEFAULTS[ $key ] ?? '';
	}

	/**
	 * Returns an option value, or its default when it was never saved.
	 *
	 * @param string $key Option name without the prefix, for example "whatsapp_number".
	 * @return mixed
	 */
	public static function get( $key ) {
		$value = get_option( self::PREFIX . $key, null );

		if ( null === $value ) {
			return self::default_value( $key );
		}

		// A text that was emptied in the settings goes back to its translated default.
		$is_text_option = array_key_exists( $key, self::DEFAULTS ) && null === self::DEFAULTS[ $key ];
		if ( $is_text_option && '' === trim( (string) $value ) ) {
			return self::default_value( $key );
		}

		return $value;
	}

	/**
	 * Returns true when a checkbox option is ticked.
	 *
	 * @param string $key Option name without the prefix.
	 * @return bool
	 */
	public static function is_on( $key ) {
		return 'yes' === self::get( $key );
	}

	/**
	 * Collects the delivery slot options in the format Souk_Tools_Slot_Calendar expects.
	 *
	 * @return array{times: string[], days_ahead: int, cutoff: string, max_orders: int, blocked_weekdays: int[], blocked_dates: string[]}
	 */
	public static function slot_config() {
		return array(
			'times'            => self::parse_time_slots( (string) self::get( 'slots_times' ) ),
			'days_ahead'       => max( 1, (int) self::get( 'slots_days_ahead' ) ),
			'cutoff'           => (string) self::get( 'slots_cutoff' ),
			'max_orders'       => max( 0, (int) self::get( 'slots_max_orders' ) ),
			'blocked_weekdays' => array_map( 'intval', (array) self::get( 'slots_blocked_weekdays' ) ),
			'blocked_dates'    => self::parse_dates( (string) self::get( 'slots_blocked_dates' ) ),
		);
	}

	/**
	 * Keeps only the digits of a WhatsApp number, in international format without "+" or "00".
	 *
	 * "+216 20 123 456" and "00216 20123456" both become "21620123456".
	 *
	 * @param string $number Number as typed.
	 * @return string
	 */
	public static function clean_phone_number( $number ) {
		$digits = preg_replace( '/\D+/', '', (string) $number ) ?? '';

		if ( str_starts_with( $digits, '00' ) ) {
			$digits = substr( $digits, 2 );
		}

		return $digits;
	}

	/**
	 * Reads the time slots textarea: one "HH:MM-HH:MM" slot per line.
	 *
	 * Lines that are not valid slots, or end before they start, are skipped. Slots come back
	 * sorted by start time and without duplicates.
	 *
	 * @param string $text Textarea content.
	 * @return string[] Slots such as "09:00-12:00".
	 */
	public static function parse_time_slots( $text ) {
		$slots = array();
		$lines = preg_split( '/\R/', (string) $text );

		foreach ( false === $lines ? array() : $lines as $line ) {
			// Accept "9:00 - 12:00", "09h00-12h00" and an en dash between the two times.
			if ( ! preg_match( '/^\s*(\d{1,2})[:hH](\d{2})\s*[-–]\s*(\d{1,2})[:hH](\d{2})\s*$/u', $line, $parts ) ) {
				continue;
			}

			$start = sprintf( '%02d:%02d', $parts[1], $parts[2] );
			$end   = sprintf( '%02d:%02d', $parts[3], $parts[4] );

			if ( ! self::is_time( $start ) || ! self::is_time( $end ) || $start >= $end ) {
				continue;
			}

			$slots[] = $start . '-' . $end;
		}

		$slots = array_values( array_unique( $slots ) );
		sort( $slots );

		return $slots;
	}

	/**
	 * Reads the blocked dates textarea: one YYYY-MM-DD date per line.
	 *
	 * @param string $text Textarea content.
	 * @return string[] Valid dates, sorted, without duplicates.
	 */
	public static function parse_dates( $text ) {
		$dates = array();
		$lines = preg_split( '/\R/', (string) $text );

		foreach ( false === $lines ? array() : $lines as $line ) {
			$line = trim( $line );

			if ( self::is_date( $line ) ) {
				$dates[] = $line;
			}
		}

		$dates = array_values( array_unique( $dates ) );
		sort( $dates );

		return $dates;
	}

	/**
	 * Checks a "HH:MM" time between 00:00 and 23:59.
	 *
	 * @param string $time Time to check.
	 * @return bool
	 */
	public static function is_time( $time ) {
		return 1 === preg_match( '/^([01]\d|2[0-3]):[0-5]\d$/', (string) $time );
	}

	/**
	 * Checks a real calendar date in "YYYY-MM-DD" format.
	 *
	 * @param string $date Date to check.
	 * @return bool
	 */
	public static function is_date( $date ) {
		if ( ! preg_match( '/^(\d{4})-(\d{2})-(\d{2})$/', (string) $date, $parts ) ) {
			return false;
		}

		return checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] );
	}
}
