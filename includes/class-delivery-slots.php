<?php
/**
 * Delivery day and time slot fields at checkout.
 *
 * Both checkouts get the same two fields, a day and a time:
 * - classic checkout ([woocommerce_checkout] shortcode): printed after the order notes, with a
 *   small script that greys out the times that are full on the chosen day;
 * - block checkout: registered with WooCommerce's additional checkout fields API.
 *
 * Whatever the browser sends, the choice is checked again on the server with
 * Souk_Tools_Slot_Calendar before the order is created.
 *
 * @package Souk_Tools
 */

defined( 'ABSPATH' ) || exit;

/**
 * Delivery slot picker.
 */
class Souk_Tools_Delivery_Slots {

	/**
	 * Classic checkout field names.
	 */
	const DATE_FIELD = 'souk_tools_delivery_date';
	const SLOT_FIELD = 'souk_tools_delivery_slot';

	/**
	 * Block checkout field ids ("namespace/name" is required by WooCommerce).
	 */
	const BLOCK_DATE_FIELD = 'souk-tools/delivery-date';
	const BLOCK_SLOT_FIELD = 'souk-tools/delivery-slot';

	/**
	 * Calendar for this request, created when first needed.
	 *
	 * @var Souk_Tools_Slot_Calendar|null
	 */
	private $calendar = null;

	/**
	 * Hooks the fields into both checkouts, when the feature is switched on.
	 *
	 * @return void
	 */
	public function register_hooks() {
		if ( ! Souk_Tools_Settings::is_on( 'slots_enabled' ) ) {
			return;
		}

		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_checkout_script' ) );

		// Classic checkout.
		add_action( 'woocommerce_after_order_notes', array( $this, 'render_classic_fields' ) );
		add_action( 'woocommerce_after_checkout_validation', array( $this, 'validate_classic_fields' ), 10, 2 );
		add_action( 'woocommerce_checkout_create_order', array( $this, 'save_classic_fields' ) );

		// Block checkout. Registered on init at priority 20, after the translations are loaded.
		add_action( 'init', array( $this, 'register_block_fields' ), 20 );
		add_action( 'woocommerce_blocks_validate_location_order_fields', array( $this, 'validate_block_fields' ), 10, 2 );
		add_action( 'woocommerce_set_additional_field_value', array( $this, 'save_block_field' ), 10, 4 );
	}

	/**
	 * The calendar, built from the settings, the current time and the orders already booked.
	 *
	 * @return Souk_Tools_Slot_Calendar
	 */
	public function calendar() {
		if ( null === $this->calendar ) {
			$this->calendar = new Souk_Tools_Slot_Calendar(
				Souk_Tools_Settings::slot_config(),
				current_datetime(),
				array( 'Souk_Tools_Order_Meta', 'count_orders_by_slot' )
			);
		}

		return $this->calendar;
	}

	/**
	 * True when customers must choose a slot.
	 *
	 * @return bool
	 */
	private function is_required() {
		return Souk_Tools_Settings::is_on( 'slots_required' );
	}

	/**
	 * Day choices: "Today, Friday 4 December", "Tomorrow, Saturday 5 December", "Monday 7 December".
	 *
	 * @return array<string, string> Date => label.
	 */
	public function date_options() {
		$options  = array();
		$today    = $this->calendar()->today();
		$tomorrow = current_datetime()->modify( '+1 day' )->format( 'Y-m-d' );

		foreach ( $this->calendar()->get_available_dates() as $date ) {
			$day = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, wp_timezone() );
			if ( ! $day ) {
				continue;
			}

			/* translators: Date format for the delivery day list, see https://www.php.net/manual/datetime.format.php */
			$label = wp_date( __( 'l j F', 'souk-tools' ), $day->getTimestamp() );
			if ( false === $label ) {
				$label = $date;
			}

			if ( $date === $today ) {
				/* translators: %s: date, for example "Friday 4 December". */
				$label = sprintf( __( 'Today, %s', 'souk-tools' ), $label );
			} elseif ( $date === $tomorrow ) {
				/* translators: %s: date, for example "Saturday 5 December". */
				$label = sprintf( __( 'Tomorrow, %s', 'souk-tools' ), $label );
			}

			$options[ $date ] = $label;
		}

