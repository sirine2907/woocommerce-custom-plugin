<?php
/**
 * Integration tests for the delivery slot saved on orders.
 *
 * @package Souk_Tools
 */

/**
 * Souk_Tools_Order_Meta with real orders, in both order storages.
 */
class OrderMetaTest extends Souk_Tools_Test_Case {

	/**
	 * The slot is saved with the order and read back, with HPOS and with posts.
	 *
	 * @dataProvider storage_modes
	 *
	 * @param bool $use_hpos Order storage.
	 */
	public function test_slot_is_saved_with_the_order( $use_hpos ) {
		global $wpdb;
		$this->use_hpos( $use_hpos );

		$order = $this->create_order( '2030-06-10', '09:00-12:00' );
		$fresh = wc_get_order( $order->get_id() );

		$this->assertSame(
			array(
				'date' => '2030-06-10',
				'slot' => '09:00-12:00',
			),
			Souk_Tools_Order_Meta::get( $fresh )
		);

		// The value really is in the table of the storage in use.
		if ( $use_hpos ) {
			$stored = $wpdb->get_var( $wpdb->prepare( "SELECT meta_value FROM {$wpdb->prefix}wc_orders_meta WHERE order_id = %d AND meta_key = %s", $order->get_id(), Souk_Tools_Order_Meta::DATE_KEY ) );
		} else {
			$stored = get_post_meta( $order->get_id(), Souk_Tools_Order_Meta::DATE_KEY, true );
		}
		$this->assertSame( '2030-06-10', $stored );
	}

	/**
	 * Orders are counted per slot, cancelled ones do not count, and new orders clear the cache.
	 *
	 * @dataProvider storage_modes
	 *
	 * @param bool $use_hpos Order storage.
	 */
	public function test_orders_are_counted_per_slot( $use_hpos ) {
		$this->use_hpos( $use_hpos );
		$day = current_datetime()->modify( '+3 days' )->format( 'Y-m-d' );

		$this->create_order( $day, '09:00-12:00' );
		$this->create_order( $day, '09:00-12:00', 'on-hold' );
		$this->create_order( $day, '09:00-12:00', 'cancelled' );
		$this->create_order( $day, '15:00-18:00' );
		$this->create_order( '2020-01-01', '09:00-12:00' ); // In the past: not counted.

		$this->assertSame(
			array(
				'09:00-12:00' => 2,
				'15:00-18:00' => 1,
			),
			Souk_Tools_Order_Meta::count_orders_by_slot( $day )
		);
		$this->assertArrayNotHasKey( '2020-01-01', Souk_Tools_Order_Meta::get_slot_counts() );

		// A new order clears the cached counts.
		$this->create_order( $day, '09:00-12:00' );
		$this->assertSame( 3, Souk_Tools_Order_Meta::count_orders_by_slot( $day )['09:00-12:00'] );
	}

	public function test_slot_is_shown_in_emails_admin_and_order_details() {
		$order   = $this->create_order( '2030-06-10', '09:00-12:00' );
		$display = new Souk_Tools_Order_Meta();

		$fields = $display->add_email_field( array(), false, $order );
		$this->assertSame( 'Delivery slot', $fields['souk_tools_delivery']['label'] );
		$this->assertSame( 'Monday 10 June 2030, 09:00 – 12:00', $fields['souk_tools_delivery']['value'] );

		ob_start();
		$display->render_admin_order_slot( $order );
		$display->render_orders_column( 'souk_tools_delivery', $order->get_id() ); // Posts list passes an id.
		$display->render_orders_column( 'souk_tools_delivery', $order ); // HPOS list passes the order.
		$display->render_customer_order_slot( $order );
		$html = ob_get_clean();

		$this->assertStringContainsString( 'Monday 10 June 2030', $html );
		$this->assertSame( 2, substr_count( $html, '<time datetime="2030-06-10">' ) );
		$this->assertStringContainsString( '<h2>Delivery slot</h2>', $html );
	}

	public function test_orders_without_a_slot_show_nothing() {
		$order   = $this->create_order();
		$display = new Souk_Tools_Order_Meta();

		$this->assertNull( Souk_Tools_Order_Meta::get( $order ) );
		$this->assertSame( array(), $display->add_email_field( array(), true, $order ) );

		ob_start();
		$display->render_admin_order_slot( $order );
		$display->render_customer_order_slot( $order );
		$this->assertSame( '', ob_get_clean() );
	}

	public function test_delivery_column_comes_after_the_date() {
		$columns = ( new Souk_Tools_Order_Meta() )->add_orders_column(
			array(
				'order_number' => 'Order',
				'order_date'   => 'Date',
				'order_status' => 'Status',
			)
		);

		$this->assertSame( array( 'order_number', 'order_date', 'souk_tools_delivery', 'order_status' ), array_keys( $columns ) );
	}
}
