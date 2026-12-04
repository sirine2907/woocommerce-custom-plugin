<?php
/**
 * Integration tests for the checkout fields.
 *
 * @package Souk_Tools
 */

/**
 * Souk_Tools_Delivery_Slots: checks and saving, in the classic and the block checkout.
 */
class DeliverySlotsTest extends Souk_Tools_Test_Case {

	/**
	 * Day offered in the tests.
	 *
	 * @var string
	 */
	private $day;

	/**
	 * Every day open, one order per slot.
	 */
	public function set_up() {
		parent::set_up();

		update_option( 'souk_tools_slots_enabled', 'yes' );
		update_option( 'souk_tools_slots_required', 'yes' );
		update_option( 'souk_tools_slots_times', "09:00-12:00\n15:00-18:00" );
		update_option( 'souk_tools_slots_max_orders', 1 );
		update_option( 'souk_tools_slots_blocked_weekdays', array() );

		// Tomorrow or later: today could be past the cut-off when the tests run.
		$this->day = current_datetime()->modify( '+2 days' )->format( 'Y-m-d' );
	}

	/**
	 * Clean request data after each test.
	 */
	public function tear_down() {
		unset( $_POST['souk_tools_delivery_date'], $_POST['souk_tools_delivery_slot'] );
		$_SERVER['REQUEST_METHOD'] = 'GET';
		parent::tear_down();
	}

	/**
	 * Fakes the classic checkout form.
	 *
	 * @param string $date Day.
	 * @param string $slot Time.
	 */
	private function post_classic_choice( $date, $slot ) {
		$_POST['souk_tools_delivery_date'] = $date;
		$_POST['souk_tools_delivery_slot'] = $slot;
	}

	public function test_classic_checkout_accepts_a_free_slot_and_saves_it() {
		$this->post_classic_choice( $this->day, '09:00-12:00' );
		$slots  = new Souk_Tools_Delivery_Slots();
		$errors = new WP_Error();

		$slots->validate_classic_fields( array(), $errors );
		$this->assertFalse( $errors->has_errors() );

		$order = wc_create_order();
		$slots->save_classic_fields( $order );
		$order->save();

		$this->assertSame( $this->day, Souk_Tools_Order_Meta::get( wc_get_order( $order->get_id() ) )['date'] );
	}

	public function test_classic_checkout_refuses_a_full_slot_with_a_clear_message() {
		$this->create_order( $this->day, '09:00-12:00' );
		$this->post_classic_choice( $this->day, '09:00-12:00' );
		$errors = new WP_Error();

		( new Souk_Tools_Delivery_Slots() )->validate_classic_fields( array(), $errors );

		$this->assertStringContainsString( 'is full. Please choose another time or day.', $errors->get_error_message( 'souk_tools_delivery' ) );
	}

	public function test_a_required_slot_must_be_chosen_but_an_optional_one_may_be_left_empty() {
		$this->post_classic_choice( '', '' );

		$errors = new WP_Error();
		( new Souk_Tools_Delivery_Slots() )->validate_classic_fields( array(), $errors );
		$this->assertSame( 'Please choose a delivery day and a delivery time.', $errors->get_error_message() );

		update_option( 'souk_tools_slots_required', 'no' );
		$errors = new WP_Error();
		( new Souk_Tools_Delivery_Slots() )->validate_classic_fields( array(), $errors );
		$this->assertFalse( $errors->has_errors() );
	}

	public function test_block_checkout_checks_the_slot_only_when_the_order_is_placed() {
		$this->create_order( $this->day, '15:00-18:00' );
		$fields = array(
			'souk-tools/delivery-date' => $this->day,
			'souk-tools/delivery-slot' => '15:00-18:00',
		);

		// Draft saved while the customer is still choosing.
		$_SERVER['REQUEST_METHOD'] = 'PUT';
		$errors                    = new WP_Error();
		( new Souk_Tools_Delivery_Slots() )->validate_block_fields( $errors, $fields );
		$this->assertFalse( $errors->has_errors() );

		// Order placed.
		$_SERVER['REQUEST_METHOD'] = 'POST';
		$errors                    = new WP_Error();
		( new Souk_Tools_Delivery_Slots() )->validate_block_fields( $errors, $fields );
		$this->assertStringContainsString( 'is full', $errors->get_error_message() );
	}

	public function test_block_checkout_values_are_copied_to_the_order_meta() {
		$slots = new Souk_Tools_Delivery_Slots();
		$order = wc_create_order();

		$slots->save_block_field( 'souk-tools/delivery-date', $this->day, 'other', $order );
		$slots->save_block_field( 'souk-tools/delivery-slot', '09:00-12:00', 'other', $order );
		$slots->save_block_field( 'someone-else/field', 'x', 'other', $order );
		$order->save();

		$this->assertSame(
			array(
				'date' => $this->day,
				'slot' => '09:00-12:00',
			),
			Souk_Tools_Order_Meta::get( wc_get_order( $order->get_id() ) )
		);
	}

	public function test_block_checkout_fields_are_registered_with_the_available_days() {
		( new Souk_Tools_Delivery_Slots() )->register_block_fields();

		$fields = Automattic\WooCommerce\Blocks\Package::container()
			->get( Automattic\WooCommerce\Blocks\Domain\Services\CheckoutFields::class )
			->get_additional_fields();

		$this->assertArrayHasKey( 'souk-tools/delivery-date', $fields );
		$this->assertArrayHasKey( 'souk-tools/delivery-slot', $fields );
		$this->assertFalse( $fields['souk-tools/delivery-date']['show_in_order_confirmation'] );
		$this->assertContains( $this->day, array_column( $fields['souk-tools/delivery-date']['options'], 'value' ) );
		$this->assertSame( array( '09:00-12:00', '15:00-18:00' ), array_column( $fields['souk-tools/delivery-slot']['options'], 'value' ) );
	}
}
