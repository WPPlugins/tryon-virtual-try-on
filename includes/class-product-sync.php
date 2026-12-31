<?php
/**
 * Keeps TryOn's copy of the store's try-on products in step with WooCommerce.
 *
 * @package TryOnVirtual
 */

defined( 'ABSPATH' ) || exit;

/**
 * Sends WooCommerce products to TryOn and remembers what TryOn says about them.
 *
 * The WooCommerce product id is the TryOn product's `external_id`. Work that talks to TryOn runs in
 * Action Scheduler (part of WooCommerce), never in a shopper's page view. What the storefront needs
 * to know (is try-on on and ready?) is kept in post meta and refreshed every few minutes.
 */
class TryOn_Virtual_Product_Sync {

	const GROUP = 'tryon-virtual';

	const META_ENABLED     = '_tryon_virtual_enabled';
	const META_REMOTE_ID   = '_tryon_virtual_id';
	const META_STATE       = '_tryon_virtual_state';
	const META_IMAGES_HASH = '_tryon_virtual_images_hash';
	const META_SENT        = '_tryon_virtual_sent';
	const META_ERROR       = '_tryon_virtual_error';
	const META_QUEUED      = '_tryon_virtual_queued';
	const META_ATTEMPTS    = '_tryon_virtual_attempts';

	const ACTION_SYNC        = 'tryon_virtual_sync_product';
	const ACTION_DISABLE     = 'tryon_virtual_disable_product';
	const ACTION_REFRESH     = 'tryon_virtual_refresh_states';
	const ACTION_ENABLE_PAGE = 'tryon_virtual_enable_page';

	const MAX_IMAGES       = 4;
	const REFRESH_INTERVAL = 600;
	const MAX_RETRIES      = 5;

	/**
	 * Hook everything up.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( self::ACTION_SYNC, array( __CLASS__, 'sync_product' ) );
		add_action( self::ACTION_DISABLE, array( __CLASS__, 'disable_remote' ), 10, 3 );
		add_action( self::ACTION_REFRESH, array( __CLASS__, 'refresh_states' ), 10, 0 );
		add_action( self::ACTION_REFRESH . '_soon', array( __CLASS__, 'refresh_states' ), 10, 0 );
		add_action( self::ACTION_ENABLE_PAGE, array( __CLASS__, 'enable_page' ), 10, 2 );

		add_action( 'woocommerce_update_product', array( __CLASS__, 'on_product_saved' ) );
		add_action( 'wp_trash_post', array( __CLASS__, 'on_product_removed' ) );
		add_action( 'before_delete_post', array( __CLASS__, 'on_product_removed' ) );
		add_action( 'untrashed_post', array( __CLASS__, 'on_product_saved' ) );

		add_action( 'init', array( __CLASS__, 'ensure_refresh_scheduled' ) );
	}

	// ---------------------------------------------------------------------------------------------
	// What the rest of the plugin asks.
	// ---------------------------------------------------------------------------------------------

	/**
	 * Whether the merchant switched try-on on for this product.
	 *
	 * @param int $product_id WooCommerce product id.
	 * @return bool
	 */
	public static function is_enabled( $product_id ) {
		return '1' === get_post_meta( $product_id, self::META_ENABLED, true );
	}

	/**
	 * What TryOn last said about the product.
	 *
	 * @param int $product_id WooCommerce product id.
	 * @return array{tryon_status:string,swap_ready:bool,images:int,checked:int}
	 */
	public static function remote_state( $product_id ) {
		$state = get_post_meta( $product_id, self::META_STATE, true );
		$state = is_array( $state ) ? $state : array();
		return array(
			'tryon_status' => isset( $state['tryon_status'] ) ? (string) $state['tryon_status'] : '',
			'swap_ready'   => ! empty( $state['swap_ready'] ),
			'images'       => isset( $state['images'] ) ? (int) $state['images'] : 0,
			'checked'      => isset( $state['checked'] ) ? (int) $state['checked'] : 0,
		);
	}

	/**
	 * Whether shoppers can use try-on on this product now. This is what the storefront asks, and it
	 * answers from local data only.
	 *
	 * @param int $product_id WooCommerce product id.
	 * @return bool
	 */
	public static function is_live( $product_id ) {
		if ( ! TryOn_Virtual_Options::is_connected() || TryOn_Virtual_Options::get( 'key_rejected' ) || ! self::is_enabled( $product_id ) ) {
			return false;
		}
		// Active on TryOn's side is enough: TryOn serves an AI photo product while its first
		// preparation is still running, and a product page visit retries one that failed. Waiting
		// for swap_ready would hide the button on exactly the products that need that visit.
		$state = self::remote_state( $product_id );
		return 'active' === $state['tryon_status'];
	}

