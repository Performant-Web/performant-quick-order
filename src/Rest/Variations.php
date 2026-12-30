<?php
/**
 * The variations of a variable parent SKU (SPEC F13).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Rest;

use WP_REST_Request;
use WP_REST_Server;

/**
 * GET performant-quick-order/v1/variations?sku=: the orderable variations of one variable parent.
 *
 * Indexes (SPEC §15 question 8): the parent is found by the `sku` index of wc_product_meta_lookup
 * (as Lines\Resolver does); its variations by core's `post_parent` index on wp_posts.
 */
final class Variations {

	public const DEFAULT_MAX = 50;
	public const HARD_MAX    = 100;

	private const ROW_SEP = "\x1e";
	private const COL_SEP = "\x1f";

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
			SkuSearch::NAMESPACE,
			'/variations',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( self::class, 'handle' ),
				'permission_callback' => array( SkuSearch::class, 'permission' ),
				'args'                => array(
					'sku' => array(
						'type'              => 'string',
						'required'          => true,
						'maxLength'         => SkuSearch::MAX_CHARS,
						'validate_callback' => 'rest_validate_request_arg',
						'sanitize_callback' => static fn( $value ) => trim( sanitize_text_field( (string) $value ) ),
					),
				),
			)
		);
	}

	/**
	 * How many variations one answer lists.
	 */
	public static function max(): int {
		$max = (int) apply_filters( 'perfqo_max_variations', self::DEFAULT_MAX ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
		return max( 1, min( self::HARD_MAX, $max ) );
	}

	/**
	 * The empty answer.
	 *
	 * @return array{variations:array<int,array{sku:string,attributes:string,stock_status:string}>,unorderable:int,more:bool}
	 */
	private static function empty_answer(): array {
		return array(
			'variations'  => array(),
			'unorderable' => 0,
			'more'        => false,
		);
	}

	/**
	 * Answer a request.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return array{variations:array<int,array{sku:string,attributes:string,stock_status:string}>,unorderable:int,more:bool}
	 */
	public static function handle( WP_REST_Request $request ): array {
		$sku = (string) $request->get_param( 'sku' );
		// Characters, not bytes, as SkuSearch.
		if ( mb_strlen( $sku ) < SkuSearch::MIN_CHARS ) {
			return self::empty_answer();
		}
		$parent_id = self::parent_id( $sku );
		return $parent_id ? self::of_parent( $parent_id, self::max() ) : self::empty_answer();
	}

	/**
	 * Query 1: the one published, visible variable product with exactly this SKU; 0 for none or a shared SKU.
	 *
	 * @param string $sku The SKU.
	 */
	private static function parent_id( string $sku ): int {
		global $wpdb;
		$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT p.ID FROM {$wpdb->wc_product_meta_lookup} l
				INNER JOIN {$wpdb->posts} p ON p.ID = l.product_id
				WHERE l.sku = %s AND p.post_type = 'product' AND p.post_status = 'publish'
				AND EXISTS (
					SELECT 1 FROM {$wpdb->term_relationships} tr
					INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id AND tt.taxonomy = 'product_type'
					INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id AND t.slug = 'variable'
					WHERE tr.object_id = p.ID )
				AND ( SELECT COUNT(*) FROM {$wpdb->term_relationships} vr
					INNER JOIN {$wpdb->term_taxonomy} vt ON vt.term_taxonomy_id = vr.term_taxonomy_id AND vt.taxonomy = 'product_visibility'
					INNER JOIN {$wpdb->terms} vm ON vm.term_id = vt.term_id AND vm.slug IN ( 'exclude-from-catalog', 'exclude-from-search' )
					WHERE vr.object_id = p.ID ) < 2
				LIMIT 2",
				$sku
			)
		);
		return 1 === count( (array) $ids ) ? (int) $ids[0] : 0;
	}

	/**
	 * Query 2: the variations of a parent, in menu order, plus how many cannot be ordered.
	 *
	 * Orderable rows sort first, so a row that is not orderable is only ever fetched when the orderable ones
	 * ran out; every row carries the count of unorderable ones.
	 *
	 * @param int $parent_id The variable product's ID.
	 * @param int $limit     How many to list.
	 * @return array{variations:array<int,array{sku:string,attributes:string,stock_status:string}>,unorderable:int,more:bool}
	 */
	public static function of_parent( int $parent_id, int $limit ): array {
		global $wpdb;
		// Out-of-stock variations are left out of the list and the count when the store hides them (SkuSearch::shows_out_of_stock).
		$show = SkuSearch::shows_out_of_stock() ? 1 : 0;
		// "Orderable" (a SKU, a price, no empty "Any" attribute) is written out twice, once per alias set.
		$rows = $wpdb->get_results( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			$wpdb->prepare(
				"SELECT p.ID, l.sku, l.stock_status, ( l.sku IS NOT NULL AND l.sku <> '' AND pr.meta_value IS NOT NULL AND pr.meta_value <> ''
					AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} em WHERE em.post_id = p.ID
						AND LEFT( em.meta_key, 10 ) = 'attribute_' AND em.meta_value = '' ) ) AS is_ok,
					( SELECT COUNT(*) FROM {$wpdb->posts} v
						LEFT JOIN {$wpdb->wc_product_meta_lookup} lv ON lv.product_id = v.ID
						LEFT JOIN {$wpdb->postmeta} prv ON prv.post_id = v.ID AND prv.meta_key = '_price'
						WHERE v.post_parent = %d AND v.post_type = 'product_variation' AND v.post_status = 'publish'
						AND ( %d = 1 OR lv.stock_status IS NULL OR lv.stock_status <> 'outofstock' )
						AND NOT ( lv.sku IS NOT NULL AND lv.sku <> '' AND prv.meta_value IS NOT NULL AND prv.meta_value <> ''
					AND NOT EXISTS ( SELECT 1 FROM {$wpdb->postmeta} em WHERE em.post_id = v.ID
						AND LEFT( em.meta_key, 10 ) = 'attribute_' AND em.meta_value = '' ) ) ) AS unorderable,
					( SELECT pa.meta_value FROM {$wpdb->postmeta} pa WHERE pa.post_id = %d AND pa.meta_key = '_product_attributes' LIMIT 1 ) AS parent_attributes,
					GROUP_CONCAT( CONCAT( am.meta_key, CHAR(31), COALESCE( t.name, am.meta_value ) ) SEPARATOR %s ) AS attrs
				FROM {$wpdb->posts} p
				LEFT JOIN {$wpdb->wc_product_meta_lookup} l ON l.product_id = p.ID
				LEFT JOIN {$wpdb->postmeta} pr ON pr.post_id = p.ID AND pr.meta_key = '_price'
				LEFT JOIN {$wpdb->postmeta} am ON am.post_id = p.ID AND LEFT( am.meta_key, 10 ) = 'attribute_'
				LEFT JOIN ( {$wpdb->term_taxonomy} tt INNER JOIN {$wpdb->terms} t ON t.term_id = tt.term_id )
					ON tt.taxonomy = SUBSTRING( am.meta_key, 11 ) AND t.slug = am.meta_value
				WHERE p.post_parent = %d AND p.post_type = 'product_variation' AND p.post_status = 'publish'
				AND ( %d = 1 OR l.stock_status IS NULL OR l.stock_status <> 'outofstock' )
				GROUP BY p.ID
				ORDER BY is_ok DESC, p.menu_order ASC, p.ID ASC
				LIMIT %d",
				$parent_id,
				$show,
				$parent_id,
				self::ROW_SEP,
				$parent_id,
				$show,
				$limit + 1
			),
			ARRAY_A
		);

		return self::shape( (array) $rows, $limit );
	}

	/**
	 * Turn rows into the answer.
	 *
	 * @param array<int,array<string,mixed>> $rows  Rows of query 2.
	 * @param int                            $limit How many to list.
	 * @return array{variations:array<int,array{sku:string,attributes:string,stock_status:string}>,unorderable:int,more:bool}
	 */
	private static function shape( array $rows, int $limit ): array {
		$answer = self::empty_answer();
		if ( ! $rows ) {
			return $answer;
		}
		$answer['unorderable'] = (int) $rows[0]['unorderable'];
		$order                 = array_keys( (array) maybe_unserialize( (string) $rows[0]['parent_attributes'] ) );

		foreach ( $rows as $row ) {
			if ( ! (int) $row['is_ok'] ) {
				continue;
			}
			if ( count( $answer['variations'] ) >= $limit ) {
				$answer['more'] = true;
				break;
			}
			$answer['variations'][] = array(
				'sku'          => (string) $row['sku'],
				'attributes'   => self::attribute_text( (string) $row['attrs'], $order ),
				'stock_status' => (string) $row['stock_status'],
			);
		}
		return $answer;
	}

	/**
	 * The attribute values as text, in the order of the parent's attributes.
	 *
	 * @param string            $packed Packed "attribute_x<US>Value" pairs.
	 * @param array<int,string> $order  The parent's attribute keys.
	 */
	private static function attribute_text( string $packed, array $order ): string {
		$values = array();
		foreach ( '' === $packed ? array() : explode( self::ROW_SEP, $packed ) as $pair ) {
			list( $key, $value ) = array_pad( explode( self::COL_SEP, $pair, 2 ), 2, '' );
			$pos                 = array_search( substr( $key, 10 ), $order, true );
			$values[ $key ]      = array( false === $pos ? PHP_INT_MAX : $pos, $value );
		}
		uasort( $values, static fn( $a, $b ) => $a[0] <=> $b[0] );
		return implode( ', ', array_column( $values, 1 ) );
	}
}
