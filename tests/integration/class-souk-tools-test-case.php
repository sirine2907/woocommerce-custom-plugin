<?php
/**
 * Base class of the integration tests.
 *
 * @package Souk_Tools
 */

use Automattic\WooCommerce\Internal\DataStores\Orders\CustomOrdersTableController;
use Automattic\WooCommerce\Internal\DataStores\Orders\DataSynchronizer;
use Automattic\WooCommerce\Internal\Features\FeaturesController;
use Automattic\WooCommerce\Utilities\OrderUtil;

/**
 * Helpers shared by the integration tests.
 */
abstract class Souk_Tools_Test_Case extends WP_UnitTestCase {

	/**
	 * Clean state before each test.
	 */
	public function set_up() {
		parent::set_up();
		Souk_Tools_Order_Meta::clear_slot_counts();
	}

	/**
	 * Runs each test twice: orders in the custom order tables (HPOS), then in posts.
	 *
	 * @return array
	 */
	public function storage_modes() {
		return array(
			'HPOS'  => array( true ),
			'posts' => array( false ),
		);
	}

	/**
	 * Switches order storage between the custom order tables (HPOS) and posts.
	 *
	 * @param bool $use_hpos True for HPOS.
	 */
	protected function use_hpos( $use_hpos ) {
		wc_get_container()->get( FeaturesController::class )->change_feature_enable( 'custom_order_tables', $use_hpos );
		update_option( CustomOrdersTableController::CUSTOM_ORDERS_TABLE_USAGE_ENABLED_OPTION, wc_bool_to_string( $use_hpos ) );
		update_option( DataSynchronizer::ORDERS_DATA_SYNC_ENABLED_OPTION, 'no' );

		$this->assertSame( $use_hpos, OrderUtil::custom_orders_table_usage_is_enabled(), 'Order storage did not switch.' );
	}

	/**
	 * Creates an order, with a delivery slot if one is given.
	 *
	 * @param string $date   Delivery date, '' for none.
	 * @param string $slot   Delivery slot, '' for none.
	 * @param string $status Order status.
	 * @return WC_Order
	 */
	protected function create_order( $date = '', $slot = '', $status = 'processing' ) {
		$order = wc_create_order();
		$order->set_billing_first_name( 'Amira' );

		if ( '' !== $date ) {
			Souk_Tools_Order_Meta::set( $order, $date, $slot );
		}

		$order->set_status( $status );
		$order->save();

		return $order;
	}
}
