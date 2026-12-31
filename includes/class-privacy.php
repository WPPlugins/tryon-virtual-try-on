<?php
/**
 * Privacy policy text for the site owner.
 *
 * @package TryOnVirtual
 */

defined( 'ABSPATH' ) || exit;

/**
 * Suggests privacy policy text (Settings → Privacy → Policy guide).
 *
 * The plugin itself stores no shopper data in WordPress. Shopper photos go from the shopper's
 * browser to TryOn when they use try-on.
 */
class TryOn_Virtual_Privacy {

	/**
	 * Hook up.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'add_policy_text' ) );
	}

	/**
	 * Register the suggested text.
	 *
	 * @return void
	 */
	public static function add_policy_text() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}
		$content  = '<p class="privacy-policy-tutorial">' . esc_html__( 'TryOn Virtual adds a virtual try-on to product pages. Suggested text for your policy:', 'tryon-virtual-try-on' ) . '</p>';
		$content .= '<p><strong class="privacy-policy-tutorial">' . esc_html__( 'Suggested text:', 'tryon-virtual-try-on' ) . ' </strong>';
		$content .= esc_html__( 'Our product pages offer a virtual try-on provided by TryOn Virtual. When you use it, the photo you choose and the product you are viewing are sent to TryOn Virtual to create the try-on image. On product pages that offer try-on, the try-on script is loaded from TryOn Virtual\'s servers, which receive your IP address and browser details as with any web request.', 'tryon-virtual-try-on' );
		$content .= '</p><p>';
		$content .= sprintf(
			/* translators: 1: privacy policy URL, 2: terms URL. */
			wp_kses( __( 'See TryOn Virtual\'s <a href="%1$s">privacy policy</a> and <a href="%2$s">terms of service</a>.', 'tryon-virtual-try-on' ), array( 'a' => array( 'href' => array() ) ) ),
			esc_url( 'https://tryonvirtual.com/privacy-policy' ),
			esc_url( 'https://tryonvirtual.com/terms-of-service' )
		);
		$content .= '</p>';

		wp_add_privacy_policy_content( __( 'TryOn Virtual', 'tryon-virtual-try-on' ), wp_kses_post( $content ) );
	}
}
