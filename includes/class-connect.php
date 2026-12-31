<?php
/**
 * One-click connect: the merchant approves the store in the TryOn panel instead of pasting a key.
 *
 * @package TryOnVirtual
 */

defined( 'ABSPATH' ) || exit;

/**
 * Starts the connect flow and takes the merchant's return from the TryOn panel.
 *
 * The flow is OAuth's authorization code with PKCE. `state` ties the return to the WordPress user
 * who started it; the PKCE verifier never leaves this server, so a code seen anywhere else (browser
 * history, a referrer, a proxy log) cannot be exchanged for a key.
 */
class TryOn_Virtual_Connect {

	const TRANSIENT_PREFIX = 'tryon_virtual_connect_';
	const TTL              = 45 * MINUTE_IN_SECONDS; // Longer than the panel keeps the pending request (30 minutes), so a slow signup does not end in invalid_state.
	const PAGE             = 'tryon-virtual';

	/**
	 * Hook up.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'handle_return' ) );
	}

	/**
	 * Start a connect flow for the current user: remember a fresh state and verifier, and return
	 * the TryOn panel URL the browser goes to.
	 *
	 * @return string Panel URL, or '' when no secure random bytes were available.
	 */
	public static function start_url() {
		try {
			$state    = self::base64url( random_bytes( 24 ) );
			$verifier = self::base64url( random_bytes( 32 ) );
		} catch ( Exception $e ) {
			return '';
		}

		set_transient(
			self::TRANSIENT_PREFIX . $state,
			array(
				'verifier' => $verifier,
				'user_id'  => get_current_user_id(),
			),
			self::TTL
		);

		return add_query_arg(
			array(
				'site'      => rawurlencode( site_url( '/' ) ),
				'name'      => rawurlencode( self::site_name() ),
				'return'    => rawurlencode( self::return_url() ),
				'state'     => rawurlencode( $state ),
				'challenge' => rawurlencode( self::base64url( hash( 'sha256', $verifier, true ) ) ),
			),
			TryOn_Virtual_Environment::panel_url( '/connect/woocommerce' )
		);
	}

	/**
	 * The store's name as the merchant wrote it: get_bloginfo() gives it HTML-encoded (Sarah&#039;s),
	 * and a blank Site Title falls back to the site's host so the panel still has a name to show.
	 *
	 * @return string
	 */
	private static function site_name() {
		$name = trim( wp_specialchars_decode( get_bloginfo( 'name' ), ENT_QUOTES ) );
		if ( '' === $name ) {
			$host = wp_parse_url( site_url( '/' ), PHP_URL_HOST );
			$name = is_string( $host ) ? $host : '';
		}
		return $name;
	}

	/**
	 * The merchant's return from the TryOn panel (on `admin_init`). Does nothing unless this is the
	 * plugin's page with a connect result on it and the user may manage the shop; otherwise it
	 * always redirects (so the code leaves the address bar) and exits.
	 *
	 * @return void
	 */
	public static function handle_return() {
		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- `state` is this flow's nonce: single use, bound to the user, checked in take_pending().
		if ( ! isset( $_GET['page'] ) || self::PAGE !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
			return;
		}
		if ( ! isset( $_GET['tryon_connect_code'] ) && ! isset( $_GET['tryon_connect_error'] ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}

		$state   = isset( $_GET['state'] ) && is_string( $_GET['state'] ) ? wp_unslash( $_GET['state'] ) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- checked against a strict pattern in take_pending().
		$pending = self::take_pending( $state );
		if ( null === $pending ) {
			self::finish( array( 'tryon_connect_failed' => 'invalid_state' ) );
		}

		if ( isset( $_GET['tryon_connect_error'] ) ) {
			$error = sanitize_key( wp_unslash( $_GET['tryon_connect_error'] ) );
			self::finish( 'access_denied' === $error ? array( 'tryon_connect_cancelled' => '1' ) : array( 'tryon_connect_failed' => 'try_again' ) );
		}

		$code = sanitize_text_field( wp_unslash( $_GET['tryon_connect_code'] ) );
		if ( '' === $code || strlen( $code ) > 512 ) {
			self::finish( array( 'tryon_connect_failed' => 'invalid_grant' ) );
		}

		$api    = new TryOn_Virtual_Api_Client( '' );
		$result = $api->exchange_connect_code( $code, $pending['verifier'], site_url( '/' ) );
		if ( is_wp_error( $result ) ) {
			$data    = $result->get_error_data();
			$status  = is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
			$outcome = ( 400 === $status && 'invalid_grant' === $result->get_error_code() ) ? 'invalid_grant' : 'try_again';
			self::finish( array( 'tryon_connect_failed' => $outcome ) );
		}

		$key  = isset( $result['api_key'] ) && is_string( $result['api_key'] ) ? trim( $result['api_key'] ) : '';
		$slug = isset( $result['shop_slug'] ) && is_string( $result['shop_slug'] ) ? sanitize_title( $result['shop_slug'] ) : '';
		$name = isset( $result['shop_name'] ) && is_string( $result['shop_name'] ) ? sanitize_text_field( $result['shop_name'] ) : '';
		if ( 0 !== strpos( $key, 'tryon_sk_' ) || '' === $slug ) {
			self::finish( array( 'tryon_connect_failed' => 'try_again' ) );
		}

		TryOn_Virtual_Options::store_connection( $key, $slug, $name, 'connect' );
		self::finish( array( 'tryon_connected' => '1' ) );
		// phpcs:enable WordPress.Security.NonceVerification.Recommended
	}

	/**
	 * The pending flow for this state, if it exists and the current user started it. It is
	 * deleted when found, so a return link works once.
	 *
	 * @param string $state State from the return URL.
	 * @return array|null verifier and user_id, or null.
	 */
	private static function take_pending( $state ) {
		if ( ! preg_match( '/^[A-Za-z0-9_-]{16,128}$/', $state ) ) {
			return null;
		}
		$pending = get_transient( self::TRANSIENT_PREFIX . $state );
		if ( ! is_array( $pending ) || empty( $pending['verifier'] ) || ! isset( $pending['user_id'] ) ) {
			return null;
		}
		$user_id = get_current_user_id();
		if ( ! $user_id || (int) $pending['user_id'] !== $user_id ) {
			return null;
		}
		delete_transient( self::TRANSIENT_PREFIX . $state );
		return $pending;
	}

	/**
	 * Back to the plugin's page with one result parameter, and stop.
	 *
	 * @param array $result One of tryon_connected, tryon_connect_failed, tryon_connect_cancelled.
	 * @return void
	 */
	private static function finish( array $result ) {
		wp_safe_redirect( add_query_arg( $result, self::return_url() ) );
		exit;
	}

	/**
	 * The plugin's page, where TryOn sends the merchant back.
	 *
	 * @return string
	 */
	private static function return_url() {
		return admin_url( 'admin.php?page=' . self::PAGE );
	}

	/**
	 * Base64url without padding (RFC 7636).
	 *
	 * @param string $bytes Raw bytes.
	 * @return string
	 */
	private static function base64url( $bytes ) {
		return rtrim( strtr( base64_encode( $bytes ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- PKCE and state encoding, not obfuscation.
	}
}
