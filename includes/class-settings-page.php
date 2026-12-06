<?php
/**
 * The "Souk Tools" tab in WooCommerce > Settings.
 *
 * WooCommerce draws the form, checks the nonce and the manage_woocommerce capability, and
 * saves the values. This class only lists the fields and cleans what is typed in them.
 *
 * @package Souk_Tools
 */

defined( 'ABSPATH' ) || exit;

/**
 * Settings tab with two sections: WhatsApp and Delivery slots.
 */
class Souk_Tools_Settings_Page extends WC_Settings_Page {

	/**
	 * Tab id, used in the URL: admin.php?page=wc-settings&tab=souk_tools.
	 */
	const ID = 'souk_tools';

	/**
	 * Sets up the tab.
	 */
	public function __construct() {
		$this->id    = self::ID;
		$this->label = __( 'Souk Tools', 'souk-tools' );

		parent::__construct();

		$prefix = 'woocommerce_admin_settings_sanitize_option_' . Souk_Tools_Settings::PREFIX;
		add_filter( $prefix . 'whatsapp_number', array( $this, 'sanitize_phone_number' ), 10, 3 );
		add_filter( $prefix . 'slots_times', array( $this, 'sanitize_time_slots' ), 10, 3 );
		add_filter( $prefix . 'slots_blocked_dates', array( $this, 'sanitize_blocked_dates' ), 10, 3 );
		add_filter( $prefix . 'slots_cutoff', array( $this, 'sanitize_cutoff' ), 10, 3 );
	}

	/**
	 * Sections shown as links under the tab title.
	 *
	 * @return array<string, string> Section id => title.
	 */
	protected function get_own_sections() {
		return array(
			''         => __( 'WhatsApp', 'souk-tools' ),
			'delivery' => __( 'Delivery slots', 'souk-tools' ),
		);
	}

