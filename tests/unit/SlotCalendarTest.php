<?php
/**
 * Tests for the delivery slot rules.
 *
 * @package Souk_Tools
 */

use PHPUnit\Framework\TestCase;

/**
 * Souk_Tools_Slot_Calendar tests. "Now" is Friday 4 December 2026 in Tunis unless a test says otherwise.
 */
class SlotCalendarTest extends TestCase {

	/**
	 * Settings used by most tests.
	 *
	 * @var array
	 */
	private $config = array(
		'times'            => array( '09:00-12:00', '12:00-15:00', '15:00-18:00' ),
		'days_ahead'       => 5,
		'cutoff'           => '12:00',
		'max_orders'       => 2,
		'blocked_weekdays' => array( 7 ), // Sunday.
		'blocked_dates'    => array(),
	);

	/**
	 * Builds a calendar.
	 *
	 * @param string $now    Current time, "YYYY-MM-DD HH:MM".
	 * @param array  $counts Orders already booked: date => ( slot => count ).
	 * @param array  $config Settings to change.
	 * @return Souk_Tools_Slot_Calendar
	 */
	private function calendar( $now = '2026-12-04 10:30', array $counts = array(), array $config = array() ) {
		return new Souk_Tools_Slot_Calendar(
			array_merge( $this->config, $config ),
			new DateTimeImmutable( $now, new DateTimeZone( 'Africa/Tunis' ) ),
			function ( $date ) use ( $counts ) {
				return $counts[ $date ] ?? array();
			}
		);
	}

	public function test_today_is_offered_before_the_cutoff_with_only_the_times_not_started() {
		$calendar = $this->calendar( '2026-12-04 10:30' );

		$this->assertSame( '2026-12-04', $calendar->get_available_dates()[0] );
		// 09:00-12:00 has already started at 10:30.
		$this->assertSame( array( '12:00-15:00', '15:00-18:00' ), $calendar->get_free_slots( '2026-12-04' ) );
	}

	public function test_after_the_cutoff_the_first_day_offered_is_the_next_open_day() {
		$calendar = $this->calendar( '2026-12-04 12:00' );

		$this->assertSame( '2026-12-05', $calendar->get_available_dates()[0] );
		$this->assertSame( Souk_Tools_Slot_Calendar::TOO_LATE, $calendar->check( '2026-12-04', '15:00-18:00' ) );
	}

	public function test_closed_weekdays_and_closed_dates_are_skipped() {
		$calendar = $this->calendar( '2026-12-04 13:00', array(), array( 'blocked_dates' => array( '2026-12-08' ) ) );

		// Sunday 6 and the closed Tuesday 8 are not offered.
		$this->assertSame(
			array( '2026-12-05', '2026-12-07', '2026-12-09', '2026-12-10', '2026-12-11' ),
			$calendar->get_available_dates()
		);
		$this->assertSame( Souk_Tools_Slot_Calendar::CLOSED, $calendar->check( '2026-12-06', '09:00-12:00' ) );
		$this->assertSame( Souk_Tools_Slot_Calendar::CLOSED, $calendar->check( '2026-12-08', '09:00-12:00' ) );
	}

	public function test_a_full_slot_is_not_free_and_is_refused() {
		$calendar = $this->calendar( '2026-12-04 13:00', array( '2026-12-07' => array( '09:00-12:00' => 2 ) ) );

		$this->assertSame( array( '12:00-15:00', '15:00-18:00' ), $calendar->get_free_slots( '2026-12-07' ) );
		$this->assertSame( Souk_Tools_Slot_Calendar::FULL, $calendar->check( '2026-12-07', '09:00-12:00' ) );
		$this->assertSame( Souk_Tools_Slot_Calendar::OK, $calendar->check( '2026-12-07', '12:00-15:00' ) );
	}

	public function test_a_fully_booked_day_is_skipped_and_the_next_day_takes_its_place() {
		$full_day = array_fill_keys( $this->config['times'], 2 );
		$calendar = $this->calendar( '2026-12-04 13:00', array( '2026-12-05' => $full_day ) );

		$this->assertSame(
			array( '2026-12-07', '2026-12-08', '2026-12-09', '2026-12-10', '2026-12-11' ),
			$calendar->get_available_dates()
		);
	}

	public function test_no_limit_when_orders_per_slot_is_zero() {
		$calendar = $this->calendar( '2026-12-04 13:00', array( '2026-12-07' => array( '09:00-12:00' => 50 ) ), array( 'max_orders' => 0 ) );

		$this->assertSame( Souk_Tools_Slot_Calendar::OK, $calendar->check( '2026-12-07', '09:00-12:00' ) );
	}

	public function test_a_time_that_already_started_today_is_refused() {
		$calendar = $this->calendar( '2026-12-04 10:30' );

		$this->assertSame( Souk_Tools_Slot_Calendar::PAST_SLOT, $calendar->check( '2026-12-04', '09:00-12:00' ) );
		$this->assertSame( Souk_Tools_Slot_Calendar::OK, $calendar->check( '2026-12-04', '12:00-15:00' ) );
	}

	/**
	 * Choices the server must refuse, whatever the browser sent.
	 *
	 * @return array
	 */
	public function bad_choices() {
		return array(
			'nothing chosen'      => array( '', '', Souk_Tools_Slot_Calendar::MISSING ),
			'no time'             => array( '2026-12-07', '', Souk_Tools_Slot_Calendar::MISSING ),
			'not a date'          => array( 'tomorrow', '09:00-12:00', Souk_Tools_Slot_Calendar::NOT_OFFERED ),
			'impossible date'     => array( '2026-02-30', '09:00-12:00', Souk_Tools_Slot_Calendar::NOT_OFFERED ),
			'unknown time'        => array( '2026-12-07', '08:00-09:00', Souk_Tools_Slot_Calendar::UNKNOWN_SLOT ),
			'yesterday'           => array( '2026-12-03', '09:00-12:00', Souk_Tools_Slot_Calendar::TOO_LATE ),
			'too far ahead'       => array( '2027-01-15', '09:00-12:00', Souk_Tools_Slot_Calendar::NOT_OFFERED ),
			'script in the value' => array( '<script>', '09:00-12:00', Souk_Tools_Slot_Calendar::NOT_OFFERED ),
		);
	}

	/**
	 * The server refuses bad choices with the right reason.
	 *
	 * @dataProvider bad_choices
	 *
	 * @param string $date     Date sent.
	 * @param string $slot     Slot sent.
	 * @param string $expected Reason expected.
	 */
	public function test_bad_choices_are_refused( $date, $slot, $expected ) {
		$this->assertSame( $expected, $this->calendar()->check( $date, $slot ) );
	}

	public function test_availability_lists_the_free_times_of_each_day_on_offer() {
		$calendar     = $this->calendar( '2026-12-04 13:00', array( '2026-12-05' => array( '15:00-18:00' => 2 ) ) );
		$availability = $calendar->get_availability();

		$this->assertCount( 5, $availability );
		$this->assertSame( array( '09:00-12:00', '12:00-15:00' ), $availability['2026-12-05'] );
	}
}
