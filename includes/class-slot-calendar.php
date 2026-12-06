<?php
/**
 * Delivery slot rules: which days and times can still be booked.
 *
 * This class only does date maths. It does not call WordPress or WooCommerce: the settings,
 * the current time and the number of orders per slot are passed in. That keeps the rules easy
 * to read and easy to unit test.
 *
 * @package Souk_Tools
 */

defined( 'ABSPATH' ) || exit;

/**
 * Works out the delivery days and time slots a customer can choose.
 */
class Souk_Tools_Slot_Calendar {

	/**
	 * How far ahead to look for open days, in calendar days.
	 */
	const MAX_DAYS_TO_SCAN = 90;

	// Reasons returned by check().
	const OK           = '';
	const MISSING      = 'missing';
	const CLOSED       = 'closed';
	const TOO_LATE     = 'too_late';
	const NOT_OFFERED  = 'not_offered';
	const UNKNOWN_SLOT = 'unknown_slot';
	const PAST_SLOT    = 'past_slot';
	const FULL         = 'full';

	/**
	 * Time slots such as "09:00-12:00", sorted.
	 *
	 * @var string[]
	 */
	private $slots;

	/**
	 * Number of open days to offer.
	 *
	 * @var int
	 */
	private $days_ahead;

	/**
	 * Same-day cut-off, "HH:MM".
	 *
	 * @var string
	 */
	private $cutoff;

	/**
	 * Orders allowed per slot, 0 for no limit.
	 *
	 * @var int
	 */
	private $max_orders;

	/**
	 * Closed days of the week, 1 (Monday) to 7 (Sunday).
	 *
	 * @var int[]
	 */
	private $blocked_weekdays;

	/**
	 * Closed dates, "YYYY-MM-DD".
	 *
	 * @var string[]
	 */
	private $blocked_dates;

	/**
	 * Current time, in the shop's time zone.
	 *
	 * @var DateTimeImmutable
	 */
	private $now;

	/**
	 * Returns the number of orders per slot for a date: fn( string $date ): array<string, int>.
	 *
	 * @var callable
	 */
	private $count_orders;

	/**
	 * Remembers the available dates, they are needed several times per request.
	 *
	 * @var string[]|null
	 */
	private $available_dates = null;

	/**
	 * Sets up the calendar.
	 *
	 * @param array<string, mixed> $config       Settings, see Souk_Tools_Settings::slot_config().
	 * @param DateTimeImmutable    $now          Current time in the shop's time zone.
	 * @param callable             $count_orders fn( string $date ): array<string, int> orders per slot.
	 */
	public function __construct( array $config, DateTimeImmutable $now, callable $count_orders ) {
		$this->slots            = array_values( $config['times'] ?? array() );
		$this->days_ahead       = max( 1, (int) ( $config['days_ahead'] ?? 7 ) );
		$this->cutoff           = (string) ( $config['cutoff'] ?? '12:00' );
		$this->max_orders       = max( 0, (int) ( $config['max_orders'] ?? 0 ) );
		$this->blocked_weekdays = array_map( 'intval', $config['blocked_weekdays'] ?? array() );
		$this->blocked_dates    = array_values( $config['blocked_dates'] ?? array() );
		$this->now              = $now;
		$this->count_orders     = $count_orders;
	}

	/**
	 * All time slots, whether free or not.
	 *
	 * @return string[]
	 */
	public function get_slots() {
		return $this->slots;
	}

	/**
	 * Today's date, "YYYY-MM-DD".
	 *
	 * @return string
	 */
	public function today() {
		return $this->now->format( 'Y-m-d' );
	}

	/**
	 * The days a customer can choose: open days with at least one free slot.
	 *
	 * @return string[] Dates, "YYYY-MM-DD", earliest first.
	 */
	public function get_available_dates() {
		if ( null !== $this->available_dates ) {
			return $this->available_dates;
		}

		$dates = array();
		$day   = $this->now->setTime( 0, 0 );

		for ( $i = 0; $i < self::MAX_DAYS_TO_SCAN; $i++ ) {
			$date = $day->format( 'Y-m-d' );

			if ( $this->is_open_day( $date ) && ! $this->is_too_late_for( $date ) && $this->get_free_slots( $date ) ) {
				$dates[] = $date;

				if ( count( $dates ) === $this->days_ahead ) {
					break;
				}
			}

			$day = $day->modify( '+1 day' );
		}

		$this->available_dates = $dates;

		return $dates;
	}

