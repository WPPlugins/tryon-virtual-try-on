<?php
/**
 * Plugin start-up.
 *
 * @package TryOnVirtual
 */

defined( 'ABSPATH' ) || exit;

/**
 * Starts the plugin's parts once WooCommerce is there.
 */
class TryOn_Virtual_Plugin {

	/**
	 * Start.
	 *
	 * @return void
	 */
	public static function init() {
		if ( ! class_exists( 'WooCommerce' ) ) {
			// WordPress 6.5+ refuses to activate without WooCommerce (Requires Plugins), so this only
			// happens when WooCommerce is switched off later.
			add_action( 'admin_notices', array( __CLASS__, 'missing_woocommerce_notice' ) );
			return;
		}

		TryOn_Virtual_Product_Sync::init();
		TryOn_Virtual_Storefront::init();
		TryOn_Virtual_Rest_Controller::init();
		TryOn_Virtual_Privacy::init();
		if ( is_admin() ) {
			TryOn_Virtual_Admin::init();
			TryOn_Virtual_Connect::init();
		}
	}

	/**
	 * Activation: nothing to set up beyond defaults; the setup notice takes it from there.
	 *
	 * @return void
	 */
	public static function activate() {
		if ( false === get_option( TryOn_Virtual_Options::SETTINGS_OPTION ) ) {
			add_option( TryOn_Virtual_Options::SETTINGS_OPTION, TryOn_Virtual_Options::defaults(), '', true );
		}
	}

	/**
	 * Deactivation: stop background jobs. Settings and product links stay for reactivation.
	 *
	 * @return void
	 */
	public static function deactivate() {
		if ( class_exists( 'TryOn_Virtual_Product_Sync' ) ) {
			TryOn_Virtual_Product_Sync::unschedule_all();
		}
	}

	/**
	 * Notice shown when WooCommerce is not active.
	 *
	 * @return void
	 */
	public static function missing_woocommerce_notice() {
		if ( ! current_user_can( 'activate_plugins' ) ) {
			return;
		}
		echo '<div class="notice notice-error"><p>' . esc_html__( 'TryOn Virtual needs WooCommerce. Activate WooCommerce to use try-on.', 'tryon-virtual-try-on' ) . '</p></div>';
	}
}
