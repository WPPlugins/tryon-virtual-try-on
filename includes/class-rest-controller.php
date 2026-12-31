<?php
/**
 * REST routes behind the wp-admin screens.
 *
 * @package TryOnVirtual
 */

defined( 'ABSPATH' ) || exit;

/**
 * The admin app talks only to these routes. They call TryOn with the stored API key, which never
 * reaches the browser. Every route needs the `manage_woocommerce` capability.
 */
class TryOn_Virtual_Rest_Controller {

	const NS = 'tryon-virtual/v1';

	/**
	 * Hook up.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Register the routes.
	 *
	 * @return void
	 */
	public static function register_routes() {
		$routes = array(
			'/state'                         => array( 'GET', 'get_state' ),
			'/connect'                       => array( 'POST', 'connect' ),
			'/connect/start'                 => array( 'POST', 'connect_start' ),
			'/disconnect'                    => array( 'POST', 'disconnect' ),
			'/settings'                      => array( 'POST', 'save_settings' ),
			'/onboarding'                    => array( 'POST', 'save_onboarding' ),
			'/products'                      => array( 'GET', 'list_products' ),
			'/products/enable'               => array( 'POST', 'enable_products' ),
			'/products/disable'              => array( 'POST', 'disable_products' ),
			'/products/enable-all'           => array( 'POST', 'enable_all' ),
			'/products/(?P<id>\d+)/category' => array( 'POST', 'set_product_category' ),
			'/products/(?P<id>\d+)/retry'    => array( 'POST', 'retry_product' ),
			'/refresh'                       => array( 'POST', 'refresh' ),
			'/process'                       => array( 'POST', 'process' ),
			'/categories'                    => array( 'GET', 'list_categories' ),
			'/sample-product'                => array( 'GET', 'sample_product' ),
		);
		foreach ( $routes as $path => $route ) {
			register_rest_route(
				self::NS,
				$path,
				array(
					'methods'             => $route[0],
					'callback'            => array( __CLASS__, $route[1] ),
					'permission_callback' => array( __CLASS__, 'can_manage' ),
				)
			);
		}
	}

	/**
	 * Only shop managers and administrators.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'manage_woocommerce' );
	}

	/**
	 * Everything the admin app needs on load.
	 *
	 * @return WP_REST_Response
	 */
	public static function get_state() {
		return rest_ensure_response( self::state() );
	}

	/**
	 * The admin app's state.
	 *
	 * @param bool $fresh_usage Ask TryOn for usage instead of the 5-minute cache.
	 * @return array
	 */
	public static function state( $fresh_usage = false ) {
		$settings  = TryOn_Virtual_Options::all();
		$connected = TryOn_Virtual_Options::is_connected();

		return array(
			'connected'   => $connected,
			'keyRejected' => ! empty( $settings['key_rejected'] ),
			'environment' => TryOn_Virtual_Environment::name(),
			'shop'        => array(
				'slug'        => $settings['shop_slug'],
				'name'        => $settings['shop_name'],
				'connectedAt' => (int) $settings['connected_at'],
				'keyHint'     => $connected ? self::key_hint( TryOn_Virtual_Options::api_key() ) : '',
				'copiedFrom'  => $connected ? TryOn_Virtual_Options::copied_from() : '',
			),
			'settings'    => array(
				'defaultCategory' => $settings['default_category'],
				'categoryMap'     => (object) $settings['category_map'],
				'button'          => $settings['button'],
			),
			'onboarding'  => array(
				'done' => (bool) $settings['onboarding_done'],
			),
			'usage'       => $connected ? self::usage( $fresh_usage ) : null,
			'counts'      => TryOn_Virtual_Product_Sync::counts(),
			'lastRefresh' => (int) $settings['last_refresh'],
			'theme'       => array(
				'name'  => wp_get_theme()->get( 'Name' ),
				'block' => wp_is_block_theme(),
			),
			'links'       => array(
				'signup'    => TryOn_Virtual_Environment::panel_url( '/signup' ),
				'login'     => TryOn_Virtual_Environment::panel_url( '/login' ),
				'apiKeys'   => TryOn_Virtual_Environment::panel_url( '/settings' ),
				'install'   => TryOn_Virtual_Environment::panel_url( '/install' ),
				'billing'   => TryOn_Virtual_Environment::panel_url( '/billing' ),
				'analytics' => TryOn_Virtual_Environment::panel_url( '/analytics' ),
				'products'  => TryOn_Virtual_Environment::panel_url( '/products' ),
				'docs'      => 'https://docs.tryonvirtual.com/',
				'terms'     => 'https://tryonvirtual.com/terms-of-service',
				'privacy'   => 'https://tryonvirtual.com/privacy-policy',
				'support'   => 'mailto:hello@tryonvirtual.com',
			),
			'categories'  => TryOn_Virtual_Categories::choices(),
			'shortcode'   => '[' . TryOn_Virtual_Storefront::SHORTCODE . ']',
		);
	}