	/**
	 * The slots that can still be booked on a date: not full and, today, not started yet.
	 *
	 * @param string $date "YYYY-MM-DD".
	 * @return string[]
	 */
	public function get_free_slots( $date ) {
		$counts = $this->max_orders > 0 ? call_user_func( $this->count_orders, $date ) : array();
		$free   = array();

		foreach ( $this->slots as $slot ) {
			if ( $this->has_started( $date, $slot ) ) {
				continue;
			}

			if ( $this->max_orders > 0 && ( $counts[ $slot ] ?? 0 ) >= $this->max_orders ) {
				continue;
			}

			$free[] = $slot;
		}

		return $free;
	}

	/**
	 * Free slots for every available date, for the checkout script.
	 *
	 * @return array<string, string[]> Date => free slots.
	 */
	public function get_availability() {
		$availability = array();

		foreach ( $this->get_available_dates() as $date ) {
			$availability[ $date ] = $this->get_free_slots( $date );
		}

		return $availability;
	}

	/**
	 * Checks a customer's choice. This is the server-side check run when the order is placed.
	 *
	 * @param string $date Chosen date, "YYYY-MM-DD".
	 * @param string $slot Chosen slot, "HH:MM-HH:MM".
	 * @return string One of the class constants: self::OK ('') when the slot can be booked.
	 */
	public function check( $date, $slot ) {
		$date = (string) $date;
		$slot = (string) $slot;

		if ( '' === $date || '' === $slot ) {
			return self::MISSING;
		}

		if ( ! $this->is_valid_date( $date ) ) {
			return self::NOT_OFFERED;
		}

		if ( ! in_array( $slot, $this->slots, true ) ) {
			return self::UNKNOWN_SLOT;
		}

		if ( ! $this->is_open_day( $date ) ) {
			return self::CLOSED;
		}

		if ( $this->is_too_late_for( $date ) ) {
			return self::TOO_LATE;
		}

		if ( $this->has_started( $date, $slot ) ) {
			return self::PAST_SLOT;
		}

		if ( ! in_array( $slot, $this->get_free_slots( $date ), true ) ) {
			return self::FULL;
		}

		// Open, in time and free, but further away than the days on offer.
		if ( ! in_array( $date, $this->get_available_dates(), true ) ) {
			return self::NOT_OFFERED;
		}

		return self::OK;
	}

	/**
	 * True when deliveries happen on that date: not a closed weekday or a closed date.
	 *
	 * @param string $date "YYYY-MM-DD".
	 * @return bool
	 */
	public function is_open_day( $date ) {
		$weekday = (int) $this->date( $date )->format( 'N' );

		return ! in_array( $weekday, $this->blocked_weekdays, true )
			&& ! in_array( $date, $this->blocked_dates, true );
	}

	/**
	 * True when it is too late to order for that date: it is in the past, or it is today
	 * and the same-day cut-off time has passed.
	 *
	 * @param string $date "YYYY-MM-DD".
	 * @return bool
	 */
	public function is_too_late_for( $date ) {
		$today = $this->today();

		if ( $date < $today ) {
			return true;
		}

		return $date === $today && $this->now->format( 'H:i' ) >= $this->cutoff;
	}

	/**
	 * True when the slot is today and its start time has passed.
	 *
	 * @param string $date "YYYY-MM-DD".
	 * @param string $slot "HH:MM-HH:MM".
	 * @return bool
	 */
	private function has_started( $date, $slot ) {
		if ( $date !== $this->today() ) {
			return $date < $this->today();
		}

		$start = substr( $slot, 0, 5 );

		return $this->now->format( 'H:i' ) >= $start;
	}

	/**
	 * True for a real date written "YYYY-MM-DD".
	 *
	 * @param string $date Date to check.
	 * @return bool
	 */
	private function is_valid_date( $date ) {
		$parsed = DateTimeImmutable::createFromFormat( '!Y-m-d', $date, $this->now->getTimezone() );

		return $parsed && $parsed->format( 'Y-m-d' ) === $date;
	}

	/**
	 * Turns "YYYY-MM-DD" into a date at midnight in the shop's time zone.
	 *
	 * @param string $date "YYYY-MM-DD".
	 * @return DateTimeImmutable
	 */
	private function date( $date ) {
		return new DateTimeImmutable( $date, $this->now->getTimezone() );
	}
}