	/**
	 * WhatsApp section fields.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	protected function get_settings_for_default_section() {
		$p = Souk_Tools_Settings::PREFIX;

		return array(
			array(
				'id'    => $p . 'whatsapp_title',
				'type'  => 'title',
				'title' => __( 'WhatsApp order button', 'souk-tools' ),
				'desc'  => __( 'Customers tap the button and WhatsApp opens with their order already written. You receive the message on the number below.', 'souk-tools' ),
			),
			array(
				'id'      => $p . 'whatsapp_enabled',
				'type'    => 'checkbox',
				'title'   => __( 'Enable', 'souk-tools' ),
				'desc'    => __( 'Show the WhatsApp order button', 'souk-tools' ),
				'default' => Souk_Tools_Settings::default_value( 'whatsapp_enabled' ),
			),
			array(
				'id'                => $p . 'whatsapp_number',
				'type'              => 'tel',
				'title'             => __( 'WhatsApp number', 'souk-tools' ),
				'desc'              => __( 'International format with the country code, for example +216 20 123 456.', 'souk-tools' ),
				'placeholder'       => '+216 20 123 456',
				'custom_attributes' => array( 'autocomplete' => 'off' ),
			),
			array(
				'id'      => $p . 'whatsapp_label',
				'type'    => 'text',
				'title'   => __( 'Button text', 'souk-tools' ),
				'default' => Souk_Tools_Settings::default_value( 'whatsapp_label' ),
			),
			array(
				'id'            => $p . 'whatsapp_on_product',
				'type'          => 'checkbox',
				'title'         => __( 'Show on', 'souk-tools' ),
				'desc'          => __( 'Product pages', 'souk-tools' ),
				'default'       => Souk_Tools_Settings::default_value( 'whatsapp_on_product' ),
				'checkboxgroup' => 'start',
			),
			array(
				'id'            => $p . 'whatsapp_on_cart',
				'type'          => 'checkbox',
				'desc'          => __( 'Cart page', 'souk-tools' ),
				'default'       => Souk_Tools_Settings::default_value( 'whatsapp_on_cart' ),
				'checkboxgroup' => 'end',
			),
			array(
				'id'                => $p . 'whatsapp_product_message',
				'type'              => 'textarea',
				'title'             => __( 'Product page message', 'souk-tools' ),
				'desc'              => __( 'You can use {product}, {quantity}, {price} (one item), {total} (price x quantity), {url} and {site}.', 'souk-tools' ),
				'default'           => Souk_Tools_Settings::default_value( 'whatsapp_product_message' ),
				'css'               => 'min-height: 90px;',
				'custom_attributes' => array( 'rows' => 4 ),
			),
			array(
				'id'                => $p . 'whatsapp_cart_message',
				'type'              => 'textarea',
				'title'             => __( 'Cart page message', 'souk-tools' ),
				'desc'              => __( 'You can use {items}, {total} and {site}. {items} lists every product with its quantity and price.', 'souk-tools' ),
				'default'           => Souk_Tools_Settings::default_value( 'whatsapp_cart_message' ),
				'css'               => 'min-height: 90px;',
				'custom_attributes' => array( 'rows' => 4 ),
			),
			array(
				'id'   => $p . 'whatsapp_title',
				'type' => 'sectionend',
			),
		);
	}

	/**
	 * Delivery slots section fields.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	protected function get_settings_for_delivery_section() {
		global $wp_locale;

		$p = Souk_Tools_Settings::PREFIX;
		// ISO day numbers, Monday = 1 to Sunday = 7, like PHP date( 'N' ). Sunday cannot be 0:
		// WooCommerce drops "0" when it saves a multiselect.
		$weekdays = array();
		for ( $day = 1; $day <= 7; $day++ ) {
			// WooCommerce also reads these settings while it installs, before the locale is loaded.
			$weekdays[ (string) $day ] = $wp_locale
				? $wp_locale->get_weekday( $day % 7 )
				: gmdate( 'l', strtotime( 'Monday this week +' . ( $day - 1 ) . ' days' ) );
		}

		return array(
			array(
				'id'    => $p . 'slots_title',
				'type'  => 'title',
				'title' => __( 'Delivery slots', 'souk-tools' ),
				'desc'  => __( 'Customers choose a delivery day and a time slot at checkout. Full slots, closed days and past times are never offered, and the choice is checked again when the order is placed.', 'souk-tools' ),
			),
			array(
				'id'      => $p . 'slots_enabled',
				'type'    => 'checkbox',
				'title'   => __( 'Enable', 'souk-tools' ),
				'desc'    => __( 'Ask for a delivery day and time at checkout', 'souk-tools' ),
				'default' => Souk_Tools_Settings::default_value( 'slots_enabled' ),
			),
			array(
				'id'      => $p . 'slots_required',
				'type'    => 'checkbox',
				'title'   => __( 'Required', 'souk-tools' ),
				'desc'    => __( 'Customers must choose a slot to place the order', 'souk-tools' ),
				'default' => Souk_Tools_Settings::default_value( 'slots_required' ),
			),
			array(
				'id'                => $p . 'slots_times',
				'type'              => 'textarea',
				'title'             => __( 'Time slots', 'souk-tools' ),
				'desc'              => __( 'One slot per line, for example 09:00-12:00.', 'souk-tools' ),
				'default'           => Souk_Tools_Settings::default_value( 'slots_times' ),
				'css'               => 'min-height: 110px; max-width: 220px;',
				'custom_attributes' => array( 'rows' => 5 ),
			),
			array(
				'id'                => $p . 'slots_max_orders',
				'type'              => 'number',
				'title'             => __( 'Orders per slot', 'souk-tools' ),
				'desc'              => __( 'A slot is full after this many orders. 0 means no limit.', 'souk-tools' ),
				'default'           => Souk_Tools_Settings::default_value( 'slots_max_orders' ),
				'css'               => 'width: 80px;',
				'custom_attributes' => array(
					'min'  => 0,
					'step' => 1,
				),
			),
			array(
				'id'                => $p . 'slots_days_ahead',
				'type'              => 'number',
				'title'             => __( 'Days shown', 'souk-tools' ),
				'desc'              => __( 'How many open days customers can choose from.', 'souk-tools' ),
				'default'           => Souk_Tools_Settings::default_value( 'slots_days_ahead' ),
				'css'               => 'width: 80px;',
				'custom_attributes' => array(
					'min'  => 1,
					'max'  => 60,
					'step' => 1,
				),
			),
			array(
				'id'      => $p . 'slots_cutoff',
				'type'    => 'time',
				'title'   => __( 'Same-day cut-off', 'souk-tools' ),
				'desc'    => __( 'Orders placed before this time can be delivered today. After it, the first day offered is the next open day.', 'souk-tools' ),
				'default' => Souk_Tools_Settings::default_value( 'slots_cutoff' ),
				'css'     => 'width: 120px;',
			),
			array(
				'id'      => $p . 'slots_blocked_weekdays',
				'type'    => 'multiselect',
				'class'   => 'wc-enhanced-select',
				'title'   => __( 'Closed days', 'souk-tools' ),
				'desc'    => __( 'No deliveries on these days of the week.', 'souk-tools' ),
				'options' => $weekdays,
				'default' => Souk_Tools_Settings::default_value( 'slots_blocked_weekdays' ),
				'css'     => 'min-width: 300px;',
			),
			array(
				'id'                => $p . 'slots_blocked_dates',
				'type'              => 'textarea',
				'title'             => __( 'Closed dates', 'souk-tools' ),
				'desc'              => __( 'Holidays and other days off. One date per line, for example 2027-03-20.', 'souk-tools' ),
				'placeholder'       => '2027-03-20',
				'css'               => 'min-height: 110px; max-width: 220px;',
				'custom_attributes' => array( 'rows' => 5 ),
			),
			array(
				'id'   => $p . 'slots_title',
				'type' => 'sectionend',
			),
		);
	}

	/**
	 * Saves the WhatsApp number as digits only, and warns when it looks wrong.
	 *
	 * @param mixed                $value     Value after WooCommerce's own cleaning.
	 * @param array<string, mixed> $option    Field definition.
	 * @param mixed                $raw_value Value as posted.
	 * @return string
	 */
	public function sanitize_phone_number( $value, $option, $raw_value ) {
		$digits = Souk_Tools_Settings::clean_phone_number( (string) $value );

		// Shortest international numbers have 8 digits, the longest 15 (ITU E.164).
		if ( '' !== $digits && ( strlen( $digits ) < 8 || strlen( $digits ) > 15 ) ) {
			WC_Admin_Settings::add_error( __( 'The WhatsApp number does not look right. Use the international format with the country code, for example +216 20 123 456.', 'souk-tools' ) );
		}

		return $digits;
	}