	/**
	 * One word for where a product stands, for the admin screens.
	 *
	 * off: try-on is off. queued: waiting to be sent. processing: sent, TryOn is preparing it.
	 * live: shoppers see the button. needs_images: no image to send. needs_category: no category.
	 * paused: TryOn has try-on off for it (switched off in the TryOn panel, or the plan's product
	 * limit). error: the last attempt failed (see the error message).
	 *
	 * @param WC_Product $product Product.
	 * @return string
	 */
	public static function status( $product ) {
		$id = $product->get_id();
		if ( ! self::is_enabled( $id ) ) {
			return 'off';
		}
		$error = get_post_meta( $id, self::META_ERROR, true );
		if ( is_array( $error ) && ! empty( $error['code'] ) ) {
			if ( 'needs_images' === $error['code'] || 'needs_category' === $error['code'] ) {
				return $error['code'];
			}
			return 'error';
		}
		if ( self::is_live( $id ) ) {
			return 'live';
		}
		if ( '1' === get_post_meta( $id, self::META_QUEUED, true ) || ! get_post_meta( $id, self::META_REMOTE_ID, true ) ) {
			return 'queued';
		}
		$state = self::remote_state( $id );
		if ( 'inactive' === $state['tryon_status'] ) {
			return 'paused';
		}
		return 'processing';
	}

	/**
	 * The last error for a product, if any.
	 *
	 * @param int $product_id WooCommerce product id.
	 * @return array{code:string,message:string,at:int}|null
	 */
	public static function last_error( $product_id ) {
		$error = get_post_meta( $product_id, self::META_ERROR, true );
		return is_array( $error ) && ! empty( $error['code'] ) ? $error : null;
	}

	/**
	 * Whether a sync of this product is waiting to run.
	 *
	 * @param int $product_id WooCommerce product id.
	 * @return bool
	 */
	public static function is_pending( $product_id ) {
		return function_exists( 'as_has_scheduled_action' )
			&& as_has_scheduled_action( self::ACTION_SYNC, array( (int) $product_id ), self::GROUP );
	}

	// ---------------------------------------------------------------------------------------------
	// What the merchant does.
	// ---------------------------------------------------------------------------------------------

