<?php
/**
 * The wp-admin menu and screens.
 *
 * @package TryOnVirtual
 */

defined( 'ABSPATH' ) || exit;

/**
 * Adds the TryOn menu. Every screen is the same React app (build/admin), told which page to show.
 */
class TryOn_Virtual_Admin {

	const SLUG = 'tryon-virtual';

	/**
	 * Hook up.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_menu', array( __CLASS__, 'menu' ) );
		add_action( 'admin_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'admin_notices', array( __CLASS__, 'setup_notice' ) );
		add_action( 'wp_ajax_tryon_virtual_dismiss_notice', array( __CLASS__, 'dismiss_notice' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( TRYON_VIRTUAL_FILE ), array( __CLASS__, 'action_links' ) );
	}

	/**
	 * Pages of the app: slug suffix => [menu title, page key].
	 *
	 * @return array
	 */
	private static function pages() {
		return array(
			''          => array( __( 'Dashboard', 'tryon-virtual-try-on' ), 'dashboard' ),
			'-products' => array( __( 'Products', 'tryon-virtual-try-on' ), 'products' ),
			'-settings' => array( __( 'Settings', 'tryon-virtual-try-on' ), 'settings' ),
			'-plan'     => array( __( 'Plan', 'tryon-virtual-try-on' ), 'plan' ),
			'-help'     => array( __( 'Help', 'tryon-virtual-try-on' ), 'help' ),
		);
	}

	/**
	 * Register the menu.
	 *
	 * @return void
	 */
	public static function menu() {
		add_menu_page(
			__( 'TryOn Virtual', 'tryon-virtual-try-on' ),
			__( 'TryOn', 'tryon-virtual-try-on' ),
			'manage_woocommerce',
			self::SLUG,
			array( __CLASS__, 'render' ),
			self::menu_icon(),
			56
		);
		foreach ( self::pages() as $suffix => $page ) {
			add_submenu_page(
				self::SLUG,
				/* translators: %s: page name, e.g. Products. */
				sprintf( __( 'TryOn %s', 'tryon-virtual-try-on' ), $page[0] ),
				$page[0],
				'manage_woocommerce',
				self::SLUG . $suffix,
				array( __CLASS__, 'render' )
			);
		}
	}

