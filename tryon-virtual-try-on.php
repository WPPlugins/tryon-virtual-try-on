<?php
/**
 * Plugin Name:          TryOn Virtual – AI Virtual Try-On for WooCommerce
 * Description:          AI virtual try-on for WooCommerce. Shoppers upload a photo and see your product on themselves, right on the product page.
 * Version:              1.1.0
 * Requires at least:    6.5
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * Author:               TryOn Virtual
 * Author URI:           https://tryonvirtual.com
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          tryon-virtual-try-on
 * WC requires at least: 8.0
 * WC tested up to:      11.4
 *
 * @package TryOnVirtual
 */

defined( 'ABSPATH' ) || exit;

define( 'TRYON_VIRTUAL_VERSION', '1.1.0' );
define( 'TRYON_VIRTUAL_FILE', __FILE__ );
define( 'TRYON_VIRTUAL_DIR', plugin_dir_path( __FILE__ ) );
define( 'TRYON_VIRTUAL_URL', plugin_dir_url( __FILE__ ) );

require_once TRYON_VIRTUAL_DIR . 'includes/class-environment.php';
require_once TRYON_VIRTUAL_DIR . 'includes/class-options.php';
require_once TRYON_VIRTUAL_DIR . 'includes/class-api-client.php';
require_once TRYON_VIRTUAL_DIR . 'includes/class-categories.php';
require_once TRYON_VIRTUAL_DIR . 'includes/class-product-sync.php';
require_once TRYON_VIRTUAL_DIR . 'includes/class-storefront.php';
require_once TRYON_VIRTUAL_DIR . 'includes/class-connect.php';
require_once TRYON_VIRTUAL_DIR . 'includes/class-rest-controller.php';
require_once TRYON_VIRTUAL_DIR . 'includes/class-admin.php';
require_once TRYON_VIRTUAL_DIR . 'includes/class-privacy.php';
require_once TRYON_VIRTUAL_DIR . 'includes/class-plugin.php';

// WooCommerce features this plugin is known to work with. It reads products only and never
// touches orders or the cart/checkout, so both declarations are true without any extra code.
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', TRYON_VIRTUAL_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', TRYON_VIRTUAL_FILE, true );
		}
	}
);

register_activation_hook( __FILE__, array( 'TryOn_Virtual_Plugin', 'activate' ) );
register_deactivation_hook( __FILE__, array( 'TryOn_Virtual_Plugin', 'deactivate' ) );

add_action( 'plugins_loaded', array( 'TryOn_Virtual_Plugin', 'init' ) );
