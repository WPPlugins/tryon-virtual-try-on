<?php
/**
 * The plugin's stored settings.
 *
 * @package TryOnVirtual
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads and writes the plugin's options.
 *
 * Two options: the API key on its own (never autoloaded, never sent to a browser) and one array
 * for everything else.
 */
class TryOn_Virtual_Options {

	const KEY_OPTION      = 'tryon_virtual_api_key';
	const SETTINGS_OPTION = 'tryon_virtual_settings';

	const BUTTON_SIZES  = array( 'small', 'medium', 'large' );
	const BUTTON_ALIGNS = array( 'left', 'center', 'right' );

	/**
	 * Settings a fresh install starts with.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'shop_slug'        => '',
			'shop_name'        => '',
			'connected_at'     => 0,
			'default_category' => '',
			'category_map'     => array(),
			'button'           => self::default_button(),
			'onboarding_done'  => false,
			'notice_dismissed' => false,
			'last_refresh'     => 0,
			'key_rejected'     => false,
			'last_slug'        => '',
			'key_source'       => '',
			'key_site'         => '',
		);
	}

	/**
	 * The try-on button's default look: dark, outlined in the theme's own way, full width.
	 *
	 * @return array
	 */
	public static function default_button() {
		return array(
			'label'         => '',
			'background'    => '#111111',
			'text_color'    => '#ffffff',
			'border_color'  => '#111111',
			'border_radius' => 4,
			'size'          => 'medium',
			'full_width'    => true,
			'align'         => 'left',
			'show_icon'     => true,
		);
	}

