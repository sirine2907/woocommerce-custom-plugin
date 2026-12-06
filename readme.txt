=== Souk Tools ===
Contributors: sirine2907
Tags: woocommerce, whatsapp, delivery slots, delivery date, checkout
Requires at least: 6.5
Tested up to: 7.1
Requires PHP: 8.1
Requires Plugins: woocommerce
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

WhatsApp order button and delivery day and time slots for WooCommerce shops that deliver themselves.

== Description ==

Souk Tools is made for small shops that take orders on WhatsApp and deliver with their own drivers.

**Order on WhatsApp**

* An "Order on WhatsApp" button under "Add to cart" on product pages, and under "Proceed to checkout" on the cart.
* WhatsApp opens with the order already written: product, chosen variation, quantity, price, total and link.
* You write the message yourself, with placeholders such as {product}, {quantity}, {total} and {items}.

**Delivery slots at checkout**

* Customers choose a delivery day and a time slot, in the block checkout and in the classic checkout.
* Set your time slots, how many days ahead customers can choose, your closed days and your holidays.
* Same-day cut-off: after this time, the first day offered is the next open day.
* Limit the number of orders per slot. Full slots are shown as not available.
* The choice is checked again when the order is placed.
* The slot is shown on the order screen, in a Delivery column in the orders list, in the order e-mails and on the customer's order page.

Works with High-Performance Order Storage (HPOS) on or off.

Translated into French and Arabic.

== Installation ==

1. Upload the plugin in Plugins > Add New > Upload Plugin, or unzip it into wp-content/plugins.
2. Activate it. WooCommerce must be active.
3. Open WooCommerce > Settings > Souk Tools, enter your WhatsApp number and set up your delivery slots.

== Frequently Asked Questions ==

= Which number format should I use? =

The international format with the country code, for example +216 20 123 456. Spaces, "+" and "00" are removed when you save.

= Do cancelled orders keep their slot? =

No. Only pending, processing, on-hold and completed orders count. Developers can change this list with the souk_tools_slot_order_statuses filter.

= What happens to my data if I delete the plugin? =

The plugin settings are deleted. Orders keep their delivery day and time.

== Changelog ==

= 1.0.0 =
* WhatsApp order button on product and cart pages, with editable messages.
* Delivery day and time slot picker for the block and classic checkout.
* Closed days, closed dates, same-day cut-off and a limit of orders per slot.
* Delivery slot on the order screen, the orders list, e-mails and the customer's order page.
* French and Arabic translations.
* Works with HPOS on or off.