	/**
	 * Connect the store: check the key and the shop slug with TryOn, then store them.
	 *
	 * @param WP_REST_Request $request Request with api_key and shop_slug.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function connect( WP_REST_Request $request ) {
		$key  = trim( sanitize_text_field( (string) $request->get_param( 'api_key' ) ) );
		$slug = self::clean_slug( (string) $request->get_param( 'shop_slug' ) );

		if ( 0 !== strpos( $key, 'tryon_sk_' ) ) {
			return new WP_Error( 'invalid_key', __( 'That does not look like a TryOn API key. Keys start with tryon_sk_.', 'tryon-virtual-try-on' ), array( 'status' => 400 ) );
		}
		if ( '' === $slug ) {
			return new WP_Error( 'invalid_slug', __( 'Enter your shop ID. You find it in the TryOn panel under Install.', 'tryon-virtual-try-on' ), array( 'status' => 400 ) );
		}

		$api   = new TryOn_Virtual_Api_Client( $key );
		$usage = $api->usage();
		if ( is_wp_error( $usage ) ) {
			return new WP_Error( $usage->get_error_code(), $usage->get_error_message(), array( 'status' => 400 ) );
		}

		$shop_check = self::check_slug( $slug );
		if ( is_wp_error( $shop_check ) ) {
			return $shop_check;
		}

		TryOn_Virtual_Options::store_connection( $key, $slug );
		set_transient( 'tryon_virtual_usage', $usage, 5 * MINUTE_IN_SECONDS );

		return rest_ensure_response( self::state() );
	}

	/**
	 * Start one-click connect: the browser goes to the returned TryOn panel URL.
	 *
	 * @return WP_REST_Response|WP_Error
	 */
	public static function connect_start() {
		$url = TryOn_Virtual_Connect::start_url();
		if ( '' === $url ) {
			return new WP_Error( 'connect_unavailable', __( 'Connecting could not start. Try again, or use an API key instead.', 'tryon-virtual-try-on' ), array( 'status' => 500 ) );
		}
		return rest_ensure_response( array( 'url' => $url ) );
	}

	/**
	 * Disconnect the store. A key one-click connect created on this site is revoked at TryOn first
	 * (the store disconnects even when TryOn cannot be reached); a pasted key is left alone, since
	 * the merchant may use it elsewhere, and so is a key copied over with the database from another
	 * site (a staging copy must not revoke the live store's key). Stores connected before 1.1.0
	 * have no marker and count as pasted.
	 *
	 * @return WP_REST_Response
	 */
	public static function disconnect() {
		if ( TryOn_Virtual_Options::owns_connect_key() ) {
			$api = new TryOn_Virtual_Api_Client();
			$api->revoke_self(); // Best effort: its errors do not stop the disconnect.
		}
		TryOn_Virtual_Options::disconnect();
		TryOn_Virtual_Product_Sync::unschedule_all();
		return rest_ensure_response( self::state() );
	}

	/**
	 * Save settings: main category, category map, button.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_settings( WP_REST_Request $request ) {
		$changes = array();

		if ( null !== $request->get_param( 'defaultCategory' ) ) {
			$category = (string) $request->get_param( 'defaultCategory' );
			if ( '' !== $category && ! TryOn_Virtual_Categories::is_valid( $category ) ) {
				return new WP_Error( 'invalid_category', __( 'Unknown category.', 'tryon-virtual-try-on' ), array( 'status' => 400 ) );
			}
			$changes['default_category'] = $category;
		}
		if ( null !== $request->get_param( 'categoryMap' ) ) {
			$changes['category_map'] = TryOn_Virtual_Categories::sanitize_map( $request->get_param( 'categoryMap' ) );
		}
		if ( null !== $request->get_param( 'button' ) ) {
			$changes['button'] = TryOn_Virtual_Options::sanitize_button( $request->get_param( 'button' ) );
		}

		$categories_changed = isset( $changes['default_category'] ) || isset( $changes['category_map'] );
		TryOn_Virtual_Options::update( $changes );

		// A new category (or one for products that had none) goes out with the next sync.
		if ( $categories_changed ) {
			self::resync_enabled();
		}

		return rest_ensure_response( self::state() );
	}

	/**
	 * Mark setup as finished (or not).
	 *
	 * @param WP_REST_Request $request Request with done.
	 * @return WP_REST_Response
	 */
	public static function save_onboarding( WP_REST_Request $request ) {
		TryOn_Virtual_Options::update( array( 'onboarding_done' => (bool) $request->get_param( 'done' ) ) );
		return rest_ensure_response( self::state() );
	}