		return $options;
	}

	/**
	 * Time choices, all of them. Which ones are free depends on the day.
	 *
	 * @return array<string, string> Slot => label.
	 */
	public function slot_options() {
		$options = array();

		foreach ( $this->calendar()->get_slots() as $slot ) {
			$options[ $slot ] = Souk_Tools_Order_Meta::format_slot( $slot );
		}

		return $options;
	}

	/**
	 * Checks a choice and explains the problem in words the customer understands.
	 *
	 * @param string $date Chosen date.
	 * @param string $slot Chosen slot.
	 * @return string Error message, or '' when the choice is fine.
	 */
	public function get_error( $date, $slot ) {
		if ( '' === $date && '' === $slot && ! $this->is_required() ) {
			return '';
		}

		if ( ! $this->calendar()->get_available_dates() ) {
			return __( 'Sorry, there are no delivery slots left at the moment. Please contact us to arrange your delivery.', 'souk-tools' );
		}

		$reason   = $this->calendar()->check( $date, $slot );
		$day_text = Souk_Tools_Order_Meta::format_date( $date );
		$time     = Souk_Tools_Order_Meta::format_slot( $slot );

		switch ( $reason ) {
			case Souk_Tools_Slot_Calendar::OK:
				return '';

			case Souk_Tools_Slot_Calendar::MISSING:
				return __( 'Please choose a delivery day and a delivery time.', 'souk-tools' );

			case Souk_Tools_Slot_Calendar::CLOSED:
				/* translators: %s: date */
				return sprintf( __( 'We do not deliver on %s. Please choose another day.', 'souk-tools' ), $day_text );

			case Souk_Tools_Slot_Calendar::TOO_LATE:
				/* translators: %s: date */
				return sprintf( __( 'It is too late to order for delivery on %s. Please choose another day.', 'souk-tools' ), $day_text );

			case Souk_Tools_Slot_Calendar::PAST_SLOT:
				/* translators: %s: time slot, for example "09:00 – 12:00" */
				return sprintf( __( 'The %s delivery time has already started today. Please choose a later time.', 'souk-tools' ), $time );

			case Souk_Tools_Slot_Calendar::FULL:
				/* translators: 1: time slot, for example "09:00 – 12:00", 2: date */
				return sprintf( __( 'The %1$s delivery time on %2$s is full. Please choose another time or day.', 'souk-tools' ), $time, $day_text );

			case Souk_Tools_Slot_Calendar::UNKNOWN_SLOT:
				return __( 'Please choose one of the delivery times in the list.', 'souk-tools' );

			default:
				return __( 'Please choose one of the delivery days in the list.', 'souk-tools' );
		}
	}

	/*
	 * Classic checkout.
	 */

	/**
	 * Prints the day and time fields after the order notes.
	 *
	 * @param WC_Checkout $checkout Checkout object.
	 * @return void
	 */
	public function render_classic_fields( $checkout ) {
		echo '<div class="souk-tools-delivery" id="souk-tools-delivery">';
		echo '<h3>' . esc_html__( 'Delivery', 'souk-tools' ) . '</h3>';

		if ( ! $this->calendar()->get_available_dates() ) {
			echo '<p>' . esc_html__( 'Sorry, there are no delivery slots left at the moment. Please contact us to arrange your delivery.', 'souk-tools' ) . '</p></div>';
			return;
		}

		woocommerce_form_field(
			self::DATE_FIELD,
			array(
				'type'     => 'select',
				'label'    => __( 'Delivery day', 'souk-tools' ),
				'required' => $this->is_required(),
				'options'  => array( '' => __( 'Choose a day', 'souk-tools' ) ) + $this->date_options(),
			),
			$checkout->get_value( self::DATE_FIELD )
		);

		woocommerce_form_field(
			self::SLOT_FIELD,
			array(
				'type'     => 'select',
				'label'    => __( 'Delivery time', 'souk-tools' ),
				'required' => $this->is_required(),
				'options'  => array( '' => __( 'Choose a time', 'souk-tools' ) ) + $this->slot_options(),
			),
			$checkout->get_value( self::SLOT_FIELD )
		);

		echo '</div>';
	}

	/**
	 * Reads the posted day and time of the classic checkout.
	 *
	 * WooCommerce has already checked the checkout nonce when the hooks that call this run.
	 *
	 * @return array{0: string, 1: string} Date and slot, '' when not sent.
	 */
	private function get_posted_choice() {
		// phpcs:disable WordPress.Security.NonceVerification.Missing -- Checked by WooCommerce, see above.
		$date = isset( $_POST[ self::DATE_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::DATE_FIELD ] ) ) : '';
		$slot = isset( $_POST[ self::SLOT_FIELD ] ) ? sanitize_text_field( wp_unslash( $_POST[ self::SLOT_FIELD ] ) ) : '';
		// phpcs:enable

		return array( $date, $slot );
	}

	/**
	 * Blocks the classic checkout when the chosen slot cannot be booked.
	 *
	 * @param array<string, mixed> $data   Posted checkout data.
	 * @param WP_Error             $errors Checkout errors.
	 * @return void
	 */
	public function validate_classic_fields( $data, $errors ) {
		list( $date, $slot ) = $this->get_posted_choice();

		$error = $this->get_error( $date, $slot );
		if ( '' !== $error ) {
			$errors->add( 'souk_tools_delivery', $error );
		}
	}

	/**
	 * Saves the classic checkout choice on the new order.
	 *
	 * @param WC_Order $order Order being created, saved by WooCommerce right after.
	 * @return void
	 */
	public function save_classic_fields( $order ) {
		list( $date, $slot ) = $this->get_posted_choice();

		if ( '' !== $date && '' !== $slot ) {
			Souk_Tools_Order_Meta::set( $order, $date, $slot );
		}
	}

	/**
	 * Loads the script that greys out full times, on both checkouts.
	 *
	 * @return void
	 */
	public function enqueue_checkout_script() {
		if ( ! is_checkout() || is_wc_endpoint_url() ) {
			return;
		}

		wp_enqueue_style( 'souk-tools-frontend', SOUK_TOOLS_URL . 'assets/css/frontend.css', array(), SOUK_TOOLS_VERSION );
		wp_enqueue_script(
			'souk-tools-checkout',
			SOUK_TOOLS_URL . 'assets/js/checkout.js',
			array(),
			SOUK_TOOLS_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_localize_script(
			'souk-tools-checkout',
			'soukToolsSlots',
			array(
				'availability' => $this->calendar()->get_availability(),
				/* translators: Added after a delivery time that cannot be chosen any more. */
				'fullLabel'    => __( '(not available)', 'souk-tools' ),
			)
		);
	}

	/*
	 * Block checkout.
	 */

	/**
	 * Registers the day and time fields in the block checkout, in the "order" area.
	 *
	 * WooCommerce shows registered fields on the order screens by itself. The plugin shows the
	 * slot on its own (Souk_Tools_Order_Meta) for both checkouts, so that is turned off here
	 * (show_in_order_confirmation), and the fields are not registered on admin screens.
	 *
	 * @return void
	 */
	public function register_block_fields() {
		if ( ! function_exists( 'woocommerce_register_additional_checkout_field' ) ) {
			return;
		}

		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}

		$dates = $this->date_options();

		// A select needs at least one option. Without free days, validate_block_fields() explains why.
		if ( ! $dates ) {
			return;
		}

		woocommerce_register_additional_checkout_field(
			array(
				'id'                         => self::BLOCK_DATE_FIELD,
				'label'                      => __( 'Delivery day', 'souk-tools' ),
				'optionalLabel'              => __( 'Delivery day (optional)', 'souk-tools' ),
				'location'                   => 'order',
				'type'                       => 'select',
				'required'                   => $this->is_required(),
				'show_in_order_confirmation' => false,
				'options'                    => $this->to_block_options( $dates ),
			)
		);

		woocommerce_register_additional_checkout_field(
			array(
				'id'                         => self::BLOCK_SLOT_FIELD,
				'label'                      => __( 'Delivery time', 'souk-tools' ),
				'optionalLabel'              => __( 'Delivery time (optional)', 'souk-tools' ),
				'location'                   => 'order',
				'type'                       => 'select',
				'required'                   => $this->is_required(),
				'show_in_order_confirmation' => false,
				'options'                    => $this->to_block_options( $this->slot_options() ),
			)
		);
	}

	/**
	 * Converts value => label pairs to the format of block checkout selects.
	 *
	 * @param array<string, string> $options Value => label.
	 * @return array<int, array{value: string, label: string}>
	 */
	private function to_block_options( $options ) {
		$block_options = array();

		foreach ( $options as $value => $label ) {
			$block_options[] = array(
				'value' => (string) $value,
				'label' => $label,
			);
		}

		return $block_options;
	}

	/**
	 * Checks the block checkout choice when the order is placed.
	 *
	 * @param WP_Error              $errors Errors to add to.
	 * @param array<string, string> $fields Field id => value, for the "order" area.
	 * @return void
	 */
	public function validate_block_fields( $errors, $fields ) {
		// WooCommerce also runs this hook when the checkout saves a draft (PUT request) while
		// the customer is still filling in the form. Only check when the order is placed (POST).
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_text_field( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		if ( 'POST' !== $method ) {
			return;
		}

		$date = (string) ( $fields[ self::BLOCK_DATE_FIELD ] ?? '' );
		$slot = (string) ( $fields[ self::BLOCK_SLOT_FIELD ] ?? '' );

		$error = $this->get_error( $date, $slot );
		if ( '' !== $error ) {
			$errors->add( 'souk_tools_delivery', $error );
		}
	}

	/**
	 * Copies the block checkout fields to the plugin's own order meta, so the order screens,
	 * the e-mails and the slot counts work the same for both checkouts.
	 *
	 * @param string  $key       Field id.
	 * @param mixed   $value     Field value.
	 * @param string  $group     Field group.
	 * @param WC_Data $wc_object Order or customer the value is saved on.
	 * @return void
	 */
	public function save_block_field( $key, $value, $group, $wc_object ) {
		if ( ! $wc_object instanceof WC_Order ) {
			return;
		}

		if ( self::BLOCK_DATE_FIELD === $key ) {
			$wc_object->update_meta_data( Souk_Tools_Order_Meta::DATE_KEY, sanitize_text_field( (string) $value ) );
		} elseif ( self::BLOCK_SLOT_FIELD === $key ) {
			$wc_object->update_meta_data( Souk_Tools_Order_Meta::SLOT_KEY, sanitize_text_field( (string) $value ) );
		}
	}
}
