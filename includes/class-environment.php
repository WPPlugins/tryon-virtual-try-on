<?php
/**
 * Where TryOn lives: production by default, staging when the site asks for it.
 *
 * @package TryOnVirtual
 */

defined( 'ABSPATH' ) || exit;

/**
 * The TryOn hosts the plugin talks to.
 *
 * Production unless wp-config.php defines `TRYON_VIRTUAL_ENV` as `staging`. Each URL can also be
 * replaced with a filter. There is deliberately no setting in the UI for this.
 */
class TryOn_Virtual_Environment {

	const HOSTS = array(
		'production' => array(
			'api'    => 'https://api.integration.tryonvirtual.com',
			'widget' => 'https://widget.tryonvirtual.com',
			'panel'  => 'https://panel.tryonvirtual.com',
		),
		'staging'    => array(
			'api'    => 'https://stg-api.integration.tryonvirtual.com',
			'widget' => 'https://stg-widget.tryonvirtual.com',
			'panel'  => 'https://stg-panel.tryonvirtual.com',
		),
	);

	/**
	 * `production` or `staging`.
	 *
	 * @return string
	 */
	public static function name() {
		$env = defined( 'TRYON_VIRTUAL_ENV' ) ? (string) TRYON_VIRTUAL_ENV : 'production';
		return isset( self::HOSTS[ $env ] ) ? $env : 'production';
	}

	/**
	 * Base URL of the public API, without a trailing slash (".../v1").
	 *
	 * @return string
	 */
	public static function api_base() {
		$url = self::HOSTS[ self::name() ]['api'] . '/v1';
		/**
		 * Filters the TryOn public API base URL.
		 *
		 * @param string $url Default URL, ending in /v1.
		 */
		return untrailingslashit( (string) apply_filters( 'tryon_virtual_api_base', $url ) );
	}

	/**
	 * Base URL of the TryOn API host (storefront endpoints live under /api/v1/tryon/ there).
	 *
	 * @return string
	 */
	public static function api_host() {
		return untrailingslashit( (string) apply_filters( 'tryon_virtual_api_host', self::HOSTS[ self::name() ]['api'] ) );
	}

	/**
	 * Base URL of the widget host that serves the storefront script.
	 *
	 * @return string
	 */
	public static function widget_base() {
		/**
		 * Filters the TryOn widget host.
		 *
		 * @param string $url Default URL.
		 */
		return untrailingslashit( (string) apply_filters( 'tryon_virtual_widget_base', self::HOSTS[ self::name() ]['widget'] ) );
	}

	/**
	 * A page of the TryOn panel, tagged so we know the visit came from the plugin.
	 *
	 * @param string $path Panel path, e.g. "/billing".
	 * @return string
	 */
	public static function panel_url( $path = '/' ) {
		$base = untrailingslashit( (string) apply_filters( 'tryon_virtual_panel_base', self::HOSTS[ self::name() ]['panel'] ) );
		return add_query_arg(
			array(
				'utm_source' => 'woocommerce-plugin',
				'utm_medium' => 'wp-admin',
			),
			$base . $path
		);
	}
}
