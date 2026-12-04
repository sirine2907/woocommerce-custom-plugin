<?php
/**
 * Tests for cleaning what the shop owner types in the settings.
 *
 * @package Souk_Tools
 */

use PHPUnit\Framework\TestCase;

/**
 * Souk_Tools_Settings parsing tests.
 */
class SettingsTest extends TestCase {

	public function test_time_slots_are_cleaned_sorted_and_deduplicated() {
		$text = "15:00-18:00\n9h00 - 12:00\n12:00–15:00\n\n18:00-15:00\nlunch\n09:00-12:00\n25:00-26:00";

		$this->assertSame(
			array( '09:00-12:00', '12:00-15:00', '15:00-18:00' ),
			Souk_Tools_Settings::parse_time_slots( $text )
		);
	}

	public function test_closed_dates_keep_only_real_dates() {
		$text = "2027-01-01\n2026-02-30\n 2026-12-25 \n25/12/2026\n2026-12-25";

		$this->assertSame( array( '2026-12-25', '2027-01-01' ), Souk_Tools_Settings::parse_dates( $text ) );
	}

	/**
	 * Phone numbers keep only their digits, in international format.
	 *
	 * @dataProvider phone_numbers
	 *
	 * @param string $typed    Number as typed.
	 * @param string $expected Number saved.
	 */
	public function test_phone_numbers_keep_only_the_digits( $typed, $expected ) {
		$this->assertSame( $expected, Souk_Tools_Settings::clean_phone_number( $typed ) );
	}

	/**
	 * Numbers written in different ways.
	 *
	 * @return array
	 */
	public function phone_numbers() {
		return array(
			'plus and spaces' => array( '+216 20 123 456', '21620123456' ),
			'00 prefix'       => array( '00216 20-123-456', '21620123456' ),
			'brackets'        => array( '(+216) 20.123.456', '21620123456' ),
			'empty'           => array( '', '' ),
		);
	}

	public function test_time_and_date_checks() {
		$this->assertTrue( Souk_Tools_Settings::is_time( '23:59' ) );
		$this->assertFalse( Souk_Tools_Settings::is_time( '24:00' ) );
		$this->assertFalse( Souk_Tools_Settings::is_time( '9:00' ) );
		$this->assertTrue( Souk_Tools_Settings::is_date( '2028-02-29' ) );
		$this->assertFalse( Souk_Tools_Settings::is_date( '2027-02-29' ) );
	}
}
