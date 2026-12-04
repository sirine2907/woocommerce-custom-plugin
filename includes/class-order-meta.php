<?php
/**
 * The delivery slot saved on an order.
 *
 * The slot is stored as two order meta fields through the WC_Order CRUD methods, so it works
 * the same with the custom order tables (HPOS) and with the old posts storage.
 *
 * @package Souk_Tools
 */

defined( 'ABSPATH' ) || exit;

/**
 * Saves, reads, counts and shows the delivery slot of orders.
 */
class Souk_Tools_Order_Meta {

	/**
	 * Order meta key of the delivery date, "YYYY-MM-DD".
	 */
	const DATE_KEY = '_souk_tools_delivery_date';

	/**
	 * Order meta key of the time slot, "HH:MM-HH:MM".
	 */
	const SLOT_KEY = '_souk_tools_delivery_slot';

	/**
	 * Transient that caches how many orders each upcoming slot has.
	 */
	const COUNTS_TRANSIENT = 'souk_tools_slot_counts';

	/**
	 * Hooks the cache clean-up into order changes.
	 */
	public function register_hooks() {
		// Any order change can free or take a slot (new order, cancelled, deleted...).
		add_action( 'woocommerce_new_order', array( __CLASS__, 'clear_slot_counts' ) );
		add_action( 'woocommerce_update_order', array( __CLASS__, 'clear_slot_counts' ) );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'clear_slot_counts' ) );
		add_action( 'woocommerce_trash_order', array( __CLASS__, 'clear_slot_counts' ) );
		add_action( 'woocommerce_delete_order', array( __CLASS__, 'clear_slot_counts' ) );
	}

	/**
	 * Puts the delivery slot on an order. The caller saves the order.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $date  Date, "YYYY-MM-DD".
	 * @param string   $slot  Slot, "HH:MM-HH:MM".
	 */
	public static function set( $order, $date, $slot ) {
		$order->update_meta_data( self::DATE_KEY, $date );
		$order->update_meta_data( self::SLOT_KEY, $slot );
	}

	/**
	 * Reads the delivery slot of an order.
	 *
	 * @param WC_Order $order Order.
	 * @return array{date: string, slot: string}|null Null when the order has no slot.
	 */
	public static function get( $order ) {
		$date = (string) $order->get_meta( self::DATE_KEY );
		$slot = (string) $order->get_meta( self::SLOT_KEY );

		if ( '' === $date || '' === $slot ) {
			return null;
		}

		return array(
			'date' => $date,
			'slot' => $slot,
		);
	}

	/**
	 * Order statuses that hold a slot. Cancelled, failed and refunded orders free it again.
	 *
	 * @return string[]
	 */
	public static function statuses_holding_a_slot() {
		/**
		 * Filters the order statuses that count towards "Orders per slot".
		 *
		 * @param string[] $statuses Status names without the "wc-" prefix.
		 */
		return (array) apply_filters( 'souk_tools_slot_order_statuses', array( 'pending', 'processing', 'on-hold', 'completed' ) );
	}

	/**
	 * Number of orders for each slot of a date.
	 *
	 * @param string $date "YYYY-MM-DD".
	 * @return array<string, int> Slot => number of orders.
	 */
	public static function count_orders_by_slot( $date ) {
		$counts = self::get_slot_counts();

		return $counts[ $date ] ?? array();
	}

	/**
	 * Number of orders per slot, for today and later, read from the cache when possible.
	 *
	 * One query covers every upcoming day, and the result is cached until an order changes.
	 *
	 * @return array<string, array<string, int>> Date => ( slot => number of orders ).
	 */
	public static function get_slot_counts() {
		$counts = get_transient( self::COUNTS_TRANSIENT );
		if ( is_array( $counts ) ) {
			return $counts;
		}

		$orders = wc_get_orders(
			array(
				'limit'      => -1,
				'status'     => self::statuses_holding_a_slot(),
				'type'       => 'shop_order',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Only upcoming orders with a slot, and the result is cached.
					array(
						'key'     => self::DATE_KEY,
						'value'   => current_datetime()->format( 'Y-m-d' ),
						'compare' => '>=',
					),
				),
			)
		);

		$counts = array();
		foreach ( $orders as $order ) {
			$booking = self::get( $order );
			if ( null === $booking ) {
				continue;
			}

			$counts[ $booking['date'] ][ $booking['slot'] ] = ( $counts[ $booking['date'] ][ $booking['slot'] ] ?? 0 ) + 1;
		}

		// Kept for an hour at most, so past days drop out of the cache.
		set_transient( self::COUNTS_TRANSIENT, $counts, HOUR_IN_SECONDS );

		return $counts;
	}

	/**
	 * Forgets the cached counts. They are counted again the next time they are needed.
	 */
	public static function clear_slot_counts() {
		delete_transient( self::COUNTS_TRANSIENT );
	}

	/**
	 * Date as customers read it, for example "Monday 7 December 2026".
	 *
	 * @param string $date "YYYY-MM-DD".
	 * @return string
	 */
	public static function format_date( $date ) {
		$day = DateTimeImmutable::createFromFormat( '!Y-m-d', (string) $date, wp_timezone() );

		if ( ! $day ) {
			return (string) $date;
		}

		/* translators: Date format for the delivery day, see https://www.php.net/manual/datetime.format.php */
		return wp_date( __( 'l j F Y', 'souk-tools' ), $day->getTimestamp() );
	}

	/**
	 * Slot as customers read it, for example "09:00 – 12:00".
	 *
	 * @param string $slot "HH:MM-HH:MM".
	 * @return string
	 */
	public static function format_slot( $slot ) {
		return str_replace( '-', ' – ', (string) $slot );
	}
}
