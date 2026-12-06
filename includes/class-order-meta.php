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
	 *
	 * @return void
	 */
	public function register_hooks() {
		// Any order change can free or take a slot (new order, cancelled, deleted...).
		add_action( 'woocommerce_new_order', array( __CLASS__, 'clear_slot_counts' ) );
		add_action( 'woocommerce_update_order', array( __CLASS__, 'clear_slot_counts' ) );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'clear_slot_counts' ) );
		add_action( 'woocommerce_trash_order', array( __CLASS__, 'clear_slot_counts' ) );
		add_action( 'woocommerce_delete_order', array( __CLASS__, 'clear_slot_counts' ) );

		// Admin order screen, under the shipping address.
		add_action( 'woocommerce_admin_order_data_after_shipping_address', array( $this, 'render_admin_order_slot' ) );

		// "Delivery" column in the orders list, with HPOS and with the old posts storage.
		add_filter( 'manage_woocommerce_page_wc-orders_columns', array( $this, 'add_orders_column' ) );
		add_action( 'manage_woocommerce_page_wc-orders_custom_column', array( $this, 'render_orders_column' ), 10, 2 );
		add_filter( 'manage_edit-shop_order_columns', array( $this, 'add_orders_column' ) );
		add_action( 'manage_shop_order_posts_custom_column', array( $this, 'render_orders_column' ), 10, 2 );

		// E-mails sent to the customer and to the shop.
		add_filter( 'woocommerce_email_order_meta_fields', array( $this, 'add_email_field' ), 10, 3 );

		// Thank you page and My account > Orders, in classic and block themes.
		add_action( 'woocommerce_order_details_after_order_table', array( $this, 'render_customer_order_slot' ) );
	}

	/**
	 * Full text of an order's slot, for example "Monday 7 December 2026, 09:00 – 12:00".
	 *
	 * @param WC_Order $order Order.
	 * @return string Empty when the order has no slot.
	 */
	public static function describe( $order ) {
		$booking = self::get( $order );

		if ( null === $booking ) {
			return '';
		}

		/* translators: 1: date, for example "Monday 7 December 2026", 2: time slot, for example "09:00 – 12:00" */
		return sprintf( __( '%1$s, %2$s', 'souk-tools' ), self::format_date( $booking['date'] ), self::format_slot( $booking['slot'] ) );
	}

	/**
	 * Shows the slot on the admin order screen.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	public function render_admin_order_slot( $order ) {
		$booking = self::get( $order );

		if ( null === $booking ) {
			return;
		}

		printf(
			'<p class="souk-tools-delivery-slot"><strong>%1$s</strong><br>%2$s<br>%3$s</p>',
			esc_html__( 'Delivery slot:', 'souk-tools' ),
			esc_html( self::format_date( $booking['date'] ) ),
			esc_html( self::format_slot( $booking['slot'] ) )
		);
	}

	/**
	 * Adds a "Delivery" column after the order date.
	 *
	 * @param array<string, string> $columns Column id => title.
	 * @return array<string, string>
	 */
	public function add_orders_column( $columns ) {
		$new_columns = array();

		foreach ( $columns as $id => $title ) {
			$new_columns[ $id ] = $title;

			if ( 'order_date' === $id ) {
				$new_columns['souk_tools_delivery'] = __( 'Delivery', 'souk-tools' );
			}
		}

		// No date column (another plugin removed it): add ours at the end.
		if ( ! isset( $new_columns['souk_tools_delivery'] ) ) {
			$new_columns['souk_tools_delivery'] = __( 'Delivery', 'souk-tools' );
		}

		return $new_columns;
	}

	/**
	 * Fills the "Delivery" column.
	 *
	 * @param string       $column Column id.
	 * @param WC_Order|int $order  Order with HPOS, post id with the old posts storage.
	 * @return void
	 */
	public function render_orders_column( $column, $order ) {
		if ( 'souk_tools_delivery' !== $column ) {
			return;
		}

		// wc_get_order() can also return a refund, which has no slot.
		$order   = $order instanceof WC_Order ? $order : wc_get_order( $order );
		$booking = $order instanceof WC_Order ? self::get( $order ) : null;

		if ( null === $booking ) {
			echo '&ndash;';
			return;
		}

		$day = DateTimeImmutable::createFromFormat( '!Y-m-d', $booking['date'], wp_timezone() );
		/* translators: Short date format for the orders list, see https://www.php.net/manual/datetime.format.php */
		$label = $day ? wp_date( __( 'D j M', 'souk-tools' ), $day->getTimestamp() ) : false;

		printf(
			'<time datetime="%1$s">%2$s</time><br><small>%3$s</small>',
			esc_attr( $booking['date'] ),
			esc_html( false === $label ? $booking['date'] : $label ),
			esc_html( self::format_slot( $booking['slot'] ) )
		);
	}

	/**
	 * Adds the slot to the order details of WooCommerce e-mails (HTML and plain text).
	 *
	 * @param array<string, mixed> $fields        E-mail fields, id => array( label, value ).
	 * @param bool                 $sent_to_admin True for e-mails sent to the shop.
	 * @param WC_Order             $order         Order.
	 * @return array<string, mixed>
	 */
	public function add_email_field( $fields, $sent_to_admin, $order ) {
		if ( ! $order instanceof WC_Order ) {
			return $fields;
		}

		$text = self::describe( $order );
		if ( '' !== $text ) {
			$fields['souk_tools_delivery'] = array(
				'label' => __( 'Delivery slot', 'souk-tools' ),
				'value' => $text,
			);
		}

		return $fields;
	}

	/**
	 * Shows the slot to the customer under the order table.
	 *
	 * @param WC_Order $order Order.
	 * @return void
	 */
	public function render_customer_order_slot( $order ) {
		$text = self::describe( $order );

		if ( '' === $text ) {
			return;
		}

		printf(
			'<section class="souk-tools-order-delivery"><h2>%1$s</h2><p>%2$s</p></section>',
			esc_html__( 'Delivery slot', 'souk-tools' ),
			esc_html( $text )
		);
	}

	/**
	 * Puts the delivery slot on an order. The caller saves the order.
	 *
	 * @param WC_Order $order Order.
	 * @param string   $date  Date, "YYYY-MM-DD".
	 * @param string   $slot  Slot, "HH:MM-HH:MM".
	 * @return void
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

		// meta_key / meta_value / meta_compare work with both order storages. ("meta_query" is
		// ignored by the old posts storage.) Dates are "YYYY-MM-DD", so comparing them as text works.
		// phpcs:disable WordPress.DB.SlowDBQuery -- Only upcoming orders with a slot, and the result is cached.
		$orders = wc_get_orders(
			array(
				'limit'        => -1,
				'status'       => self::statuses_holding_a_slot(),
				'type'         => 'shop_order',
				'meta_key'     => self::DATE_KEY,
				'meta_value'   => current_datetime()->format( 'Y-m-d' ),
				'meta_compare' => '>=',
			)
		);
		// phpcs:enable

		// wc_get_orders() only returns an object when asked for pages, which this query does not do.
		if ( ! is_array( $orders ) ) {
			return array();
		}

		$counts = array();
		foreach ( $orders as $order ) {
			$booking = self::get( $order );
			if ( null === $booking ) {
				continue;
			}

			$counts[ $booking['date'] ][ $booking['slot'] ] = ( $counts[ $booking['date'] ][ $booking['slot'] ] ?? 0 ) + 1;
		}

		// Same order every time: days, then times.
		ksort( $counts );
		foreach ( $counts as $date => $slots ) {
			ksort( $counts[ $date ] );
		}

		// Kept for an hour at most, so past days drop out of the cache.
		set_transient( self::COUNTS_TRANSIENT, $counts, HOUR_IN_SECONDS );

		return $counts;
	}

	/**
	 * Forgets the cached counts. They are counted again the next time they are needed.
	 *
	 * @return void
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
		$label = wp_date( __( 'l j F Y', 'souk-tools' ), $day->getTimestamp() );

		return false === $label ? (string) $date : $label;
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