	/**
	 * Every setting, with defaults filled in.
	 *
	 * @return array
	 */
	public static function all() {
		$stored = get_option( self::SETTINGS_OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$merged = array_merge( self::defaults(), $stored );

		$merged['button']       = array_merge( self::default_button(), is_array( $merged['button'] ) ? $merged['button'] : array() );
		$merged['category_map'] = is_array( $merged['category_map'] ) ? $merged['category_map'] : array();

		return $merged;
	}

	/**
	 * One setting.
	 *
	 * @param string $name Setting name.
	 * @return mixed
	 */
	public static function get( $name ) {
		$all = self::all();
		return isset( $all[ $name ] ) ? $all[ $name ] : null;
	}

	/**
	 * Change some settings, keep the rest.
	 *
	 * @param array $changes Settings to change.
	 * @return void
	 */
	public static function update( array $changes ) {
		update_option( self::SETTINGS_OPTION, array_merge( self::all(), $changes ), true );
	}

	/**
	 * The stored API key, or '' when the store is not connected.
	 *
	 * @return string
	 */
	public static function api_key() {
		return (string) get_option( self::KEY_OPTION, '' );
	}

	/**
	 * Store the API key.
	 *
	 * @param string $key Key.
	 * @return void
	 */
	public static function set_api_key( $key ) {
		update_option( self::KEY_OPTION, $key, false );
	}

	/**
	 * Whether the store is connected to a TryOn account.
	 *
	 * @return bool
	 */
	public static function is_connected() {
		return '' !== self::api_key() && '' !== (string) self::get( 'shop_slug' );
	}

	/**
	 * Store a checked connection and pick up the store's try-on again. Both ways of connecting
	 * (one-click and a pasted key) end here, so they behave the same.
	 *
	 * @param string $key    API key, already accepted by TryOn.
	 * @param string $slug   Shop slug.
	 * @param string $name   Shop name; '' keeps the stored one for the same shop.
	 * @param string $source `connect` for a key one-click connect created (revoked on disconnect),
	 *                       `paste` for a key the merchant pasted (never revoked by the plugin).
	 * @return void
	 */
	public static function store_connection( $key, $slug, $name = '', $source = 'paste' ) {
		$key  = (string) $key;
		$slug = (string) $slug;
		$name = (string) $name;

		// A different TryOn account: links to the old account's products mean nothing there.
		$previous = (string) self::get( 'last_slug' );
		if ( '' !== $previous && $previous !== $slug ) {
			TryOn_Virtual_Product_Sync::forget_remote_links();
		}

		$changes = array(
			'shop_slug'    => $slug,
			'last_slug'    => $slug,
			'connected_at' => time(),
			'key_rejected' => false,
			'key_source'   => 'connect' === $source ? 'connect' : 'paste',
			// The site the one-click key belongs to: a database copy (staging) carries it along, and
			// must not revoke the live store's key when it disconnects.
			'key_site'     => 'connect' === $source ? site_url( '/' ) : '',
		);
		if ( '' !== $name ) {
			$changes['shop_name'] = $name;
		} elseif ( (string) self::get( 'shop_slug' ) !== $slug ) {
			$changes['shop_name'] = '';
		}

		self::set_api_key( $key );
		self::update( $changes );
		// The cached usage may be another key's.
		delete_transient( 'tryon_virtual_usage' );
		TryOn_Virtual_Product_Sync::ensure_refresh_scheduled();
		TryOn_Virtual_Product_Sync::refresh_states();

		// Products switched on before (an earlier connection) go out again with this account.
		$pending = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'meta_key'       => TryOn_Virtual_Product_Sync::META_ENABLED, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- one-off on connect.
				'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- one-off on connect.
				'no_found_rows'  => true,
			)
		);
		foreach ( $pending as $id ) {
			if ( ! TryOn_Virtual_Product_Sync::is_live( $id ) ) {
				TryOn_Virtual_Product_Sync::retry( $id );
			}
		}
	}

	/**
	 * Whether the stored key is a one-click key this very site created (and so may revoke). A
	 * database copy of the store (staging) has the live store's key and key_site, not its address.
	 *
	 * @return bool
	 */
	public static function owns_connect_key() {
		return 'connect' === self::get( 'key_source' )
			&& '' !== self::api_key()
			&& self::same_site( site_url( '/' ), (string) self::get( 'key_site' ) );
	}

	/**
	 * Whether two site addresses are the same site: host, port and path, ignoring the scheme
	 * and a trailing slash, so a store moving from http to https still owns its key.
	 *
	 * @param string $a One address.
	 * @param string $b The other.
	 * @return bool
	 */
	public static function same_site( $a, $b ) {
		$key = static function ( $url ) {
			$parts = wp_parse_url( (string) $url );
			if ( empty( $parts['host'] ) ) {
				return '';
			}
			$host = strtolower( $parts['host'] ) . ( isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '' );
			return $host . rtrim( isset( $parts['path'] ) ? $parts['path'] : '', '/' );
		};
		$ka = $key( $a );
		return '' !== $ka && $ka === $key( $b );
	}

	/**
	 * The site a copied one-click key belongs to, when this site is not it ('' otherwise).
	 *
	 * @return string
	 */
	public static function copied_from() {
		$key_site = (string) self::get( 'key_site' );
		if ( 'connect' !== self::get( 'key_source' ) || '' === $key_site || self::same_site( site_url( '/' ), $key_site ) ) {
			return '';
		}
		return $key_site;
	}

	/**
	 * Forget the connection. Product links stay in post meta so reconnecting the same account
	 * picks up where it left off.
	 *
	 * @return void
	 */
	public static function disconnect() {
		delete_option( self::KEY_OPTION );
		self::update(
			array(
				'shop_slug'    => '',
				'shop_name'    => '',
				'connected_at' => 0,
				'key_source'   => '',
				'key_site'     => '',
			)
		);
		delete_transient( 'tryon_virtual_usage' );
	}

	/**
	 * Clean a button style sent from the settings screen. Only known fields with valid values are
	 * kept; there is no free-form CSS.
	 *
	 * @param array $raw Submitted values.
	 * @return array
	 */
	public static function sanitize_button( $raw ) {
		$raw    = is_array( $raw ) ? $raw : array();
		$button = self::default_button();

		if ( isset( $raw['label'] ) ) {
			$button['label'] = sanitize_text_field( mb_substr( (string) $raw['label'], 0, 40 ) );
		}
		foreach ( array( 'background', 'text_color', 'border_color' ) as $color ) {
			if ( isset( $raw[ $color ] ) ) {
				$clean            = sanitize_hex_color( (string) $raw[ $color ] );
				$button[ $color ] = $clean ? $clean : $button[ $color ];
			}
		}
		if ( isset( $raw['border_radius'] ) ) {
			$button['border_radius'] = max( 0, min( 40, absint( $raw['border_radius'] ) ) );
		}
		if ( isset( $raw['size'] ) && in_array( $raw['size'], self::BUTTON_SIZES, true ) ) {
			$button['size'] = $raw['size'];
		}
		if ( isset( $raw['align'] ) && in_array( $raw['align'], self::BUTTON_ALIGNS, true ) ) {
			$button['align'] = $raw['align'];
		}
		if ( isset( $raw['full_width'] ) ) {
			$button['full_width'] = (bool) $raw['full_width'];
		}
		if ( isset( $raw['show_icon'] ) ) {
			$button['show_icon'] = (bool) $raw['show_icon'];
		}

		return $button;
	}
}
