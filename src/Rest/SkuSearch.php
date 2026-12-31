<?php
/**
 * SKU suggestions for the form (SPEC F3).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Rest;

use Performant\QuickOrder\Access;
use WP_Error;
use WP_REST_Request;
use WP_REST_Server;

/**
 * GET performant-quick-order/v1/sku?q=: at most 10 orderable products whose SKU equals or starts with q, or whose product ID or Global Unique ID is q.
 */
final class SkuSearch {

	public const NAMESPACE = 'performant-quick-order/v1';
	public const LIMIT     = 10;
	public const MIN_CHARS = 2;
	public const MAX_CHARS = 100;

	/**
	 * Hook the route.
	 */
	public static function register(): void {
		add_action( 'rest_api_init', array( self::class, 'register_route' ) );
	}

	/**
	 * Register the route.
	 */
	public static function register_route(): void {
		register_rest_route(
			self::NAMESPACE,
			'/sku',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'handle' ),
				'permission_callback' => array( self::class, 'permission' ),
				'args'                => array(
					'q' => array(
						'type'              => 'string',
						'required'          => true,
						'maxLength'         => self::MAX_CHARS,
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => static fn( $value ) => trim( sanitize_text_field( (string) $value ) ),
					),
				),
			)
		);
	}

	/**
	 * Who may search: anyone the form is open to, with a REST nonce (guests too).
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error
	 */
	public static function permission( WP_REST_Request $request ) {
		$nonce = $request->get_header( 'X-WP-Nonce' );
		if ( Access::can_use() && is_string( $nonce ) && wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return true;
		}
		return new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to do that.', 'performant-quick-order' ), array( 'status' => 403 ) );
	}

	/**
	 * Answer a search.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return array<int,array{sku:string,name:string,type:string,image:string,label:string}>
	 */
	public static function handle( WP_REST_Request $request ): array {
		$q = (string) $request->get_param( 'q' );
		// Characters, not bytes: SPEC F3 says "fewer than 2 characters", and strlen would let one multibyte character through.
		if ( mb_strlen( $q ) < self::MIN_CHARS ) {
			return array();
		}

		global $wpdb;
		// A product ID only when q is all digits; 0 matches no product.
		$id = ctype_digit( $q ) ? (int) $q : 0;
		// One read: SKU equals or prefixes q, or q is the product ID or Global Unique ID (WooCommerce's lookup table), published, simple, variable parent or variation,
		// and not Hidden (both exclusion terms) on the product or the variation's parent.
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT l.sku, l.product_id, p.post_title AS name, p.post_type AS type, ( SELECT t.slug FROM {$wpdb->term_relationships} tr
					INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'product_type'
					INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id
					WHERE tr.object_id = p.ID LIMIT 1 ) AS product_type,
					COALESCE( NULLIF( NULLIF( tm.meta_value, '' ), '0' ), NULLIF( NULLIF( ptm.meta_value, '' ), '0' ) ) AS image_id, am.meta_value AS image_meta
				FROM ( SELECT product_id FROM {$wpdb->wc_product_meta_lookup} WHERE sku LIKE %s
					UNION SELECT product_id FROM {$wpdb->wc_product_meta_lookup} WHERE product_id = %d
					UNION SELECT product_id FROM {$wpdb->wc_product_meta_lookup} WHERE global_unique_id = %s ) m
				INNER JOIN {$wpdb->wc_product_meta_lookup} l ON l.product_id = m.product_id
				INNER JOIN {$wpdb->posts} p ON p.ID = l.product_id
				INNER JOIN {$wpdb->posts} pp ON pp.ID = IF( p.post_type = 'product_variation', p.post_parent, p.ID )
					LEFT JOIN {$wpdb->postmeta} tm ON tm.post_id = p.ID AND tm.meta_key = '_thumbnail_id'
					LEFT JOIN {$wpdb->postmeta} ptm ON ptm.post_id = pp.ID AND ptm.meta_key = '_thumbnail_id'
					LEFT JOIN {$wpdb->postmeta} am ON am.meta_key = '_wp_attachment_metadata'
						AND am.post_id = COALESCE( NULLIF( NULLIF( tm.meta_value, '' ), '0' ), NULLIF( NULLIF( ptm.meta_value, '' ), '0' ) )
				WHERE l.sku <> ''
				AND p.post_status = 'publish' AND pp.post_status = 'publish'
				AND ( p.post_type = 'product_variation' OR ( p.post_type = 'product' AND EXISTS (
					SELECT 1 FROM {$wpdb->term_relationships} tr
					INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'product_type'
					INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id AND t.slug IN ( 'simple', 'variable' )
					WHERE tr.object_id = p.ID ) ) )
				AND ( SELECT COUNT(*) FROM {$wpdb->term_relationships} vr
					INNER JOIN {$wpdb->term_taxonomy} vt ON vt.term_taxonomy_id = vr.term_taxonomy_id AND vt.taxonomy = 'product_visibility'
					INNER JOIN {$wpdb->terms} vm ON vm.term_id = vt.term_id AND vm.slug IN ( 'exclude-from-catalog', 'exclude-from-search' )
					WHERE vr.object_id = pp.ID ) < 2
				AND ( %d = 1 OR l.stock_status IS NULL OR l.stock_status <> 'outofstock' )
				ORDER BY ( l.product_id = %d OR l.global_unique_id = %s ) DESC, l.sku ASC LIMIT %d",
				$wpdb->esc_like( $q ) . '%',
				$id,
				$q,
				self::shows_out_of_stock() ? 1 : 0,
				$id,
				$q,
				self::LIMIT
			),
			ARRAY_A
		);

		$out = array();
		foreach ( (array) $rows as $row ) {
			$out[] = array(
				'sku'   => (string) $row['sku'],
				'name'  => (string) $row['name'],
				'type'  => self::type_of( $row ),
				'image' => self::image_of( $row ),
				'label' => self::label_of( $row ),
			);
		}
		return $out;
	}

	/**
	 * The text a suggestion shows: "SKU — name", unless the perfqo_suggestion_label filter changes it. Tags are stripped, so the
	 * label is always text, never HTML; a filter that returns nothing but whitespace falls back to "SKU — name".
	 *
	 * @param array<string,mixed> $row A row from the query: sku, name and product_id.
	 */
	private static function label_of( array $row ): string {
		$sku   = (string) $row['sku'];
		$name  = (string) $row['name'];
		$label = (string) apply_filters( 'perfqo_suggestion_label', $sku . ' — ' . $name, $sku, $name, (int) $row['product_id'] );
		$label = trim( wp_strip_all_tags( $label ) );
		return '' === $label ? $sku . ' — ' . $name : $label;
	}

	/**
	 * Whether out-of-stock products are suggested. The store's own catalog setting decides (SPEC §4, "Exclude out-of-stock
	 * products from search"): WooCommerce's "Hide out of stock items" ticked means they are left out. No setting of ours.
	 */
	public static function shows_out_of_stock(): bool {
		return 'yes' !== get_option( 'woocommerce_hide_out_of_stock_items', 'no' );
	}

	/**
	 * The picker's type: a variation, a variable parent (picked, not added) or a simple product.
	 *
	 * @param array<string,mixed> $row A row from the query: post_type and product_type.
	 * @return string variation|variable|simple
	 */
	private static function type_of( array $row ): string {
		if ( 'product_variation' === $row['type'] ) {
			return 'variation';
		}
		return 'variable' === $row['product_type'] ? 'variable' : 'simple';
	}

	/**
	 * The address of the product's small image, or "". Built from the metadata the query already read, so it adds no query.
	 *
	 * @param array<string,mixed> $row A row from the query: image_id and image_meta.
	 */
	private static function image_of( array $row ): string {
		$meta = maybe_unserialize( $row['image_meta'] ?? '' );
		if ( ! is_array( $meta ) || empty( $row['image_id'] ) || ! is_string( $meta['file'] ?? null ) ) {
			return '';
		}
		$size = '';
		foreach ( array( 'woocommerce_gallery_thumbnail', 'thumbnail' ) as $name ) {
			if ( isset( $meta['sizes'][ $name ]['file'] ) && is_string( $meta['sizes'][ $name ]['file'] ) && '' !== $meta['sizes'][ $name ]['file'] ) {
				$size = $meta['sizes'][ $name ]['file'];
				break;
			}
		}
		if ( '' === $size ) {
			return '';
		}
		$base = trailingslashit( wp_get_upload_dir()['baseurl'] );
		// Filtered with the full file's address so offload and CDN plugins apply; the size's file name then replaces the full file's.
		$full = (string) apply_filters( 'wp_get_attachment_url', $base . $meta['file'], (int) $row['image_id'] ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Core's hook.
		$pos  = strrpos( $full, '/' );
		return esc_url_raw( false === $pos ? '' : substr( $full, 0, $pos + 1 ) . $size );
	}
}