	/**
	 * Switch try-on on for products and queue them to be sent.
	 *
	 * @param int[] $product_ids WooCommerce product ids.
	 * @return int How many were switched on.
	 */
	public static function enable( array $product_ids ) {
		$count = 0;
		foreach ( array_unique( array_map( 'absint', $product_ids ) ) as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product || $product->is_type( 'variation' ) ) {
				continue;
			}
			update_post_meta( $id, self::META_ENABLED, '1' );
			delete_post_meta( $id, self::META_ERROR );
			delete_post_meta( $id, self::META_ATTEMPTS );
			// A switch-off still queued for it does nothing now: disable_remote() checks.
			self::queue_sync( $id );
			++$count;
		}
		return $count;
	}

	/**
	 * Switch try-on off for products. TryOn keeps the product, switched off.
	 *
	 * @param int[] $product_ids WooCommerce product ids.
	 * @return int How many were switched off.
	 */
	public static function disable( array $product_ids ) {
		$count = 0;
		foreach ( array_unique( array_map( 'absint', $product_ids ) ) as $id ) {
			if ( ! self::is_enabled( $id ) ) {
				continue;
			}
			delete_post_meta( $id, self::META_ENABLED );
			delete_post_meta( $id, self::META_ERROR );
			delete_post_meta( $id, self::META_QUEUED );
			if ( function_exists( 'as_unschedule_all_actions' ) ) {
				as_unschedule_all_actions( self::ACTION_SYNC, array( $id ), self::GROUP );
			}
			$remote_id = (string) get_post_meta( $id, self::META_REMOTE_ID, true );
			if ( '' !== $remote_id ) {
				self::queue( self::ACTION_DISABLE, array( $id, $remote_id ) );
			}
			++$count;
		}
		return $count;
	}

	/**
	 * Switch try-on on for every published product, a page at a time in the background.
	 *
	 * @param int[] $category_ids Only products in these WooCommerce categories; all when empty.
	 * @return void
	 */
	public static function enable_all( array $category_ids = array() ) {
		self::queue( self::ACTION_ENABLE_PAGE, array( 1, array_values( array_map( 'absint', $category_ids ) ) ) );
	}

	/**
	 * Background step of enable_all(): one page of products, then queue the next.
	 *
	 * @param int   $page         Page number.
	 * @param int[] $category_ids WooCommerce category ids, or empty for all.
	 * @return void
	 */
	public static function enable_page( $page, $category_ids = array() ) {
		$args = array(
			'status' => 'publish',
			'type'   => array( 'simple', 'variable', 'external', 'grouped' ),
			'limit'  => 50,
			'page'   => max( 1, (int) $page ),
			'return' => 'ids',
		);
		if ( ! empty( $category_ids ) ) {
			$args['category'] = self::category_slugs( $category_ids );
			if ( empty( $args['category'] ) ) {
				return;
			}
		}
		$ids = wc_get_products( $args );
		if ( empty( $ids ) ) {
			return;
		}
		self::enable( $ids );
		if ( count( $ids ) === 50 ) {
			self::queue( self::ACTION_ENABLE_PAGE, array( (int) $page + 1, $category_ids ) );
		}
	}

	/**
	 * Queue a product to be sent again (after the merchant fixed something).
	 *
	 * @param int $product_id WooCommerce product id.
	 * @return void
	 */
	public static function retry( $product_id ) {
		delete_post_meta( $product_id, self::META_ERROR );
		delete_post_meta( $product_id, self::META_ATTEMPTS );
		delete_post_meta( $product_id, self::META_IMAGES_HASH );
		self::queue_sync( $product_id );
	}

	// ---------------------------------------------------------------------------------------------
	// WooCommerce events.
	// ---------------------------------------------------------------------------------------------

	/**
	 * A product was saved: send the change if try-on is on for it.
	 *
	 * @param int $product_id Post id.
	 * @return void
	 */
	public static function on_product_saved( $product_id ) {
		if ( 'product' !== get_post_type( $product_id ) || ! self::is_enabled( $product_id ) ) {
			return;
		}
		self::queue_sync( $product_id );
	}

	/**
	 * A product was trashed or deleted: switch it off on TryOn's side.
	 *
	 * @param int $post_id Post id.
	 * @return void
	 */
	public static function on_product_removed( $post_id ) {
		if ( 'product' !== get_post_type( $post_id ) || ! get_post_meta( $post_id, self::META_REMOTE_ID, true ) ) {
			return;
		}
		// The TryOn id goes with the job: after a permanent delete the post meta is gone.
		self::queue( self::ACTION_DISABLE, array( (int) $post_id, (string) get_post_meta( $post_id, self::META_REMOTE_ID, true ), true ) );
	}

	// ---------------------------------------------------------------------------------------------
	// Background jobs.
	// ---------------------------------------------------------------------------------------------

	/**
	 * Send one product to TryOn: create or find it, set title and category, send its images, and
	 * switch try-on on in AI photo mode.
	 *
	 * @param int $product_id WooCommerce product id.
	 * @return void
	 */
	public static function sync_product( $product_id ) {
		$product_id = absint( $product_id );
		delete_post_meta( $product_id, self::META_QUEUED );
		$product = wc_get_product( $product_id );
		if ( ! $product || ! self::is_enabled( $product_id ) || ! TryOn_Virtual_Options::is_connected() ) {
			return;
		}
		if ( 'trash' === $product->get_status() ) {
			return;
		}

		$category = TryOn_Virtual_Categories::for_product( $product );
		if ( '' === $category['category'] ) {
			self::record_error( $product_id, 'needs_category', __( 'Choose a TryOn category for this product, or a main category for the store.', 'tryon-virtual-try-on' ) );
			return;
		}

		$images = self::image_files( $product );
		if ( empty( $images ) ) {
			self::record_error( $product_id, 'needs_images', __( 'Add a product image. TryOn uses it to show the product on the shopper.', 'tryon-virtual-try-on' ) );
			return;
		}

		$api    = new TryOn_Virtual_Api_Client();
		$remote = self::ensure_remote( $api, $product, $category['category'] );
		if ( is_wp_error( $remote ) ) {
			self::handle_failure( $product_id, $remote );
			return;
		}
		$remote_id = $remote['id'];

		// Title and category follow WooCommerce.
		$changes = array();
		if ( isset( $remote['title'] ) && $remote['title'] !== $product->get_name() ) {
			$changes['title'] = $product->get_name();
		}
		if ( isset( $remote['category'] ) && $remote['category'] !== $category['category'] ) {
			$changes['category'] = $category['category'];
		}
		if ( $changes ) {
			$updated = $api->update_product( $remote_id, $changes );
			if ( is_wp_error( $updated ) ) {
				self::handle_failure( $product_id, $updated );
				return;
			}
			$remote = $updated['product'];
		}

		// Images: sent again only when the set changed.
		$hash = self::images_hash( $images );
		if ( get_post_meta( $product_id, self::META_IMAGES_HASH, true ) !== $hash ) {
			$sent = self::send_images( $api, $remote, $images );
			if ( is_wp_error( $sent ) ) {
				self::handle_failure( $product_id, $sent );
				return;
			}
			update_post_meta( $product_id, self::META_IMAGES_HASH, $hash );
		}

		// AI photo try-on, switched on.
		if ( 'swap' !== ( isset( $remote['model_type'] ) ? $remote['model_type'] : '' ) || 'active' !== ( isset( $remote['tryon_status'] ) ? $remote['tryon_status'] : '' ) ) {
			$updated = $api->update_product(
				$remote_id,
				array(
					'mode'          => 'swap',
					'tryon_enabled' => true,
				)
			);
			if ( is_wp_error( $updated ) ) {
				self::handle_failure( $product_id, $updated );
				return;
			}
			$remote = $updated['product'];
		}

		delete_post_meta( $product_id, self::META_ERROR );
		delete_post_meta( $product_id, self::META_ATTEMPTS );
		update_post_meta( $product_id, self::META_SENT, time() );
		self::store_state( $product_id, $remote );

		// Not active yet (it normally is by now): look again soon.
		if ( 'active' !== ( isset( $remote['tryon_status'] ) ? $remote['tryon_status'] : '' ) ) {
			self::queue_check_soon();
		}
	}

	/**
	 * Switch a product off on TryOn's side.
	 *
	 * @param int    $product_id WooCommerce product id.
	 * @param string $remote_id  TryOn product id (the post meta may be gone after a delete).
	 * @param bool   $removed    The product was trashed or deleted (switch off even if enabled).
	 * @return void
	 */
	public static function disable_remote( $product_id, $remote_id = '', $removed = false ) {
		// Switched on again since this job was queued: leave TryOn alone.
		if ( ! $removed && self::is_enabled( $product_id ) ) {
			return;
		}
		$remote_id = '' !== (string) $remote_id ? (string) $remote_id : (string) get_post_meta( $product_id, self::META_REMOTE_ID, true );
		if ( '' === $remote_id || ! TryOn_Virtual_Options::is_connected() ) {
			return;
		}
		$api    = new TryOn_Virtual_Api_Client();
		$result = $api->update_product( $remote_id, array( 'tryon_enabled' => false ) );
		if ( is_wp_error( $result ) ) {
			if ( 'not_found' === $result->get_error_code() ) {
				delete_post_meta( $product_id, self::META_REMOTE_ID );
				delete_post_meta( $product_id, self::META_STATE );
				return;
			}
			if ( self::is_transient( $result ) ) {
				self::queue( self::ACTION_DISABLE, array( (int) $product_id, $remote_id, (bool) $removed ), self::retry_delay( $result, 1 ) );
			}
			return;
		}
		if ( 'product' === get_post_type( $product_id ) ) {
			self::store_state( $product_id, $result['product'] );
		}
	}

	/**
	 * Ask TryOn where every product stands and remember the answers. Runs every ten minutes, and
	 * when the merchant presses Refresh.
	 *
	 * @param bool $force Ask even if the last refresh was under a minute ago.
	 * @return int How many local products were updated.
	 */
	public static function refresh_states( $force = true ) {
		if ( ! TryOn_Virtual_Options::is_connected() ) {
			return 0;
		}
		if ( ! $force && time() - (int) TryOn_Virtual_Options::get( 'last_refresh' ) < 60 ) {
			return 0;
		}
		$api     = new TryOn_Virtual_Api_Client();
		$updated = 0;
		$page    = 1;
		$seen    = array();

		do {
			$result = $api->list_products(
				array(
					'page'  => $page,
					'limit' => 100,
				)
			);
			if ( is_wp_error( $result ) ) {
				if ( 'unauthorized' === $result->get_error_code() ) {
					TryOn_Virtual_Options::update( array( 'key_rejected' => true ) );
				}
				return $updated;
			}
			foreach ( $result['products'] as $remote ) {
				$local_id = self::local_id_for( $remote );
				if ( ! $local_id ) {
					continue;
				}
				$seen[ $local_id ] = true;
				self::store_state( $local_id, $remote );
				++$updated;
			}
			$total = isset( $result['total'] ) ? (int) $result['total'] : 0;
			++$page;
		} while ( ( $page - 1 ) * 100 < $total && $page <= 50 );

		TryOn_Virtual_Options::update(
			array(
				'last_refresh' => time(),
				'key_rejected' => false,
			)
		);

		// Products we linked that TryOn no longer has: forget the link so the next sync makes a new
		// one. Skipped when the answer was empty (a new or different account) or cut short.
		$complete = $total > 0 && ( $page - 1 ) * 100 >= $total;
		if ( $complete ) {
			foreach ( self::linked_product_ids() as $local_id ) {
				if ( ! empty( $seen[ $local_id ] ) ) {
					continue;
				}
				delete_post_meta( $local_id, self::META_REMOTE_ID );
				delete_post_meta( $local_id, self::META_STATE );
				delete_post_meta( $local_id, self::META_IMAGES_HASH );
				if ( self::is_enabled( $local_id ) ) {
					self::queue_sync( $local_id );
				}
			}
		}

		// Anything sent in the last half hour and still preparing gets another look in a minute.
		// Older ones wait for the regular refresh.
		foreach ( self::linked_product_ids() as $local_id ) {
			$recent = time() - (int) get_post_meta( $local_id, self::META_SENT, true ) < 1800;
			if ( $recent && self::is_enabled( $local_id ) && ! self::is_live( $local_id ) && ! self::last_error( $local_id ) ) {
				self::queue_check_soon();
				break;
			}
		}

		return $updated;
	}

	/**
	 * Run this plugin's queued jobs that are due, for up to a few seconds. Called by the admin
	 * screen while it is open, so a store whose WP-Cron does not run (no visitors, loopback blocked
	 * by the host) still gets its products sent while the merchant watches.
	 *
	 * @param int $budget Seconds to spend at most.
	 * @return int How many jobs ran.
	 */
	public static function process_due( $budget = 15 ) {
		if ( ! function_exists( 'as_get_scheduled_actions' ) || ! class_exists( 'ActionScheduler_QueueRunner' ) ) {
			return 0;
		}
		$started = time();
		$ran     = 0;
		foreach ( array( self::ACTION_ENABLE_PAGE, self::ACTION_SYNC, self::ACTION_DISABLE, self::ACTION_REFRESH . '_soon' ) as $hook ) {
			$ids = as_get_scheduled_actions(
				array(
					'hook'         => $hook,
					'group'        => self::GROUP,
					'status'       => ActionScheduler_Store::STATUS_PENDING,
					'date'         => gmdate( 'Y-m-d H:i:s' ),
					'date_compare' => '<=',
					'per_page'     => 10,
					'orderby'      => 'date',
					'order'        => 'ASC',
				),
				'ids'
			);
			foreach ( $ids as $action_id ) {
				if ( time() - $started >= $budget ) {
					return $ran;
				}
				ActionScheduler_QueueRunner::instance()->process_action( $action_id, 'TryOn admin' );
				++$ran;
				// A sync uploads images and can take a while: one per call keeps the request short.
				if ( self::ACTION_SYNC === $hook ) {
					return $ran;
				}
			}
		}
		return $ran;
	}

	/**
	 * Make sure the regular refresh is scheduled while the store is connected.
	 *
	 * @return void
	 */
	public static function ensure_refresh_scheduled() {
		if ( ! ( is_admin() || wp_doing_cron() ) ) {
			return; // Not on shoppers' page views.
		}
		if ( ! function_exists( 'as_has_scheduled_action' ) || ! TryOn_Virtual_Options::is_connected() ) {
			return;
		}
		if ( ! as_has_scheduled_action( self::ACTION_REFRESH, array(), self::GROUP ) ) {
			as_schedule_recurring_action( time() + self::REFRESH_INTERVAL, self::REFRESH_INTERVAL, self::ACTION_REFRESH, array(), self::GROUP );
		}
	}

	/**
	 * Remove every scheduled job of this plugin.
	 *
	 * @return void
	 */
	public static function unschedule_all() {
		if ( ! function_exists( 'as_unschedule_all_actions' ) ) {
			return;
		}
		foreach ( array( self::ACTION_SYNC, self::ACTION_DISABLE, self::ACTION_REFRESH, self::ACTION_ENABLE_PAGE, self::ACTION_REFRESH . '_soon' ) as $hook ) {
			as_unschedule_all_actions( $hook, null, self::GROUP );
		}
	}

	// ---------------------------------------------------------------------------------------------
	// Helpers.
	// ---------------------------------------------------------------------------------------------

	/**
	 * Counts of the store's products by status, for the dashboard.
	 *
	 * @return array<string,int>
	 */
	public static function counts() {
		$counts = array(
			'enabled'    => 0,
			'live'       => 0,
			'processing' => 0,
			'attention'  => 0,
		);
		$ids    = get_posts(
			array(
				'post_type'      => 'product',
				'post_status'    => array( 'publish', 'draft', 'pending', 'private' ),
				'fields'         => 'ids',
				'posts_per_page' => -1,
				'meta_key'       => self::META_ENABLED, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- admin-only count.
				'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- admin-only count.
				'no_found_rows'  => true,
			)
		);
		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product ) {
				continue;
			}
			++$counts['enabled'];
			$status = self::status( $product );
			if ( 'live' === $status ) {
				++$counts['live'];
			} elseif ( 'processing' === $status || 'queued' === $status ) {
				++$counts['processing'];
			} else {
				++$counts['attention'];
			}
		}
		return $counts;
	}

	/**
	 * Queue a sync for one product, once.
	 *
	 * @param int $product_id WooCommerce product id.
	 * @return void
	 */
	private static function queue_sync( $product_id ) {
		update_post_meta( $product_id, self::META_QUEUED, '1' );
		if ( self::is_pending( $product_id ) ) {
			return;
		}
		self::queue( self::ACTION_SYNC, array( (int) $product_id ) );
	}

	/**
	 * Queue a status check in a minute, once.
	 *
	 * @return void
	 */
	private static function queue_check_soon() {
		$hook = self::ACTION_REFRESH . '_soon';
		if ( ! function_exists( 'as_has_scheduled_action' ) || as_has_scheduled_action( $hook, array(), self::GROUP ) ) {
			return;
		}
		as_schedule_single_action( time() + 60, $hook, array(), self::GROUP );
	}

	/**
	 * Queue a background action.
	 *
	 * @param string $hook  Action hook.
	 * @param array  $args  Arguments.
	 * @param int    $delay Seconds to wait first.
	 * @return void
	 */
	private static function queue( $hook, array $args, $delay = 0 ) {
		if ( ! function_exists( 'as_schedule_single_action' ) ) {
			// Action Scheduler ships with WooCommerce; without it, run now.
			$callbacks = array(
				self::ACTION_SYNC        => 'sync_product',
				self::ACTION_DISABLE     => 'disable_remote',
				self::ACTION_ENABLE_PAGE => 'enable_page',
			);
			if ( isset( $callbacks[ $hook ] ) ) {
				call_user_func_array( array( __CLASS__, $callbacks[ $hook ] ), $args );
			}
			return;
		}
		if ( $delay > 0 ) {
			as_schedule_single_action( time() + $delay, $hook, $args, self::GROUP );
			return;
		}
		as_enqueue_async_action( $hook, $args, self::GROUP );
	}

	/**
	 * The TryOn product for a WooCommerce product: the linked one, the one with its external id,
	 * or a new one.
	 *
	 * @param TryOn_Virtual_Api_Client $api      Client.
	 * @param WC_Product               $product  Product.
	 * @param string                   $category TryOn category.
	 * @return array|WP_Error TryOn product.
	 */
	private static function ensure_remote( $api, $product, $category ) {
		$product_id = $product->get_id();
		$remote_id  = (string) get_post_meta( $product_id, self::META_REMOTE_ID, true );

		if ( '' !== $remote_id ) {
			$result = $api->get_product( $remote_id );
			if ( ! is_wp_error( $result ) ) {
				return $result['product'];
			}
			if ( 'not_found' !== $result->get_error_code() ) {
				return $result;
			}
			delete_post_meta( $product_id, self::META_REMOTE_ID );
			delete_post_meta( $product_id, self::META_IMAGES_HASH );
		}

		$found = $api->find_by_external_id( (string) $product_id );
		if ( is_wp_error( $found ) ) {
			return $found;
		}
		if ( null === $found ) {
			$created = $api->create_product(
				array(
					'title'       => $product->get_name(),
					'category'    => $category,
					'external_id' => (string) $product_id,
					'handle'      => $product->get_slug() ? $product->get_slug() : sanitize_title( $product->get_name() ),
				)
			);
			if ( is_wp_error( $created ) ) {
				return $created;
			}
			$found = $created['product'];
			delete_post_meta( $product_id, self::META_IMAGES_HASH );
		} else {
			// A TryOn product from an earlier install: its images may not be ours, send ours.
			delete_post_meta( $product_id, self::META_IMAGES_HASH );
		}

		update_post_meta( $product_id, self::META_REMOTE_ID, $found['id'] );
		return $found;
	}

	/**
	 * Replace the TryOn product's images with the WooCommerce ones.
	 *
	 * @param TryOn_Virtual_Api_Client $api    Client.
	 * @param array                    $remote TryOn product.
	 * @param array                    $images Image files (see image_files()).
	 * @return true|WP_Error
	 */
	private static function send_images( $api, array $remote, array $images ) {
		// Old images go first: TryOn makes the first image of an empty product its main image, and
		// does not pick a new main image when the current one is deleted.
		$old = isset( $remote['images'] ) && is_array( $remote['images'] ) ? $remote['images'] : array();
		foreach ( $old as $image ) {
			if ( ! empty( $image['id'] ) ) {
				$deleted = $api->delete_image( $remote['id'], $image['id'] );
				if ( is_wp_error( $deleted ) && self::is_transient( $deleted ) ) {
					return $deleted;
				}
			}
		}

		$uploaded = 0;
		foreach ( $images as $image ) {
			$result = $api->upload_image( $remote['id'], $image['path'] );
			if ( is_wp_error( $result ) ) {
				if ( self::is_transient( $result ) || 0 === $uploaded ) {
					return $result;
				}
				continue; // One bad gallery image should not block the rest.
			}
			++$uploaded;
		}
		return true;
	}

	/**
	 * The product's image files: featured image first, then the gallery, at most MAX_IMAGES.
	 *
	 * @param WC_Product $product Product.
	 * @return array<int,array{id:int,path:string,modified:int}>
	 */
	private static function image_files( $product ) {
		$ids = array_merge( array( (int) $product->get_image_id() ), array_map( 'intval', $product->get_gallery_image_ids() ) );
		$ids = array_values( array_unique( array_filter( $ids ) ) );

		$files = array();
		foreach ( $ids as $attachment_id ) {
			$path = self::sendable_file( $attachment_id );
			if ( '' === $path ) {
				continue;
			}
			$files[] = array(
				'id'       => $attachment_id,
				'path'     => $path,
				'modified' => (int) filemtime( $path ),
			);
			if ( count( $files ) >= self::MAX_IMAGES ) {
				break;
			}
		}
		return $files;
	}

	/**
	 * The file to upload for an attachment: the original when it fits TryOn's 15 MB limit, else
	 * WordPress's large size.
	 *
	 * @param int $attachment_id Attachment id.
	 * @return string Path, or '' when there is nothing usable.
	 */
	private static function sendable_file( $attachment_id ) {
		$path = get_attached_file( $attachment_id );
		if ( ! $path || ! is_readable( $path ) ) {
			return '';
		}
		// Only files in the uploads folder.
		$uploads = wp_get_upload_dir();
		$real    = realpath( $path );
		$base    = realpath( $uploads['basedir'] );
		if ( ! $real || ! $base || 0 !== strpos( $real, trailingslashit( $base ) ) ) {
			return '';
		}
		$type = wp_check_filetype( $path );
		if ( ! in_array( $type['type'], array( 'image/jpeg', 'image/png', 'image/webp' ), true ) ) {
			return '';
		}
		if ( filesize( $path ) <= 15 * MB_IN_BYTES ) {
			return $path;
		}
		$large = image_get_intermediate_size( $attachment_id, 'large' );
		if ( $large && ! empty( $large['path'] ) ) {
			$uploads = wp_get_upload_dir();
			$candidate = trailingslashit( $uploads['basedir'] ) . $large['path'];
			if ( is_readable( $candidate ) ) {
				return $candidate;
			}
		}
		return '';
	}

	/**
	 * A fingerprint of the image set, so unchanged images are not sent again.
	 *
	 * @param array $images Image files.
	 * @return string
	 */
	private static function images_hash( array $images ) {
		$parts = array();
		foreach ( $images as $image ) {
			$parts[] = $image['id'] . ':' . $image['modified'];
		}
		return md5( implode( '|', $parts ) );
	}

	/**
	 * Remember what TryOn said about a product.
	 *
	 * @param int   $product_id WooCommerce product id.
	 * @param array $remote     TryOn product.
	 * @return void
	 */
	private static function store_state( $product_id, array $remote ) {
		if ( ! empty( $remote['id'] ) ) {
			update_post_meta( $product_id, self::META_REMOTE_ID, $remote['id'] );
		}
		update_post_meta(
			$product_id,
			self::META_STATE,
			array(
				'tryon_status' => isset( $remote['tryon_status'] ) ? (string) $remote['tryon_status'] : '',
				'swap_ready'   => ! empty( $remote['swap_ready'] ),
				'images'       => isset( $remote['images'] ) && is_array( $remote['images'] ) ? count( $remote['images'] ) : 0,
				'checked'      => time(),
			)
		);
	}

	/**
	 * Deal with a failed API call: wait and retry when rate limited or unreachable, else record it.
	 *
	 * @param int      $product_id WooCommerce product id.
	 * @param WP_Error $error      Error.
	 * @return void
	 */
	private static function handle_failure( $product_id, $error ) {
		if ( 'unauthorized' === $error->get_error_code() ) {
			TryOn_Virtual_Options::update( array( 'key_rejected' => true ) );
		}
		if ( self::is_transient( $error ) ) {
			$attempts = (int) get_post_meta( $product_id, self::META_ATTEMPTS, true ) + 1;
			if ( $attempts <= self::MAX_RETRIES ) {
				update_post_meta( $product_id, self::META_ATTEMPTS, $attempts );
				update_post_meta( $product_id, self::META_QUEUED, '1' );
				self::queue( self::ACTION_SYNC, array( (int) $product_id ), self::retry_delay( $error, $attempts ) );
				return;
			}
		}
		self::record_error( $product_id, $error->get_error_code(), $error->get_error_message() );
	}

	/**
	 * Whether an error is worth trying again later: rate limited, TryOn unreachable, or a 5xx.
	 *
	 * @param WP_Error $error Error.
	 * @return bool
	 */
	private static function is_transient( $error ) {
		$data   = $error->get_error_data();
		$status = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
		return in_array( $error->get_error_code(), array( 'rate_limited', 'unreachable' ), true ) || 429 === $status || $status >= 500;
	}

	/**
	 * Seconds to wait before trying again: what TryOn asked for, else growing with each attempt.
	 *
	 * @param WP_Error $error    Error.
	 * @param int      $attempts Attempts so far.
	 * @return int
	 */
	private static function retry_delay( $error, $attempts ) {
		$data = $error->get_error_data();
		if ( is_array( $data ) && ! empty( $data['retry_after'] ) ) {
			return max( 1, min( 3600, (int) $data['retry_after'] ) );
		}
		return min( 3600, 60 * (int) pow( 2, max( 0, $attempts - 1 ) ) );
	}

	/**
	 * Record why a product could not be sent.
	 *
	 * @param int    $product_id WooCommerce product id.
	 * @param string $code       Error code.
	 * @param string $message    Message for the merchant.
	 * @return void
	 */
	private static function record_error( $product_id, $code, $message ) {
		update_post_meta(
			$product_id,
			self::META_ERROR,
			array(
				'code'    => (string) $code,
				'message' => (string) $message,
				'at'      => time(),
			)
		);
	}

	/**
	 * Slugs of WooCommerce product categories, from their ids.
	 *
	 * @param int[] $term_ids Term ids.
	 * @return string[]
	 */
	public static function category_slugs( $term_ids ) {
		$slugs = array();
		foreach ( (array) $term_ids as $term_id ) {
			$term = get_term( absint( $term_id ), 'product_cat' );
			if ( $term && ! is_wp_error( $term ) ) {
				$slugs[] = $term->slug;
			}
		}
		return $slugs;
	}

	/**
	 * Forget every link to TryOn products (connecting a different account).
	 *
	 * @return void
	 */
	public static function forget_remote_links() {
		foreach ( array( self::META_REMOTE_ID, self::META_STATE, self::META_IMAGES_HASH, self::META_SENT ) as $key ) {
			delete_post_meta_by_key( $key );
		}
	}

	/**
	 * The WooCommerce product a TryOn product belongs to, or 0.
	 *
	 * @param array $remote TryOn product.
	 * @return int
	 */
	private static function local_id_for( array $remote ) {
		$external = isset( $remote['external_id'] ) ? (string) $remote['external_id'] : '';
		if ( '' === $external || ! ctype_digit( $external ) ) {
			return 0;
		}
		$id = (int) $external;
		if ( 'product' !== get_post_type( $id ) ) {
			return 0;
		}
		// Only products this store linked, or switched on and not linked yet. An account can hold
		// products made elsewhere (the panel, the API) whose external id happens to be a number.
		$linked = (string) get_post_meta( $id, self::META_REMOTE_ID, true );
		if ( '' !== $linked ) {
			return $linked === (string) $remote['id'] ? $id : 0;
		}
		return self::is_enabled( $id ) ? $id : 0;
	}

	/**
	 * WooCommerce products linked to a TryOn product.
	 *
	 * @return int[]
	 */
	private static function linked_product_ids() {
		return array_map(
			'intval',
			get_posts(
				array(
					'post_type'      => 'product',
					'post_status'    => 'any',
					'fields'         => 'ids',
					'posts_per_page' => -1,
					'meta_key'       => self::META_REMOTE_ID, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- background job.
					'no_found_rows'  => true,
				)
			)
		);
	}
}