	/**
	 * A page of WooCommerce products with their try-on status.
	 *
	 * @param WP_REST_Request $request page, per_page, search, category (Woo term id), status.
	 * @return WP_REST_Response
	 */
	public static function list_products( WP_REST_Request $request ) {
		$per_page = max( 1, min( 100, absint( $request->get_param( 'per_page' ) ? $request->get_param( 'per_page' ) : 20 ) ) );
		$page     = max( 1, absint( $request->get_param( 'page' ) ? $request->get_param( 'page' ) : 1 ) );
		$args     = array(
			'status'   => array( 'publish', 'draft', 'pending', 'private' ),
			'type'     => array( 'simple', 'variable', 'external', 'grouped' ),
			'limit'    => $per_page,
			'page'     => $page,
			'paginate' => true,
			'orderby'  => 'date',
			'order'    => 'DESC',
		);

		$search = sanitize_text_field( (string) $request->get_param( 'search' ) );
		if ( '' !== $search ) {
			$args['s'] = $search;
		}
		$term = absint( $request->get_param( 'category' ) );
		if ( $term ) {
			$args['category'] = TryOn_Virtual_Product_Sync::category_slugs( array( $term ) );
		}
		$status = sanitize_key( (string) $request->get_param( 'status' ) );
		if ( 'on' === $status ) {
			$args['meta_key']   = TryOn_Virtual_Product_Sync::META_ENABLED; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- admin list filter.
			$args['meta_value'] = '1'; // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- admin list filter.
		}

		$result = wc_get_products( $args );
		$rows   = array();
		foreach ( $result->products as $product ) {
			$rows[] = self::product_row( $product );
		}

		return rest_ensure_response(
			array(
				'products' => $rows,
				'total'    => (int) $result->total,
				'pages'    => (int) $result->max_num_pages,
				'page'     => $page,
			)
		);
	}

	/**
	 * Switch try-on on for products.
	 *
	 * @param WP_REST_Request $request ids.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function enable_products( WP_REST_Request $request ) {
		if ( ! TryOn_Virtual_Options::is_connected() ) {
			return new WP_Error( 'not_connected', __( 'Connect your TryOn account first.', 'tryon-virtual-try-on' ), array( 'status' => 400 ) );
		}
		$ids = self::ids_param( $request );
		TryOn_Virtual_Product_Sync::enable( $ids );
		return rest_ensure_response( array( 'products' => self::rows_for( $ids ) ) );
	}

	/**
	 * Switch try-on off for products.
	 *
	 * @param WP_REST_Request $request ids.
	 * @return WP_REST_Response
	 */
	public static function disable_products( WP_REST_Request $request ) {
		$ids = self::ids_param( $request );
		TryOn_Virtual_Product_Sync::disable( $ids );
		return rest_ensure_response( array( 'products' => self::rows_for( $ids ) ) );
	}

	/**
	 * Switch try-on on for all published products, or those in some categories.
	 *
	 * @param WP_REST_Request $request categories (Woo term ids, optional).
	 * @return WP_REST_Response|WP_Error
	 */
	public static function enable_all( WP_REST_Request $request ) {
		if ( ! TryOn_Virtual_Options::is_connected() ) {
			return new WP_Error( 'not_connected', __( 'Connect your TryOn account first.', 'tryon-virtual-try-on' ), array( 'status' => 400 ) );
		}
		$categories = $request->get_param( 'categories' );
		TryOn_Virtual_Product_Sync::enable_all( is_array( $categories ) ? $categories : array() );
		return rest_ensure_response( array( 'queued' => true ) );
	}

	/**
	 * Set or clear a product's own TryOn category.
	 *
	 * @param WP_REST_Request $request id, category ('' clears).
	 * @return WP_REST_Response|WP_Error
	 */
	public static function set_product_category( WP_REST_Request $request ) {
		$id       = absint( $request['id'] );
		$category = (string) $request->get_param( 'category' );
		$product  = wc_get_product( $id );
		if ( ! $product ) {
			return new WP_Error( 'not_found', __( 'Product not found.', 'tryon-virtual-try-on' ), array( 'status' => 404 ) );
		}
		if ( '' === $category ) {
			delete_post_meta( $id, TryOn_Virtual_Categories::OVERRIDE_META );
		} elseif ( TryOn_Virtual_Categories::is_valid( $category ) ) {
			update_post_meta( $id, TryOn_Virtual_Categories::OVERRIDE_META, $category );
		} else {
			return new WP_Error( 'invalid_category', __( 'Unknown category.', 'tryon-virtual-try-on' ), array( 'status' => 400 ) );
		}
		if ( TryOn_Virtual_Product_Sync::is_enabled( $id ) ) {
			TryOn_Virtual_Product_Sync::retry( $id );
		}
		return rest_ensure_response( array( 'product' => self::product_row( $product ) ) );
	}

