<?php
/**
 * TryOn product categories and how WooCommerce products map to them.
 *
 * @package TryOnVirtual
 */

defined( 'ABSPATH' ) || exit;

/**
 * TryOn needs to know what a product is (clothes, eyewear, ...) to pick the right AI model.
 *
 * A product's category comes from, in order: its own override, the first of its WooCommerce
 * categories that the merchant mapped, the store's main category.
 */
class TryOn_Virtual_Categories {

	const OVERRIDE_META = '_tryon_virtual_category';

	/**
	 * TryOn categories, keyed by API value, with their labels.
	 *
	 * @return array<string,string>
	 */
	public static function choices() {
		return array(
			'clothes' => __( 'Clothing', 'tryon-virtual-try-on' ),
			'eyewear' => __( 'Eyewear', 'tryon-virtual-try-on' ),
			'jewelry' => __( 'Jewelry', 'tryon-virtual-try-on' ),
			'watch'   => __( 'Watches', 'tryon-virtual-try-on' ),
			'shoes'   => __( 'Shoes', 'tryon-virtual-try-on' ),
			'bag'     => __( 'Bags', 'tryon-virtual-try-on' ),
			'luggage' => __( 'Luggage', 'tryon-virtual-try-on' ),
		);
	}

	/**
	 * Whether a value is a TryOn category.
	 *
	 * @param mixed $value Value.
	 * @return bool
	 */
	public static function is_valid( $value ) {
		return is_string( $value ) && array_key_exists( $value, self::choices() );
	}

	/**
	 * Clean a WooCommerce category → TryOn category map.
	 *
	 * @param mixed $raw Submitted map.
	 * @return array<int,string>
	 */
	public static function sanitize_map( $raw ) {
		$clean = array();
		if ( ! is_array( $raw ) ) {
			return $clean;
		}
		foreach ( $raw as $term_id => $category ) {
			$term_id = absint( $term_id );
			if ( $term_id > 0 && self::is_valid( $category ) ) {
				$clean[ $term_id ] = $category;
			}
		}
		return $clean;
	}

	/**
	 * The TryOn category a product goes to TryOn with, and where it came from.
	 *
	 * @param WC_Product $product Product.
	 * @return array{category:string,source:string} source is override, mapped, default or none.
	 */
	public static function for_product( $product ) {
		$override = (string) get_post_meta( $product->get_id(), self::OVERRIDE_META, true );
		if ( self::is_valid( $override ) ) {
			return array(
				'category' => $override,
				'source'   => 'override',
			);
		}

		$map = TryOn_Virtual_Options::get( 'category_map' );
		foreach ( $product->get_category_ids() as $term_id ) {
			if ( isset( $map[ $term_id ] ) && self::is_valid( $map[ $term_id ] ) ) {
				return array(
					'category' => $map[ $term_id ],
					'source'   => 'mapped',
				);
			}
		}

		$default = (string) TryOn_Virtual_Options::get( 'default_category' );
		if ( self::is_valid( $default ) ) {
			return array(
				'category' => $default,
				'source'   => 'default',
			);
		}

		return array(
			'category' => '',
			'source'   => 'none',
		);
	}
}
