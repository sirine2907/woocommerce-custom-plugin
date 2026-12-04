<?php
/**
 * Tests for the WhatsApp message and link.
 *
 * @package Souk_Tools
 */

use PHPUnit\Framework\TestCase;

/**
 * Souk_Tools_WhatsApp_Button message tests.
 */
class WhatsAppMessageTest extends TestCase {

	public function test_placeholders_are_replaced() {
		$message = Souk_Tools_WhatsApp_Button::fill_template(
			"Hello {site}, I would like to order:\n{quantity} x {product}",
			array(
				'site'     => 'Dar Yasmine',
				'quantity' => '3',
				'product'  => 'Harissa',
			)
		);

		$this->assertSame( "Hello Dar Yasmine, I would like to order:\n3 x Harissa", $message );
	}

	public function test_unknown_placeholders_stay_visible() {
		$this->assertSame( 'Total: {totl}', Souk_Tools_WhatsApp_Button::fill_template( 'Total: {totl}', array( 'total' => '10' ) ) );
	}

	public function test_link_encodes_accents_arabic_and_line_breaks() {
		$message = "Bonjour, je voudrais 2 x Chéchia « rouge »\nعسل الزعتر & harissa?";
		$link    = Souk_Tools_WhatsApp_Button::build_link( '21620123456', $message );

		$this->assertStringStartsWith( 'https://wa.me/21620123456?text=', $link );
		$this->assertStringContainsString( 'Ch%C3%A9chia', $link );
		$this->assertStringContainsString( '%D8%B9%D8%B3%D9%84', $link ); // "عسل".
		$this->assertStringContainsString( '%0A', $link );
		$this->assertStringContainsString( '%26', $link ); // "&" must not start a new parameter.
		$this->assertStringNotContainsString( ' ', $link );
		$this->assertStringNotContainsString( '+', $link ); // Spaces are %20, not "+".

		// WhatsApp decodes the text back to exactly the same message.
		parse_str( (string) parse_url( $link, PHP_URL_QUERY ), $query ); // phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- WordPress is not loaded in unit tests.
		$this->assertSame( $message, $query['text'] );
	}
}
