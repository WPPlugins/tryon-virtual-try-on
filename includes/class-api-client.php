<?php
/**
 * Client for the TryOn public API.
 *
 * @package TryOnVirtual
 */

defined( 'ABSPATH' ) || exit;

/**
 * Talks to the TryOn public API (https://docs.tryonvirtual.com) with the store's API key.
 *
 * Every method returns the decoded JSON body as an array, or a WP_Error whose code is the API's
 * error code (`unauthorized`, `validation_error`, `rate_limited`, ...) and whose data holds the
 * HTTP status and, for 429, the seconds to wait.
 */
class TryOn_Virtual_Api_Client {

	/**
	 * API key used for requests.
	 *
	 * @var string
	 */
	private $key;

	/**
	 * Constructor.
	 *
	 * @param string|null $key API key; the stored one when null.
	 */
	public function __construct( $key = null ) {
		$this->key = null === $key ? TryOn_Virtual_Options::api_key() : (string) $key;
	}

	/**
	 * Current month's plan and quotas.
	 *
	 * @return array|WP_Error
	 */
	public function usage() {
		return $this->request( 'GET', '/usage' );
	}

	/**
	 * A page of products.
	 *
	 * @param array $args page, limit, external_id, tryon_status, category.
	 * @return array|WP_Error
	 */
	public function list_products( array $args = array() ) {
		return $this->request( 'GET', add_query_arg( array_map( 'rawurlencode', $args ), '/products' ) );
	}

	/**
	 * The product with this external id, or null when there is none.
	 *
	 * @param string $external_id Our side's id.
	 * @return array|null|WP_Error
	 */
	public function find_by_external_id( $external_id ) {
		$result = $this->list_products(
			array(
				'external_id' => (string) $external_id,
				'limit'       => 1,
			)
		);
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		return ! empty( $result['products'][0] ) ? $result['products'][0] : null;
	}

	/**
	 * One product.
	 *
	 * @param string $id TryOn product id.
	 * @return array|WP_Error
	 */
	public function get_product( $id ) {
		return $this->request( 'GET', '/products/' . rawurlencode( $id ) );
	}

	/**
	 * Create a product.
	 *
	 * @param array $data title, category, external_id, ...
	 * @return array|WP_Error
	 */
	public function create_product( array $data ) {
		return $this->request( 'POST', '/products', $data );
	}

	/**
	 * Change a product.
	 *
	 * @param string $id   TryOn product id.
	 * @param array  $data Fields to change.
	 * @return array|WP_Error
	 */
	public function update_product( $id, array $data ) {
		return $this->request( 'PATCH', '/products/' . rawurlencode( $id ), $data );
	}

	/**
	 * Remove one image from a product.
	 *
	 * @param string $product_id TryOn product id.
	 * @param string $image_id   TryOn image id.
	 * @return array|WP_Error
	 */
	public function delete_image( $product_id, $image_id ) {
		return $this->request( 'DELETE', '/products/' . rawurlencode( $product_id ) . '/images/' . rawurlencode( $image_id ) );
	}

	/**
	 * Upload an image file to a product. The file's bytes are sent, so this works on sites TryOn
	 * cannot reach (local, staging behind a password, private networks).
	 *
	 * @param string $product_id TryOn product id.
	 * @param string $path       Absolute path of the image file.
	 * @return array|WP_Error
	 */
	public function upload_image( $product_id, $path ) {
		if ( ! is_readable( $path ) ) {
			return new WP_Error( 'unreadable_file', __( 'The image file could not be read.', 'tryon-virtual-try-on' ) );
		}
		$bytes = file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- local file, not a URL.
		if ( false === $bytes ) {
			return new WP_Error( 'unreadable_file', __( 'The image file could not be read.', 'tryon-virtual-try-on' ) );
		}
		$type     = wp_check_filetype( $path );
		$mime     = $type['type'] ? $type['type'] : 'application/octet-stream';
		$boundary = 'tryon' . wp_generate_password( 24, false );
		$body     = '--' . $boundary . "\r\n"
			. 'Content-Disposition: form-data; name="image"; filename="' . sanitize_file_name( wp_basename( $path ) ) . "\"\r\n"
			. 'Content-Type: ' . $mime . "\r\n\r\n"
			. $bytes . "\r\n"
			. '--' . $boundary . "--\r\n";

		return $this->send(
			'POST',
			'/products/' . rawurlencode( $product_id ) . '/images',
			$body,
			'multipart/form-data; boundary=' . $boundary,
			60
		);
	}