	/**
	 * Keeps only valid time slots, one per line.
	 *
	 * @param mixed                $value     Value after WooCommerce's own cleaning.
	 * @param array<string, mixed> $option    Field definition.
	 * @param mixed                $raw_value Value as posted.
	 * @return string
	 */
	public function sanitize_time_slots( $value, $option, $raw_value ) {
		$slots = Souk_Tools_Settings::parse_time_slots( (string) $value );

		if ( count( $slots ) !== $this->count_filled_lines( (string) $value ) ) {
			WC_Admin_Settings::add_error( __( 'Some time slots were removed because they were not written as HH:MM-HH:MM, ended before they started, or were repeated.', 'souk-tools' ) );
		}

		if ( empty( $slots ) ) {
			WC_Admin_Settings::add_error( __( 'Add at least one time slot, or customers will not be able to choose a delivery time.', 'souk-tools' ) );
		}

		return implode( "\n", $slots );
	}

	/**
	 * Keeps only valid closed dates, one per line.
	 *
	 * @param mixed                $value     Value after WooCommerce's own cleaning.
	 * @param array<string, mixed> $option    Field definition.
	 * @param mixed                $raw_value Value as posted.
	 * @return string
	 */
	public function sanitize_blocked_dates( $value, $option, $raw_value ) {
		$dates = Souk_Tools_Settings::parse_dates( (string) $value );

		if ( count( $dates ) !== $this->count_filled_lines( (string) $value ) ) {
			WC_Admin_Settings::add_error( __( 'Some closed dates were removed because they were not real dates written as YYYY-MM-DD, or were repeated.', 'souk-tools' ) );
		}

		return implode( "\n", $dates );
	}

	/**
	 * Keeps the cut-off time if it is a valid HH:MM time, otherwise puts back the default.
	 *
	 * @param mixed                $value     Value after WooCommerce's own cleaning.
	 * @param array<string, mixed> $option    Field definition.
	 * @param mixed                $raw_value Value as posted.
	 * @return string
	 */
	public function sanitize_cutoff( $value, $option, $raw_value ) {
		$value = trim( (string) $value );

		if ( Souk_Tools_Settings::is_time( $value ) ) {
			return $value;
		}

		WC_Admin_Settings::add_error( __( 'The same-day cut-off must be a time such as 12:00. The default time was saved instead.', 'souk-tools' ) );

		return Souk_Tools_Settings::default_value( 'slots_cutoff' );
	}

	/**
	 * Counts the lines of a textarea that are not blank.
	 *
	 * @param string $text Textarea content.
	 * @return int
	 */
	private function count_filled_lines( $text ) {
		$lines = preg_split( '/\R/', $text );

		return $lines ? count( array_filter( array_map( 'trim', $lines ) ) ) : 0;
	}
}