	/**
	 * Send a product again.
	 *
	 * @param WP_REST_Request $request id.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function retry_product( WP_REST_Request $request ) {
		$id      = absint( $request['id'] );
		$product = wc_get_product( $id );
		if ( ! $product ) {
			return new WP_Error( 'not_found', __( 'Product not found.', 'tryon-virtual-try-on' ), array( 'status' => 404 ) );
		}
		TryOn_Virtual_Product_Sync::retry( $id );
		return rest_ensure_response( array( 'product' => self::product_row( $product ) ) );
	}

	/**
	 * Ask TryOn for fresh statuses and usage now.
	 *
	 * @return WP_REST_Response
	 */
	public static function refresh( WP_REST_Request $request ) {
		// The Refresh button forces it; the screens' own polling asks at most once a minute.
		$force = ! $request->get_param( 'auto' );
		TryOn_Virtual_Product_Sync::refresh_states( $force );
		return rest_ensure_response( self::state( $force ) );
	}

	/**
	 * Run due background jobs now (see TryOn_Virtual_Product_Sync::process_due()).
	 *
	 * @return WP_REST_Response
	 */
	public static function process() {
		$ran = TryOn_Virtual_Product_Sync::process_due();
		return rest_ensure_response(
			array(
				'ran'    => $ran,
				'counts' => TryOn_Virtual_Product_Sync::counts(),
			)
		);
	}

