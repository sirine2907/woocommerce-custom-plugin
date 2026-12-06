# Souk Tools

[![CI](https://github.com/sirine2907/woocommerce-custom-plugin/actions/workflows/ci.yml/badge.svg)](https://github.com/sirine2907/woocommerce-custom-plugin/actions/workflows/ci.yml)
![PHP 8.1+](https://img.shields.io/badge/PHP-8.1%2B-777bb4)
![WooCommerce 8.9+](https://img.shields.io/badge/WooCommerce-8.9%2B-7f54b3)
![PHPStan level 8](https://img.shields.io/badge/PHPStan-level%208-brightgreen)

A WooCommerce plugin for small shops that sell through WhatsApp and deliver themselves.
It adds two things:

- an **"Order on WhatsApp" button** on product and cart pages that opens WhatsApp with the order already written;
- a **delivery day and time slot picker** at checkout, with closed days, a same-day cut-off and a limit of orders per slot.

It works with the block checkout and the classic `[woocommerce_checkout]` shortcode, with
HPOS (custom order tables) on or off, and comes in English, French and Arabic.

| Product page | Checkout (block) | Checkout in Arabic |
| --- | --- | --- |
| ![WhatsApp button on a product page](docs/screenshots/product-whatsapp.png) | ![Delivery day and time in the block checkout](docs/screenshots/checkout-block.png) | ![The same fields in Arabic, right to left](docs/screenshots/checkout-block-ar.png) |

## Features

### WhatsApp order button

- Shown under "Add to cart" on product pages and under "Proceed to checkout" on the cart (block and classic cart).
- The message is written on the server from the real product, quantity, price and cart, so it is always up to date. On variable products the chosen variation is used.
- The shop owner edits the message in the settings with placeholders: `{product}`, `{quantity}`, `{price}`, `{total}`, `{url}`, `{site}` and, for the cart, `{items}`.

Message sent for 2 jars of harissa:

```text
Hello Dar Yasmine, I would like to order:
2 x Harissa artisanale du Cap Bon (380 g) (8,500 د.ت each)
Total: 17,000 د.ت
https://example.com/product/harissa-artisanale-du-cap-bon-380-g/
```

### Delivery slots

- Time slots typed one per line (`09:00-12:00`), shown for the next _N_ open days.
- **Closed days** of the week and **closed dates** (holidays) are never offered.
- **Same-day cut-off**: after this time, today is no longer offered.
- **Orders per slot**: a slot is full after this many orders. Full slots are greyed out and marked "(not available)".
- Slots that have already started today are not offered.
- The choice is **checked again on the server** when the order is placed, so an edited form, or a slot that filled up while the customer was on the page, cannot get through.
- The slot is saved with the order and shown on the admin order screen, as a **Delivery column** in the orders list, in the **order e-mails**, and on the customer's order page.

| Orders list | Order screen |
| --- | --- |
| ![Delivery column in the orders list](docs/screenshots/admin-orders.png) | ![Delivery slot on the order screen](docs/screenshots/admin-order.png) |

### Settings

Everything is in **WooCommerce → Settings → Souk Tools**, in two sections. Wrong values
(a phone number that is too short, a slot that ends before it starts, `2026-02-30`) are cleaned or refused with a message.

| WhatsApp | Delivery slots |
| --- | --- |
| ![WhatsApp settings](docs/screenshots/settings-whatsapp.png) | ![Delivery slot settings](docs/screenshots/settings-delivery.png) |

## Requirements

- WordPress 6.5 or later
- WooCommerce 8.9 or later (tested up to 11.3)
- PHP 8.1 or later

## Installation

1. Download `souk-tools.zip` from the [latest release](https://github.com/sirine2907/woocommerce-custom-plugin/releases/latest).
2. In WordPress, go to **Plugins → Add New → Upload Plugin** and upload the zip.
3. Activate it, then open **WooCommerce → Settings → Souk Tools** and enter your WhatsApp number.

## Translations

The plugin is translated into **French** (`fr_FR`) and **Arabic** (`ar`). WordPress picks
the language of the site. The template is `languages/souk-tools.pot`. The `.mo` and
`.l10n.php` files are built from the `.po` files with WP-CLI:

```bash
wp i18n make-pot . languages/souk-tools.pot --exclude=vendor,tests,docs
wp i18n make-mo languages
wp i18n make-php languages
```

## For developers

### How the slot rules work

`Souk_Tools_Slot_Calendar` holds all the rules (open days, cut-off, full slots). It is plain
PHP: it receives the settings, the current time and a function that counts orders per slot,
so it can be unit tested without WordPress. Both checkouts and the server-side check use it.

Order counts per slot are cached in a transient and cleared whenever an order is created,
updated, changes status or is deleted.

### Order data

| Meta key | Example |
| --- | --- |
| `_souk_tools_delivery_date` | `2026-12-08` |
| `_souk_tools_delivery_slot` | `09:00-12:00` |

Read it with `Souk_Tools_Order_Meta::get( $order )`, which returns `array( 'date' => ..., 'slot' => ... )` or `null`.

### Hooks

`souk_tools_slot_order_statuses` filters the order statuses that take a place in a slot.
The default is `pending`, `processing`, `on-hold` and `completed`, so cancelled, failed and
refunded orders free their slot.

```php
add_filter( 'souk_tools_slot_order_statuses', function ( $statuses ) {
	return array_diff( $statuses, array( 'pending' ) );
} );
```

### Running the checks

```bash
composer install

composer lint          # PHPCS with the WordPress Coding Standards
composer analyse       # PHPStan level 8, with WordPress and WooCommerce stubs
composer test          # unit tests, no WordPress needed
```

The integration tests load real WordPress and WooCommerce with a MySQL test database,
and run the order tests with HPOS on and off:

```bash
export WP_CORE_DIR=/path/to/wordpress          # a WordPress install (only its files are used)
export WC_DIR=/path/to/plugins/woocommerce     # default: $WP_CORE_DIR/wp-content/plugins/woocommerce
export WP_TESTS_DB_NAME=souk_tools_tests WP_TESTS_DB_USER=root WP_TESTS_DB_PASSWORD=
composer test:integration
```

GitHub Actions runs all of this on every push: coding standards and PHPStan, unit tests on
PHP 8.1 to 8.4, and integration tests with WordPress 7.1 and WooCommerce 11.3 on PHP 8.1 and 8.4.

### Project structure

```text
souk-tools.php                  plugin header, autoloader, HPOS and block checkout compatibility
uninstall.php                   deletes the plugin settings (orders keep their slot)
includes/
  class-plugin.php              starts everything once WooCommerce is loaded
  class-settings.php            reads and cleans the settings
  class-settings-page.php       the WooCommerce settings tab
  class-whatsapp-button.php     the button and the wa.me redirect
  class-slot-calendar.php       the slot rules (plain PHP)
  class-delivery-slots.php      the checkout fields, classic and block
  class-order-meta.php          saving and showing the slot on orders
assets/                         button style and the two small scripts
languages/                      .pot, French and Arabic translations
tests/unit/                     PHPUnit, no WordPress
tests/integration/              PHPUnit with the WordPress test suite and WooCommerce
docs/                           project brief and the README screenshots
```

## License

GPL-2.0-or-later, like WordPress and WooCommerce.
