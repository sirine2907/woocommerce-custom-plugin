<?php
/**
 * Integration tests for the WhatsApp messages.
 *
 * @package Souk_Tools
 */

/**
 * Souk_Tools_WhatsApp_Button with real products and a real cart.
 */
class WhatsAppButtonTest extends Souk_Tools_Test_Case {

	/**
	 * Tunisian dinar prices, three decimals, like the demo shop.
	 */
	public function set_up() {
		parent::set_up();

		update_option( 'blogname', 'Dar Yasmine' );
		update_option( 'woocommerce_currency', 'TND' );
		update_option( 'woocommerce_price_num_decimals', 3 );
		update_option( 'woocommerce_price_decimal_sep', ',' );
		update_option( 'woocommerce_price_thousand_sep', ' ' );
		update_option( 'woocommerce_currency_pos', 'right_space' );
	}

	/**
	 * Creates a published simple product.
	 *
	 * @param string $name  Name.
	 * @param string $price Price.
	 * @return WC_Product_Simple
	 */
	private function create_product( $name, $price ) {
		$product = new WC_Product_Simple();
		$product->set_name( $name );
		$product->set_regular_price( $price );
		$product->set_status( 'publish' );
		$product->save();

		return $product;
	}

	public function test_product_message_has_the_name_quantity_and_prices() {
		$product = $this->create_product( 'عسل الزعتر 250 غ', '32' );

		$message = ( new Souk_Tools_WhatsApp_Button() )->product_message( $product->get_id(), 0, 3 );

		$this->assertStringStartsWith( 'Hello Dar Yasmine, I would like to order:', $message );
		$this->assertStringContainsString( '3 x عسل الزعتر 250 غ (32,000', $message );
		$this->assertStringContainsString( 'Total: 96,000', $message );
		$this->assertStringContainsString( $product->get_permalink(), $message );
		$this->assertStringNotContainsString( '&nbsp;', $message );
	}

	public function test_product_message_uses_the_chosen_variation_only_if_it_belongs_to_the_product() {
		$parent = new WC_Product_Variable();
		$parent->set_name( 'Chéchia' );
		$parent->set_status( 'publish' );
		$parent->save();

		$variation = new WC_Product_Variation();
		$variation->set_parent_id( $parent->get_id() );
		$variation->set_regular_price( '38' );
		$variation->save();

		$other  = $this->create_product( 'Harissa', '8.5' );
		$button = new Souk_Tools_WhatsApp_Button();

		$this->assertStringContainsString( '(38,000', $button->product_message( $parent->get_id(), $variation->get_id(), 1 ) );
		// A variation id from another product is ignored.
		$this->assertStringContainsString( '1 x Harissa (8,500', $button->product_message( $other->get_id(), $variation->get_id(), 1 ) );
	}

	public function test_quantity_is_kept_within_limits_and_hidden_products_give_no_message() {
		$button = new Souk_Tools_WhatsApp_Button();
		$draft  = $this->create_product( 'Secret', '5' );
		$draft->set_status( 'draft' );
		$draft->save();

		$this->assertSame( '', $button->product_message( $draft->get_id(), 0, 1 ) );
		$this->assertSame( '', $button->product_message( 999999, 0, 1 ) );

		$product = $this->create_product( 'Harissa', '1' );
		$this->assertStringContainsString( '1 x Harissa', $button->product_message( $product->get_id(), 0, 0 ) );
		$this->assertStringContainsString( '999 x Harissa', $button->product_message( $product->get_id(), 0, 50000 ) );
	}

	public function test_cart_message_lists_every_product_and_the_total() {
		wc_load_cart();
		WC()->cart->empty_cart();
		WC()->cart->add_to_cart( $this->create_product( 'Harissa du Cap Bon', '8.5' )->get_id(), 2 );
		WC()->cart->add_to_cart( $this->create_product( 'Huile d’olive « Chemlali »', '24' )->get_id(), 1 );
		WC()->cart->calculate_totals();

		$message = ( new Souk_Tools_WhatsApp_Button() )->cart_message();

		$this->assertStringContainsString( '- 2 x Harissa du Cap Bon (17,000', $message );
		$this->assertStringContainsString( '- 1 x Huile d’olive « Chemlali » (24,000', $message );
		$this->assertStringContainsString( 'Total: 41,000', $message );

		WC()->cart->empty_cart();
		$this->assertSame( '', ( new Souk_Tools_WhatsApp_Button() )->cart_message() );
	}
}