	/**
	 * The store's WooCommerce product categories, for mapping.
	 *
	 * @return WP_REST_Response
	 */
	public static function list_categories() {
		$terms = get_terms(
			array(
				'taxonomy'   => 'product_cat',
				'hide_empty' => false,
				'orderby'    => 'name',
			)
		);
		$rows  = array();
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$rows[] = array(
					'id'     => (int) $term->term_id,
					'name'   => html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' ),
					'count'  => (int) $term->count,
					'parent' => (int) $term->parent,
				);
			}
		}
		return rest_ensure_response( array( 'categories' => $rows ) );
	}

	/**
	 * A product with try-on live (else one switched on, else any), for "see it on your store".
	 *
	 * @return WP_REST_Response
	 */
	public static function sample_product() {
		$enabled = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'publish',
				'fields'         => 'ids',
				'posts_per_page' => 50,
				'meta_key'       => TryOn_Virtual_Product_Sync::META_ENABLED, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- admin only.
				'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- admin only.
				'no_found_rows'  => true,
			)
		);
		$pick = 0;
		foreach ( $enabled as $id ) {
			if ( TryOn_Virtual_Product_Sync::is_live( $id ) ) {
				$pick = $id;
				break;
			}
		}
		if ( ! $pick && $enabled ) {
			$pick = (int) $enabled[0];
		}
		return rest_ensure_response(
			array(
				'product' => $pick ? self::product_row( wc_get_product( $pick ) ) : null,
			)
		);
	}

	// ---------------------------------------------------------------------------------------------

	/**
	 * One product as the admin app shows it.
	 *
	 * @param WC_Product $product Product.
	 * @return array
	 */
	private static function product_row( $product ) {
		$id       = $product->get_id();
		$category = TryOn_Virtual_Categories::for_product( $product );
		$image    = wp_get_attachment_image_url( (int) $product->get_image_id(), 'thumbnail' );
		$terms    = array();
		foreach ( $product->get_category_ids() as $term_id ) {
			$term = get_term( $term_id, 'product_cat' );
			if ( $term && ! is_wp_error( $term ) ) {
				$terms[] = html_entity_decode( $term->name, ENT_QUOTES, 'UTF-8' );
			}
		}
		$state = TryOn_Virtual_Product_Sync::remote_state( $id );
		$error = TryOn_Virtual_Product_Sync::last_error( $id );

		return array(
			'id'             => $id,
			'name'           => html_entity_decode( $product->get_name(), ENT_QUOTES, 'UTF-8' ),
			'type'           => $product->get_type(),
			'status'         => $product->get_status(),
			'image'          => $image ? $image : '',
			'imageCount'     => count( array_filter( array_merge( array( $product->get_image_id() ), $product->get_gallery_image_ids() ) ) ),
			'wooCategories'  => $terms,
			'permalink'      => get_permalink( $id ),
			'editLink'       => get_edit_post_link( $id, 'raw' ),
			'enabled'        => TryOn_Virtual_Product_Sync::is_enabled( $id ),
			'tryonStatus'    => TryOn_Virtual_Product_Sync::status( $product ),
			'category'       => $category['category'],
			'categorySource' => $category['source'],
			'remote'         => $state,
			'error'          => $error ? $error['message'] : '',
		);
	}

	/**
	 * Rows for some product ids.
	 *
	 * @param int[] $ids Ids.
	 * @return array
	 */
	private static function rows_for( array $ids ) {
		$rows = array();
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( $product ) {
				$rows[] = self::product_row( $product );
			}
		}
		return $rows;
	}

	/**
	 * The `ids` parameter as positive integers, at most 200.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return int[]
	 */
	private static function ids_param( WP_REST_Request $request ) {
		$ids = $request->get_param( 'ids' );
		$ids = is_array( $ids ) ? $ids : array();
		return array_slice( array_values( array_filter( array_map( 'absint', $ids ) ) ), 0, 200 );
	}

	/**
	 * Queue every switched-on product again (after a category change).
	 *
	 * @return void
	 */
	private static function resync_enabled() {
		$ids = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => 'any',
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'meta_key'       => TryOn_Virtual_Product_Sync::META_ENABLED, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- settings save only.
				'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- settings save only.
				'no_found_rows'  => true,
			)
		);
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product ) {
				continue;
			}
			$error = TryOn_Virtual_Product_Sync::last_error( $id );
			$state = TryOn_Virtual_Product_Sync::remote_state( $id );
			// Only products whose category changes or that were waiting for one.
			if ( ( $error && 'needs_category' === $error['code'] ) || '' === $state['tryon_status'] ) {
				TryOn_Virtual_Product_Sync::retry( $id );
				continue;
			}
			TryOn_Virtual_Product_Sync::on_product_saved( $id );
		}
	}

	/**
	 * Plan and quotas, cached for five minutes.
	 *
	 * @param bool $fresh Skip the cache.
	 * @return array|null
	 */
	private static function usage( $fresh = false ) {
		$cached = get_transient( 'tryon_virtual_usage' );
		if ( ! $fresh && is_array( $cached ) ) {
			return $cached;
		}
		$api   = new TryOn_Virtual_Api_Client();
		$usage = $api->usage();
		if ( is_wp_error( $usage ) ) {
			if ( 'unauthorized' === $usage->get_error_code() ) {
				TryOn_Virtual_Options::update( array( 'key_rejected' => true ) );
			}
			return is_array( $cached ) ? $cached : null;
		}
		set_transient( 'tryon_virtual_usage', $usage, 5 * MINUTE_IN_SECONDS );
		return $usage;
	}

	/**
	 * The shop slug the merchant typed, cleaned. Accepts a pasted snippet or URL holding
	 * `shop_slug=...`.
	 *
	 * @param string $raw Input.
	 * @return string
	 */
	private static function clean_slug( $raw ) {
		$raw = trim( $raw );
		if ( preg_match( '/shop_slug=([A-Za-z0-9_-]+)/', $raw, $matches ) ) {
			$raw = $matches[1];
		}
		return sanitize_title( $raw );
	}

	/**
	 * Check that TryOn knows the shop slug (the storefront lookup answers 404 for an unknown shop).
	 *
	 * @param string $slug Shop slug.
	 * @return true|WP_Error
	 */
	private static function check_slug( $slug ) {
		$url      = add_query_arg(
			array(
				'shop_slug' => $slug,
				'ids'       => '0',
			),
			TryOn_Virtual_Environment::api_host() . '/api/v1/tryon/storefront/check-tryon'
		);
		$response = wp_remote_get( $url, array( 'timeout' => 15 ) );
		if ( is_wp_error( $response ) ) {
			return new WP_Error( 'unreachable', $response->get_error_message(), array( 'status' => 400 ) );
		}
		if ( 404 === (int) wp_remote_retrieve_response_code( $response ) ) {
			return new WP_Error( 'unknown_shop', __( 'TryOn does not know that shop ID. Copy it from the TryOn panel, under Install.', 'tryon-virtual-try-on' ), array( 'status' => 400 ) );
		}
		return true;
	}

	/**
	 * The end of a key, enough to recognise it.
	 *
	 * @param string $key Key.
	 * @return string
	 */
	private static function key_hint( $key ) {
		return 'tryon_sk_…' . substr( $key, -4 );
	}
}
