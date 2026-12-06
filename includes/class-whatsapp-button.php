<?php
/**
 * "Order on WhatsApp" button on product and cart pages.
 *
 * The button does not link to wa.me directly. It links to this shop with
 * ?souk-tools-whatsapp=product (or =cart). The plugin then writes the message from the real
 * product, quantity and price, or from the current cart, and redirects to wa.me. This way the
 * message is always up to date, even when the customer changes quantities without reloading.
 *
 * @package Souk_Tools
 */

defined( 'ABSPATH' ) || exit;

/**
 * WhatsApp order button.
 */
class Souk_Tools_WhatsApp_Button {

	/**
	 * Query string key that triggers the redirect to WhatsApp.
	 */
	const QUERY_KEY = 'souk-tools-whatsapp';

	/**
	 * Most items that can be ordered in one go from a product page.
	 */
	const MAX_QUANTITY = 999;

	/**
	 * Hooks the button into the product and cart pages.
	 *
	 * @return void
	 */
	public function register_hooks() {
		add_action( 'woocommerce_after_add_to_cart_button', array( $this, 'render_product_button' ) );
		add_action( 'woocommerce_proceed_to_checkout', array( $this, 'render_cart_button' ), 30 );
		add_filter( 'render_block_woocommerce/proceed-to-checkout-block', array( $this, 'add_button_to_cart_block' ) );
		add_action( 'template_redirect', array( $this, 'maybe_redirect_to_whatsapp' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_assets' ) );
	}

	/**
	 * True when the button is switched on and a number is saved.
	 *
	 * @return bool
	 */
	public function is_ready() {
		return Souk_Tools_Settings::is_on( 'whatsapp_enabled' ) && '' !== $this->get_number();
	}

	/**
	 * The shop's WhatsApp number, digits only.
	 *
	 * @return string
	 */
	private function get_number() {
		return Souk_Tools_Settings::clean_phone_number( (string) Souk_Tools_Settings::get( 'whatsapp_number' ) );
	}

	/**
	 * Replaces the {placeholders} of a message template.
	 *
	 * Unknown placeholders are left as they are, so a typo in the settings stays visible.
	 *
	 * @param string                $template Message with placeholders such as {product}.
	 * @param array<string, string> $values   Placeholder name => value, without braces.
	 * @return string
	 */
	public static function fill_template( $template, array $values ) {
		$pairs = array();
		foreach ( $values as $name => $value ) {
			$pairs[ '{' . $name . '}' ] = (string) $value;
		}

		return trim( strtr( (string) $template, $pairs ) );
	}

	/**
	 * Builds the wa.me link that opens a chat with the message already typed.
	 *
	 * Every part goes through rawurlencode(): spaces become %20, line breaks %0A, and accents
	 * and Arabic letters their UTF-8 bytes, which is what WhatsApp expects.
	 *
	 * @param string $number  Phone number, international format, digits only.
	 * @param string $message Message text.
	 * @return string
	 */
	public static function build_link( $number, $message ) {
		return 'https://wa.me/' . rawurlencode( (string) $number ) . '?text=' . rawurlencode( (string) $message );
	}

	/**
	 * Turns a price into plain text for the message, for example "12,500 DT".
	 *
	 * @param float $amount Price.
	 * @return string
	 */
	private function plain_price( $amount ) {
		$text = html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' );

		// wc_price() puts a non-breaking space between the number and the currency.
		return trim( str_replace( "\xC2\xA0", ' ', $text ) );
	}

	/**
	 * Shop name used in {site}.
	 *
	 * @return string
	 */
	private function site_name() {
		return html_entity_decode( get_bloginfo( 'name' ), ENT_QUOTES, 'UTF-8' );
	}

	/**
	 * Button HTML.
	 *
	 * @param string $url     Link target.
	 * @param string $context "product" or "cart", used by the script and the CSS.
	 * @return string
	 */
	private function button_html( $url, $context ) {
		$icon = '<svg class="souk-tools-whatsapp__icon" viewBox="0 0 24 24" width="20" height="20" aria-hidden="true" focusable="false">'
			. '<path fill="currentColor" d="M12 2a10 10 0 0 0-8.6 15.1L2 22l5-1.3A10 10 0 1 0 12 2Zm0 18.2a8.2 8.2 0 0 1-4.2-1.2l-.3-.2-3 .8.8-2.9-.2-.3A8.2 8.2 0 1 1 12 20.2Zm4.5-6.1c-.2-.1-1.5-.7-1.7-.8-.2-.1-.4-.1-.6.1l-.8 1c-.1.2-.3.2-.5.1a6.7 6.7 0 0 1-3.3-2.9c-.2-.4.3-.4.8-1.3.1-.2 0-.3 0-.4l-.8-1.9c-.2-.5-.4-.4-.6-.4h-.5c-.2 0-.4.1-.7.3-.2.3-.9.9-.9 2.2s.9 2.5 1 2.7c.1.2 1.8 2.8 4.4 3.9 1.6.7 2.3.8 3.1.6.5-.1 1.5-.6 1.7-1.2.2-.6.2-1.1.2-1.2-.1-.1-.3-.2-.5-.3Z"/>'
			. '</svg>';

		return sprintf(
			'<a class="souk-tools-whatsapp souk-tools-whatsapp--%1$s" href="%2$s" target="_blank" rel="nofollow noopener" data-souk-tools-whatsapp="%1$s">%3$s<span>%4$s</span></a>',
			esc_attr( $context ),
			esc_url( $url ),
			$icon,
			esc_html( (string) Souk_Tools_Settings::get( 'whatsapp_label' ) )
		);
	}

	/**
	 * Link to the redirect, for a product. The script updates quantity and variation on click.
	 *
	 * @param WC_Product $product Product.
	 * @return string
	 */
	private function product_redirect_url( $product ) {
		return add_query_arg(
			array(
				self::QUERY_KEY => 'product',
				'product_id'    => $product->get_id(),
				'quantity'      => 1,
			),
			home_url( '/' )
		);
	}

	/**
	 * Prints the button next to "Add to cart" on a product page.
	 *
	 * @return void
	 */
	public function render_product_button() {
		global $product;

		if ( ! $this->is_ready() || ! Souk_Tools_Settings::is_on( 'whatsapp_on_product' ) ) {
			return;
		}

		// Grouped products have one quantity per child and external products are sold elsewhere.
		if ( ! $product instanceof WC_Product || $product->is_type( array( 'grouped', 'external' ) ) ) {
			return;
		}

		echo $this->button_html( $this->product_redirect_url( $product ), 'product' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in button_html().
	}

	/**
	 * Prints the button under "Proceed to checkout" on the classic cart page.
	 *
	 * @return void
	 */
	public function render_cart_button() {
		if ( $this->should_show_on_cart() ) {
			echo $this->button_html( add_query_arg( self::QUERY_KEY, 'cart', home_url( '/' ) ), 'cart' ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in button_html().
		}
	}

	/**
	 * Adds the button under "Proceed to checkout" in the cart block.
	 *
	 * @param string $block_content Block HTML.
	 * @return string
	 */
	public function add_button_to_cart_block( $block_content ) {
		if ( ! $this->should_show_on_cart() ) {
			return $block_content;
		}

		return $block_content . $this->button_html( add_query_arg( self::QUERY_KEY, 'cart', home_url( '/' ) ), 'cart' );
	}

	/**
	 * True when the cart button should be shown.
	 *
	 * @return bool
	 */
	private function should_show_on_cart() {
		return $this->is_ready()
			&& Souk_Tools_Settings::is_on( 'whatsapp_on_cart' )
			&& WC()->cart
			&& ! WC()->cart->is_empty();
	}

	/**
	 * Handles ?souk-tools-whatsapp=product|cart: writes the message and sends the visitor to WhatsApp.
	 *
	 * This only reads the product or the cart and changes nothing, so it needs no nonce.
	 *
	 * @return void
	 */
	public function maybe_redirect_to_whatsapp() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only link, see above.
		if ( ! isset( $_GET[ self::QUERY_KEY ] ) || ! $this->is_ready() ) {
			return;
		}

		$type    = sanitize_key( wp_unslash( $_GET[ self::QUERY_KEY ] ) );
		$message = '';

		if ( 'product' === $type ) {
			$message = $this->product_message(
				absint( $_GET['product_id'] ?? 0 ),
				absint( $_GET['variation_id'] ?? 0 ),
				absint( $_GET['quantity'] ?? 1 )
			);
		} elseif ( 'cart' === $type ) {
			$message = $this->cart_message();
		}
		// phpcs:enable

		if ( '' === $message ) {
			// Unknown product or empty cart: go back to the shop instead of sending an empty message.
			wp_safe_redirect( wc_get_page_permalink( 'cart' === $type ? 'cart' : 'shop' ) );
			exit;
		}

		$this->redirect_to_whatsapp( self::build_link( $this->get_number(), $message ) );
	}

	/**
	 * Sends the visitor to a wa.me link.
	 *
	 * The usual wp_safe_redirect() cannot be used: it removes every "%0A" from the URL to block
	 * header injection, and %0A is how WhatsApp receives line breaks. The URL is built by
	 * build_link(), where every part goes through rawurlencode(), so it cannot contain a raw
	 * line break and is safe to send as it is.
	 *
	 * @param string $url wa.me link.
	 * @return void
	 */
	private function redirect_to_whatsapp( $url ) {
		if ( ! str_starts_with( $url, 'https://wa.me/' ) || preg_match( '/[\r\n]/', $url ) ) {
			wp_safe_redirect( home_url( '/' ) );
			exit;
		}

		nocache_headers();
		header( 'X-Robots-Tag: noindex, nofollow' );
		header( 'Location: ' . $url, true, 302 );
		exit;
	}

	/**
	 * Writes the product page message.
	 *
	 * @param int $product_id   Product id.
	 * @param int $variation_id Chosen variation id, 0 for simple products.
	 * @param int $quantity     Quantity.
	 * @return string Empty when the product cannot be ordered.
	 */
	public function product_message( $product_id, $variation_id, $quantity ) {
		$product = wc_get_product( $product_id );

		if ( ! $product || 'publish' !== $product->get_status() || ! $product->is_visible() ) {
			return '';
		}

		// Use the chosen variation, but only if it really belongs to this product.
		if ( $variation_id && $product->is_type( 'variable' ) ) {
			$variation = wc_get_product( $variation_id );
			if ( $variation && $variation->get_parent_id() === $product->get_id() ) {
				$product = $variation;
			}
		}

		$quantity = min( max( 1, $quantity ), self::MAX_QUANTITY );
		$price    = (float) wc_get_price_to_display( $product );

		return self::fill_template(
			(string) Souk_Tools_Settings::get( 'whatsapp_product_message' ),
			array(
				'product'  => html_entity_decode( $product->get_name(), ENT_QUOTES, 'UTF-8' ),
				'quantity' => (string) $quantity,
				'price'    => $this->plain_price( $price ),
				'total'    => $this->plain_price( $price * $quantity ),
				'url'      => $product->get_permalink(),
				'site'     => $this->site_name(),
			)
		);
	}

	/**
	 * Writes the cart page message: one line per product, then the total.
	 *
	 * @return string Empty when the cart is empty.
	 */
	public function cart_message() {
		$cart = WC()->cart;

		if ( ! $cart || $cart->is_empty() ) {
			return '';
		}

		$lines = array();
		foreach ( $cart->get_cart() as $item ) {
			$product = $item['data'];

			$lines[] = sprintf(
				'- %1$d x %2$s (%3$s)',
				$item['quantity'],
				html_entity_decode( $product->get_name(), ENT_QUOTES, 'UTF-8' ),
				$this->plain_price( (float) $item['line_subtotal'] + (float) $item['line_subtotal_tax'] )
			);
		}

		return self::fill_template(
			(string) Souk_Tools_Settings::get( 'whatsapp_cart_message' ),
			array(
				'items' => implode( "\n", $lines ),
				'total' => $this->plain_price( (float) $cart->get_total( 'edit' ) ),
				'site'  => $this->site_name(),
			)
		);
	}

	/**
	 * Loads the button style, and the product page script.
	 *
	 * @return void
	 */
	public function enqueue_assets() {
		if ( ! $this->is_ready() || ! ( is_product() || is_cart() ) ) {
			return;
		}

		wp_enqueue_style( 'souk-tools-frontend', SOUK_TOOLS_URL . 'assets/css/frontend.css', array(), SOUK_TOOLS_VERSION );

		if ( is_product() ) {
			wp_enqueue_script(
				'souk-tools-whatsapp',
				SOUK_TOOLS_URL . 'assets/js/whatsapp.js',
				array(),
				SOUK_TOOLS_VERSION,
				array(
					'in_footer' => true,
					'strategy'  => 'defer',
				)
			);
			wp_localize_script(
				'souk-tools-whatsapp',
				'soukToolsWhatsApp',
				array( 'chooseOptions' => __( 'Please choose the product options first.', 'souk-tools' ) )
			);
		}
	}
}