	/**
	 * The page key of the current screen, or '' when it is not ours.
	 *
	 * @return string
	 */
	private static function current_page() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- reading which screen is open.
		$slug = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : '';
		foreach ( self::pages() as $suffix => $page ) {
			if ( self::SLUG . $suffix === $slug ) {
				return $page[1];
			}
		}
		return '';
	}

	/**
	 * The app's mount point.
	 *
	 * @return void
	 */
	public static function render() {
		printf(
			'<div class="wrap tryon-virtual-wrap"><div id="tryon-virtual-root" data-page="%s"><p class="tryon-virtual-loading">%s</p></div></div>',
			esc_attr( self::current_page() ),
			esc_html__( 'Loading…', 'tryon-virtual-try-on' )
		);
	}

	/**
	 * Load the app on our screens only.
	 *
	 * @return void
	 */
	public static function enqueue() {
		$page = self::current_page();
		if ( '' === $page ) {
			return;
		}
		$asset_file = TRYON_VIRTUAL_DIR . 'build/admin/index.asset.php';
		$asset      = file_exists( $asset_file ) ? require $asset_file : array(
			'dependencies' => array(),
			'version'      => TRYON_VIRTUAL_VERSION,
		);

		wp_enqueue_script( 'tryon-virtual-admin', TRYON_VIRTUAL_URL . 'build/admin/index.js', $asset['dependencies'], $asset['version'], true );
		wp_enqueue_style( 'tryon-virtual-admin', TRYON_VIRTUAL_URL . 'build/admin/style-index.css', array( 'wp-components' ), $asset['version'] );
		wp_style_add_data( 'tryon-virtual-admin', 'rtl', 'replace' );
		wp_set_script_translations( 'tryon-virtual-admin', 'tryon-virtual-try-on' );

		$base = admin_url( 'admin.php?page=' . self::SLUG );
		wp_add_inline_script(
			'tryon-virtual-admin',
			'window.tryonVirtual = ' . wp_json_encode(
				array(
					'page'    => $page,
					'version' => TRYON_VIRTUAL_VERSION,
					'state'   => TryOn_Virtual_Rest_Controller::state(),
					'urls'    => array(
						'dashboard'   => $base,
						'products'    => $base . '-products',
						'settings'    => $base . '-settings',
						'plan'        => $base . '-plan',
						'help'        => $base . '-help',
						'shop'        => function_exists( 'wc_get_page_permalink' ) ? wc_get_page_permalink( 'shop' ) : home_url( '/' ),
						'newProduct'  => admin_url( 'post-new.php?post_type=product' ),
						'icon'        => TRYON_VIRTUAL_URL . 'assets/images/icon.png',
						'siteEditor'  => admin_url( 'site-editor.php?postType=wp_template&postId=' . rawurlencode( get_stylesheet() . '//single-product' ) . '&canvas=edit' ),
					),
				)
			) . ';',
			'before'
		);
	}

	/**
	 * One notice outside our screens: on the Plugins screen, until setup is done or dismissed.
	 *
	 * @return void
	 */
	public static function setup_notice() {
		$screen = get_current_screen();
		if ( ! $screen || 'plugins' !== $screen->id || ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$settings = TryOn_Virtual_Options::all();
		if ( $settings['onboarding_done'] || $settings['notice_dismissed'] ) {
			return;
		}
		$nonce = wp_create_nonce( 'tryon_virtual_dismiss_notice' );
		?>
		<div class="notice notice-info is-dismissible tryon-virtual-setup-notice" data-nonce="<?php echo esc_attr( $nonce ); ?>">
			<p>
				<strong><?php esc_html_e( 'TryOn Virtual is installed.', 'tryon-virtual-try-on' ); ?></strong>
				<?php esc_html_e( 'Connect your account and choose your products to show the try-on button on your store.', 'tryon-virtual-try-on' ); ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=' . self::SLUG ) ); ?>"><?php esc_html_e( 'Set up TryOn', 'tryon-virtual-try-on' ); ?></a>
			</p>
		</div>
		<?php
		wp_add_inline_script(
			'common',
			"jQuery(document).on('click','.tryon-virtual-setup-notice .notice-dismiss',function(){var n=jQuery(this).closest('.tryon-virtual-setup-notice');jQuery.post(ajaxurl,{action:'tryon_virtual_dismiss_notice',_ajax_nonce:n.data('nonce')});});"
		);
	}

	/**
	 * Remember that the setup notice was dismissed.
	 *
	 * @return void
	 */
	public static function dismiss_notice() {
		check_ajax_referer( 'tryon_virtual_dismiss_notice' );
		if ( current_user_can( 'manage_woocommerce' ) ) {
			TryOn_Virtual_Options::update( array( 'notice_dismissed' => true ) );
		}
		wp_send_json_success();
	}

	/**
	 * "Set up" or "Settings" link on the Plugins screen.
	 *
	 * @param array $links Links.
	 * @return array
	 */
	public static function action_links( $links ) {
		$label = TryOn_Virtual_Options::get( 'onboarding_done' ) ? __( 'Settings', 'tryon-virtual-try-on' ) : __( 'Set up', 'tryon-virtual-try-on' );
		$page  = TryOn_Virtual_Options::get( 'onboarding_done' ) ? self::SLUG . '-settings' : self::SLUG;
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'admin.php?page=' . $page ) ) . '">' . esc_html( $label ) . '</a>' );
		return $links;
	}

	/**
	 * The menu icon: a small sparkle over a hanger line, as a data URI WordPress colours itself.
	 *
	 * @return string
	 */
	private static function menu_icon() {
		$svg = '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20"><path fill="black" d="M10 1.5l1.6 3.4 3.6 1-2.8 2.5.7 3.6L10 10.2 6.9 12l.7-3.6L4.8 5.9l3.6-1zM3 15.5h14a1 1 0 010 2H3a1 1 0 010-2z"/></svg>';
		return 'data:image/svg+xml;base64,' . base64_encode( $svg ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- SVG menu icon, the documented way.
	}
}
