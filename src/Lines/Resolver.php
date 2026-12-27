<?php
/**
 * Resolver: one SKU in, a product to add or the reason it is refused (SPEC F5).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Lines;

use WC_Product;

/**
 * Turns a SKU into a simple product or a variation. Never touches the cart.
 */
class Resolver {

	/**
	 * Resolve a SKU.
	 *
	 * @param string $sku The SKU as typed.
	 * @return array{product_id?: int, variation_id?: int, variation?: array<string,string>, error?: string}
	 */
	public function resolve( string $sku ): array {
		$sku = trim( $sku );
		if ( '' === $sku ) {
			return array( 'error' => 'not_found' );
		}

		$id = $this->find_id( $sku );
		if ( is_array( $id ) ) {
			return $id;
		}

		$product = $id > 0 ? wc_get_product( $id ) : false;
		if ( ! $product instanceof WC_Product ) {
			return array( 'error' => 'not_found' );
		}
		return $this->resolve_product( $product );
	}

	/**
	 * Resolve a product already in hand (a past order's line may have no SKU).
	 *
	 * @param WC_Product $product The product or variation.
	 * @return array{product_id?: int, variation_id?: int, variation?: array<string,string>, error?: string}
	 */
	public function resolve_product( WC_Product $product ): array {
		if ( ! $this->is_visible( $product ) ) {
			return array( 'error' => 'not_found' );
		}

		if ( $product->is_type( 'simple' ) ) {
			return array(
				'product_id'   => $product->get_id(),
				'variation_id' => 0,
				'variation'    => array(),
			);
		}
		if ( $product->is_type( 'variable' ) ) {
			return array(
				'error'      => 'variable_parent',
				'product_id' => $product->get_id(),
			);
		}
		if ( $product->is_type( 'variation' ) ) {
			return $this->resolve_variation( $product );
		}
		return array( 'error' => 'not_orderable' );
	}

	/**
	 * Find the product id for a SKU: the filter first, then one lookup query.
	 *
	 * @param string $sku Trimmed SKU.
	 * @return int|array{error: string} Product id (0 if none) or an error.
	 */
	private function find_id( string $sku ) {
		/**
		 * Lets another plugin map a SKU to a product id (for example a barcode).
		 *
		 * @param int|null $id  Product id, or null to use the SKU lookup.
		 * @param string   $sku The SKU as typed, trimmed.
		 */
		$filtered = apply_filters( 'perfqo_resolve_sku', null, $sku );
		if ( is_int( $filtered ) && $filtered > 0 ) {
			return $filtered;
		}

		global $wpdb;
		// One indexed read of WooCommerce's lookup table; the product itself is cached by wc_get_product().
		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT l.product_id FROM {$wpdb->wc_product_meta_lookup} l
				INNER JOIN {$wpdb->posts} p ON p.ID = l.product_id
				WHERE l.sku = %s LIMIT 2",
				$sku
			)
		);
		if ( count( $ids ) > 1 ) {
			return array( 'error' => 'ambiguous' );
		}
		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Check a variation and its parent.
	 *
	 * @param WC_Product $variation The variation.
	 * @return array{product_id?: int, variation_id?: int, variation?: array<string,string>, error?: string}
	 */
	private function resolve_variation( WC_Product $variation ): array {
		$parent = wc_get_product( $variation->get_parent_id() );
		if ( ! $parent instanceof WC_Product || ! $this->is_visible( $parent ) ) {
			return array( 'error' => 'not_found' );
		}
		if ( ! $parent->is_purchasable() ) {
			return array( 'error' => 'not_purchasable' );
		}

		$attributes = $variation->get_variation_attributes();
		foreach ( $attributes as $value ) {
			if ( '' === (string) $value ) {
				return array( 'error' => 'needs_choice' );
			}
		}
		return array(
			'product_id'   => $parent->get_id(),
			'variation_id' => $variation->get_id(),
			'variation'    => $attributes,
		);
	}

	/**
	 * Published and not "Hidden" in catalog visibility (SPEC §13).
	 *
	 * @param WC_Product $product The product.
	 * @return bool
	 */
	private function is_visible( WC_Product $product ): bool {
		if ( 'publish' !== $product->get_status() ) {
			return false;
		}
		// Variations carry no visibility of their own.
		return $product->is_type( 'variation' ) || 'hidden' !== $product->get_catalog_visibility();
	}
}
