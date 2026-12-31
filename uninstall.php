<?php
/**
 * Uninstall: remove everything this plugin stored in WordPress.
 *
 * Products in the merchant's TryOn account are left alone: the account belongs to the merchant,
 * and reinstalling picks them up again by their WooCommerce ids.
 *
 * @package TryOnVirtual
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

delete_option( 'tryon_virtual_api_key' );
delete_option( 'tryon_virtual_settings' );
delete_transient( 'tryon_virtual_usage' );

foreach ( array( '_tryon_virtual_enabled', '_tryon_virtual_id', '_tryon_virtual_state', '_tryon_virtual_images_hash', '_tryon_virtual_sent', '_tryon_virtual_error', '_tryon_virtual_category', '_tryon_virtual_queued', '_tryon_virtual_attempts' ) as $tryon_virtual_meta_key ) {
	delete_post_meta_by_key( $tryon_virtual_meta_key );
}

if ( function_exists( 'as_unschedule_all_actions' ) ) {
	foreach ( array( 'tryon_virtual_sync_product', 'tryon_virtual_disable_product', 'tryon_virtual_refresh_states', 'tryon_virtual_refresh_states_soon', 'tryon_virtual_enable_page' ) as $tryon_virtual_hook ) {
		as_unschedule_all_actions( $tryon_virtual_hook, null, 'tryon-virtual' );
	}
}
