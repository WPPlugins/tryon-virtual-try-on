<?php
/**
 * The try-on button on product pages.
 *
 * @package TryOnVirtual
 */

defined( 'ABSPATH' ) || exit;

/**
 * Puts the try-on button on single product pages and loads the TryOn script there.
 *
 * Three ways in, the button is drawn once whichever runs first:
 * - the "TryOn button" block, which block themes get after the Add to Cart block automatically;
 * - classic themes' `woocommerce_single_product_summary` hook, or the hook after the add to cart form
 *   for templates that skip the summary;
 * - the `[tryon_virtual_button]` shortcode, for page builders.
 *
 * Nothing here calls TryOn: whether the product has try-on comes from local data.
 */
class TryOn_Virtual_Storefront {

	const SHORTCODE = 'tryon_virtual_button';

	/**
	 * Whether the button was drawn on this page.
	 *
	 * @var bool
	 */
	private static $rendered = false;

	/**
	 * Hook everything up.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_block' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'render_in_summary' ), 35 );
		add_action( 'woocommerce_after_add_to_cart_form', array( __CLASS__, 'render_after_cart_form' ) );
		add_shortcode( self::SHORTCODE, array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * Register the block (its editor script is built into build/blocks/try-on-button).
	 *
	 * @return void
	 */
	public static function register_block() {
		register_block_type(
			TRYON_VIRTUAL_DIR . 'build/blocks/try-on-button',
			array( 'render_callback' => array( __CLASS__, 'render_block' ) )
		);
	}

	/**
	 * The product page's product, when try-on is live for it.
	 *
	 * @return WC_Product|null
	 */
	public static function current_product() {
		if ( ! function_exists( 'is_product' ) || ! is_product() ) {
			return null;
		}
		$product = wc_get_product( get_queried_object_id() );
		if ( ! $product || ! TryOn_Virtual_Product_Sync::is_live( $product->get_id() ) ) {
			return null;
		}
		return $product;
	}

	/**
	 * Load the button's style and script, and TryOn's script, on a product page with try-on.
	 *
	 * @return void
	 */
	public static function enqueue() {
		$product = self::current_product();
		if ( ! $product ) {
			return;
		}

		wp_enqueue_style( 'tryon-virtual-button', TRYON_VIRTUAL_URL . 'assets/css/button.css', array(), TRYON_VIRTUAL_VERSION );
		wp_add_inline_style( 'tryon-virtual-button', self::button_css() );

		// TryOn's storefront script: the try-on window and the AI photo flow. It is the service this
		// plugin connects to, so it comes from TryOn rather than from the plugin (see readme,
		// External services).
		$bootstrap = add_query_arg(
			array(
				'shop_slug' => rawurlencode( (string) TryOn_Virtual_Options::get( 'shop_slug' ) ),
				'productId' => (string) $product->get_id(),
			),
			TryOn_Virtual_Environment::widget_base() . '/api/v1/tryon/scripts/embed/bootstrap.js'
		);
		wp_enqueue_script(
			'tryon-virtual-bootstrap',
			$bootstrap,
			array(),
			null, // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- served by TryOn, which versions it.
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		wp_enqueue_script(
			'tryon-virtual-button',
			TRYON_VIRTUAL_URL . 'assets/js/button.js',
			array(),
			TRYON_VIRTUAL_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Classic themes: in the product summary, under add to cart.
	 *
	 * @return void
	 */
	public static function render_in_summary() {
		// Block themes run this hook through WooCommerce's compatibility layer, which puts it next to
		// the price, above Add to cart. There the block (and the hook after the cart form) place it.
		if ( wp_is_block_theme() ) {
			return;
		}
		echo self::button_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in button_html().
	}

	/**
	 * Templates that skip the summary hook but print the add to cart form.
	 *
	 * @return void
	 */
	public static function render_after_cart_form() {
		// Inside the summary, the summary hook draws it (priority 35, after the form).
		if ( doing_action( 'woocommerce_single_product_summary' ) ) {
			return;
		}
		// Forms of other products (related products, quick views) get no button.
		global $product;
		if ( ! $product instanceof WC_Product || $product->get_id() !== get_queried_object_id() ) {
			return;
		}
		echo self::button_html(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped in button_html().
	}

	/**
	 * The block.
	 *
	 * @return string
	 */
	public static function render_block() {
		return self::button_html();
	}

	/**
	 * The shortcode.
	 *
	 * @return string
	 */
	public static function shortcode() {
		return self::button_html();
	}

	/**
	 * The button, the first time it is asked for on a product page with try-on; '' otherwise.
	 *
	 * @return string
	 */
	public static function button_html() {
		if ( self::$rendered ) {
			return '';
		}
		$product = self::current_product();
		if ( ! $product ) {
			return '';
		}
		self::$rendered = true;

		$button = TryOn_Virtual_Options::get( 'button' );
		$label  = '' !== $button['label'] ? $button['label'] : __( 'Try it on', 'tryon-virtual-try-on' );
		$icon   = '';
		if ( ! empty( $button['show_icon'] ) ) {
			$icon = '<svg class="tryon-virtual-button__icon" aria-hidden="true" focusable="false" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round"><path d="M12 3l1.8 3.7L18 8l-3.2 2.9.8 4.1L12 13l-3.6 2 .8-4.1L6 8l4.2-1.3z"/><path d="M5 19h14"/></svg>';
		}

		return sprintf(
			'<div class="tryon-virtual-button-wrap tryon-virtual-align-%1$s"><button type="button" class="tryon-virtual-button tryon-virtual-size-%2$s%3$s" data-tryon-virtual-product="%4$s" aria-haspopup="dialog">%5$s<span class="tryon-virtual-button__label">%6$s</span></button></div>',
			esc_attr( $button['align'] ),
			esc_attr( $button['size'] ),
			! empty( $button['full_width'] ) ? ' tryon-virtual-full' : '',
			esc_attr( (string) $product->get_id() ),
			$icon, // Fixed markup above.
			esc_html( $label )
		);
	}

	/**
	 * The merchant's colors and corner radius, from structured settings only.
	 *
	 * @return string
	 */
	private static function button_css() {
		$button = TryOn_Virtual_Options::get( 'button' );
		$vars   = array(
			'--tryon-virtual-bg'     => sanitize_hex_color( $button['background'] ),
			'--tryon-virtual-text'   => sanitize_hex_color( $button['text_color'] ),
			'--tryon-virtual-border' => sanitize_hex_color( $button['border_color'] ),
			'--tryon-virtual-radius' => absint( $button['border_radius'] ) . 'px',
		);
		$css = '';
		foreach ( $vars as $name => $value ) {
			if ( $value ) {
				$css .= $name . ':' . $value . ';';
			}
		}
		return '.tryon-virtual-button{' . $css . '}';
	}
}