	/**
	 * Trade a one-click connect code for an API key. Sent without the stored key: the code and the
	 * PKCE verifier are the proof. The answer holds the new key; never log it or put it in a URL.
	 *
	 * @param string $code     Code TryOn put on the return URL.
	 * @param string $verifier PKCE verifier kept on this server since the flow started.
	 * @param string $site_url The site's address, as sent to the panel when the flow started.
	 * @return array|WP_Error api_key, shop_slug, shop_name.
	 */
	public function exchange_connect_code( $code, $verifier, $site_url ) {
		return $this->send(
			'POST',
			'/connect/token',
			wp_json_encode(
				array(
					'code'          => (string) $code,
					'code_verifier' => (string) $verifier,
					'site_url'      => (string) $site_url,
				)
			),
			'application/json',
			20,
			false
		);
	}

	/**
	 * Ask TryOn to revoke the key this client holds (used when the store disconnects).
	 *
	 * @return array|WP_Error
	 */
	public function revoke_self() {
		return $this->send( 'POST', '/connect/revoke', null, 'application/json', 10 );
	}

	/**
	 * Send a JSON request.
	 *
	 * @param string     $method HTTP method.
	 * @param string     $path   Path under /v1, with query string.
	 * @param array|null $data   JSON body.
	 * @return array|WP_Error
	 */
	public function request( $method, $path, $data = null ) {
		return $this->send( $method, $path, null === $data ? null : wp_json_encode( $data ), 'application/json', 20 );
	}

	/**
	 * Send a request and decode the answer.
	 *
	 * @param string      $method       HTTP method.
	 * @param string      $path         Path under /v1.
	 * @param string|null $body         Raw body.
	 * @param string      $content_type Content type of the body.
	 * @param int         $timeout      Seconds.
	 * @param bool        $auth         Send the API key. False only for calls made before there is one.
	 * @return array|WP_Error
	 */
	private function send( $method, $path, $body, $content_type, $timeout, $auth = true ) {
		if ( $auth && '' === $this->key ) {
			return new WP_Error( 'not_connected', __( 'Connect your TryOn account first.', 'tryon-virtual-try-on' ), array( 'status' => 0 ) );
		}

		$args = array(
			'method'      => $method,
			'timeout'     => $timeout,
			'redirection' => 0,
			'headers'     => array(
				'Accept'     => 'application/json',
				'User-Agent' => 'TryOnVirtualWooCommerce/' . TRYON_VIRTUAL_VERSION . '; ' . home_url( '/' ),
			),
		);
		if ( $auth ) {
			$args['headers']['Authorization'] = 'Bearer ' . $this->key;
		}
		if ( null !== $body ) {
			$args['headers']['Content-Type'] = $content_type;
			$args['body']                    = $body;
		}

		$response = wp_remote_request( TryOn_Virtual_Environment::api_base() . $path, $args );
		if ( is_wp_error( $response ) ) {
			return new WP_Error(
				'unreachable',
				/* translators: %s: the network error. */
				sprintf( __( 'TryOn could not be reached: %s', 'tryon-virtual-try-on' ), $response->get_error_message() ),
				array( 'status' => 0 )
			);
		}

		$status  = (int) wp_remote_retrieve_response_code( $response );
		$decoded = json_decode( (string) wp_remote_retrieve_body( $response ), true );

		if ( $status >= 200 && $status < 300 ) {
			return is_array( $decoded ) ? $decoded : array();
		}

		$code    = isset( $decoded['error']['code'] ) ? (string) $decoded['error']['code'] : 'http_' . $status;
		$message = isset( $decoded['error']['message'] ) ? (string) $decoded['error']['message'] : '';
		if ( 401 === $status && $auth ) {
			$code    = 'unauthorized';
			$message = __( 'TryOn did not accept the API key. Click Connect with TryOn to connect again.', 'tryon-virtual-try-on' );
		}
		if ( '' === $message ) {
			/* translators: %d: HTTP status code. */
			$message = sprintf( __( 'TryOn answered with an error (HTTP %d).', 'tryon-virtual-try-on' ), $status );
		}

		$data = array( 'status' => $status );
		if ( 429 === $status ) {
			$retry_after = (string) wp_remote_retrieve_header( $response, 'retry-after' );
			if ( ctype_digit( $retry_after ) && (int) $retry_after > 0 ) {
				$data['retry_after'] = (int) $retry_after;
			}
		}

		return new WP_Error( $code, $message, $data );
	}
}
