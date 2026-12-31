<?php
/**
 * SkuSearch tests (SPEC F3).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Tests;

use WP_REST_Request;
use WP_UnitTestCase;

/**
 * Covers GET performant-quick-order/v1/sku.
 */
class SkuSearchTest extends WP_UnitTestCase {

	/**
	 * Needs WooCommerce; registers routes.
	 */
	public function set_up() {
		parent::set_up();
		if ( ! class_exists( 'WooCommerce' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		do_action( 'rest_api_init' ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals
	}

	/**
	 * Save a simple product.
	 *
	 * @param string $sku    SKU.
	 * @param array  $args   Optional: status, visibility.
	 * @return \WC_Product_Simple
	 */
	private function simple( string $sku, array $args = array() ): \WC_Product_Simple {
		$p = new \WC_Product_Simple();
		$p->set_name( 'Item ' . $sku );
		$p->set_sku( $sku );
		$p->set_status( $args['status'] ?? 'publish' );
		$p->set_catalog_visibility( $args['visibility'] ?? 'visible' );
		$p->save();
		return $p;
	}

	/**
	 * Run a search.
	 *
	 * @param string      $q     Query.
	 * @param string|null $nonce Nonce header; default a valid one.
	 * @return \WP_REST_Response
	 */
	private function search( string $q, ?string $nonce = null ) {
		$request = new WP_REST_Request( 'GET', '/performant-quick-order/v1/sku' );
		$request->set_param( 'q', $q );
		$nonce = $nonce ?? wp_create_nonce( 'wp_rest' );
		if ( '' !== $nonce ) {
			$request->set_header( 'X-WP-Nonce', $nonce );
		}
		return rest_do_request( $request );
	}

	/**
	 * Prefix search: 10 items, ascending, no other prefix.
	 */
	public function test_prefix_limit_and_order(): void {
		foreach ( array( 'AB-1', 'AB-10', 'AB-11', 'AB-12', 'AB-13', 'AB-14', 'AB-15', 'AB-16', 'AB-17', 'AB-18', 'AB-19', 'AB-2', 'XY-1' ) as $sku ) {
			$this->simple( $sku );
		}
		$data = $this->search( 'AB-1' )->get_data();
		$this->assertCount( 10, $data );
		$skus   = wp_list_pluck( $data, 'sku' );
		$sorted = $skus;
		sort( $sorted, SORT_STRING );
		$this->assertSame( $sorted, $skus );
		$this->assertSame( 'AB-1', $skus[0] );
		$this->assertNotContains( 'XY-1', $skus );
		$this->assertSame( 'simple', $data[0]['type'] );
	}

	/**
	 * Short q: empty, no query.
	 */
	public function test_short_query_runs_no_query(): void {
		global $wpdb;
		$this->simple( 'AB-1' );
		\Performant\QuickOrder\Access::can_use(); // Primes the setting's option cache; the search itself is what is counted.
		wp_create_nonce( 'wp_rest' );
		$before = $wpdb->num_queries;
		$this->assertSame( array(), $this->search( 'A' )->get_data() );
		$this->assertSame( 0, $wpdb->num_queries - $before );
	}

	/**
	 * The minimum counts characters, not bytes: one 2-byte character is still short.
	 */
	public function test_minimum_counts_characters_not_bytes(): void {
		global $wpdb;
		$this->simple( 'AB-1' );
		\Performant\QuickOrder\Access::can_use(); // Primes the setting's option cache.
		$nonce  = wp_create_nonce( 'wp_rest' );
		$before = $wpdb->num_queries;
		$this->assertSame( array(), $this->search( "\u{00e9}", $nonce )->get_data() );
		$this->assertSame( 0, $wpdb->num_queries - $before );
	}

	/**
	 * A published variable parent is suggested, typed "variable", with its variations (SPEC F13).
	 */
	public function test_variable_parent_is_suggested_as_variable(): void {
		$parent = $this->variable( 'AB-1' );
		$this->variation( $parent, 'AB-1-BL' );

		$data = $this->search( 'AB-1' )->get_data();
		$this->assertSame(
			array(
				array(
					'sku'   => 'AB-1',
					'name'  => 'Item AB-1',
					'type'  => 'variable',
					'image' => '',
					'label' => 'AB-1 — Item AB-1',
				),
				array(
					'sku'   => 'AB-1-BL',
					'name'  => 'Item AB-1', // A variation takes its parent's title.
					'type'  => 'variation',
					'image' => '',
					'label' => 'AB-1-BL — Item AB-1',
				),
			),
			$data
		);
	}

	/**
	 * Only orderable, visible products; variable parents only when published and visible.
	 */
	public function test_leaves_out_unorderable(): void {
		$this->simple( 'Q-DRAFT', array( 'status' => 'draft' ) );
		$this->simple( 'Q-PRIV', array( 'status' => 'private' ) );
		$this->simple( 'Q-HID', array( 'visibility' => 'hidden' ) );
		$this->simple( 'Q-SEARCH', array( 'visibility' => 'search' ) );
		$parent = $this->variable( 'Q-PARENT' );
		$this->variation( $parent, 'Q-VAR' );
		$this->variable( 'Q-VDRAFT', array( 'status' => 'draft' ) );
		$this->variable( 'Q-VHID', array( 'visibility' => 'hidden' ) );
		$hidden_parent = $this->variable( 'Q-VHIDPAR', array( 'visibility' => 'hidden' ) );
		$this->variation( $hidden_parent, 'Q-VHIDPAR-A' );
		$this->product( new \WC_Product_Grouped(), 'Q-GROUP' );
		$this->product( new \WC_Product_External(), 'Q-EXT' );

		$skus = array();
		foreach ( $this->search( 'Q-' )->get_data() as $item ) {
			$skus[ $item['sku'] ] = $item['type'];
		}
		$this->assertSame(
			array(
				'Q-PARENT' => 'variable',
				'Q-SEARCH' => 'simple',
				'Q-VAR'    => 'variation',
			),
			$skus
		);
		$this->assertSame( 'Q-VAR', $this->search( 'Q-VAR' )->get_data()[0]['sku'] );
	}

	/**
	 * Save a variable parent.
	 *
	 * @param string $sku  SKU.
	 * @param array  $args Optional: status, visibility.
	 * @return \WC_Product_Variable
	 */
	private function variable( string $sku, array $args = array() ): \WC_Product_Variable {
		return $this->product( new \WC_Product_Variable(), $sku, $args );
	}

	/**
	 * Save a variation under a parent.
	 *
	 * @param \WC_Product_Variable $owner Variable product the variation belongs to.
	 * @param string               $sku   SKU.
	 */
	private function variation( \WC_Product_Variable $owner, string $sku ): void {
		$variation = new \WC_Product_Variation();
		$variation->set_parent_id( $owner->get_id() );
		$variation->set_sku( $sku );
		$variation->save();
	}

	/**
	 * Save any product with a name and SKU.
	 *
	 * @param \WC_Product $p    Product object.
	 * @param string      $sku  SKU.
	 * @param array       $args Optional: status, visibility.
	 * @return \WC_Product
	 */
	private function product( \WC_Product $p, string $sku, array $args = array() ): \WC_Product {
		$p->set_name( 'Item ' . $sku );
		$p->set_sku( $sku );
		$p->set_status( $args['status'] ?? 'publish' );
		$p->set_catalog_visibility( $args['visibility'] ?? 'visible' );
		$p->save();
		return $p;
	}

	/**
	 * Nonce required.
	 */
	public function test_nonce_required(): void {
		$this->assertSame( 403, $this->search( 'AB', '' )->get_status() );
		$this->assertSame( 403, $this->search( 'AB', wp_create_nonce( 'other' ) )->get_status() );
		$this->assertSame( 200, $this->search( 'AB' )->get_status() );
	}

	/**
	 * Logged-in-only gate.
	 */
	public function test_logged_in_only(): void {
		update_option( 'perfqo_logged_in_only', 'yes' );
		wp_set_current_user( 0 );
		$this->assertSame( 403, $this->search( 'AB' )->get_status() );
		wp_set_current_user( self::factory()->user->create() );
		$this->assertSame( 200, $this->search( 'AB' )->get_status() );
	}

	/**
	 * One query, and the length bound.
	 */
	public function test_one_query_and_max_length(): void {
		global $wpdb;
		$this->simple( 'ONE-1' );
		\Performant\QuickOrder\Access::can_use(); // Primes the setting's option cache.
		$nonce  = wp_create_nonce( 'wp_rest' );
		$before = $wpdb->num_queries;
		$this->search( 'ONE', $nonce );
		$this->assertSame( 1, $wpdb->num_queries - $before );
		$this->assertSame( 400, $this->search( str_repeat( 'a', 101 ) )->get_status() );
	}

	/**
	 * Set a product's Global Unique ID and save it.
	 *
	 * @param \WC_Product $p    Product.
	 * @param string      $guid Global Unique ID.
	 */
	private function with_guid( \WC_Product $p, string $guid ): void {
		$p->set_global_unique_id( $guid );
		$p->save();
	}

	/**
	 * An exact product ID is suggested first; prefix matches follow by SKU.
	 */
	public function test_product_id_matches_first(): void {
		$target = $this->simple( 'ZZ-LAST' );
		$id     = (string) $target->get_id();
		$this->simple( $id . 'A' ); // A SKU that starts with the ID digits.
		$this->simple( $id );       // A SKU equal to it.
		$data = $this->search( $id )->get_data();
		$this->assertSame( 'ZZ-LAST', $data[0]['sku'] );
		$this->assertSame( array( 'ZZ-LAST', $id, $id . 'A' ), wp_list_pluck( $data, 'sku' ) );
	}

	/**
	 * An exact Global Unique ID is suggested first.
	 */
	public function test_global_unique_id_matches_first(): void {
		$this->assertTrue( method_exists( 'WC_Product', 'set_global_unique_id' ), 'WooCommerce must provide Global Unique ID (IndexTest checks the column).' );
		$this->simple( '0123-A' );
		$this->simple( '0123456789012-X' ); // A decoy whose SKU starts with the GUID: it matches by prefix, so it must come second.
		$this->with_guid( $this->simple( 'ZZ-GTIN' ), '0123456789012' );
		$data = $this->search( '0123456789012' )->get_data();
		$this->assertSame( array( 'ZZ-GTIN', '0123456789012-X' ), wp_list_pluck( $data, 'sku' ) );
	}

	/**
	 * A product with no SKU, a draft or a Hidden product is never returned by ID or Global Unique ID.
	 */
	public function test_id_match_respects_sku_and_visibility(): void {
		$no_sku = $this->simple( '' );
		$draft  = $this->simple( 'ID-DRAFT', array( 'status' => 'draft' ) );
		$hidden = $this->simple( 'ID-HID', array( 'visibility' => 'hidden' ) );
		foreach ( array( $no_sku, $draft, $hidden ) as $p ) {
			$this->assertSame( array(), $this->search( (string) $p->get_id() )->get_data() );
		}
		$this->assertTrue( method_exists( 'WC_Product', 'set_global_unique_id' ), 'WooCommerce must provide Global Unique ID (IndexTest checks the column).' );
		$this->with_guid( $hidden, '9990001112223' );
		$this->assertSame( array(), $this->search( '9990001112223' )->get_data() );
	}

	/**
	 * Only digits match by ID: "12x" is not product 12.
	 */
	public function test_non_digit_never_matches_by_id(): void {
		$p = $this->simple( 'ND-1' );
		$this->assertSame( array(), $this->search( $p->get_id() . 'x' )->get_data() );
	}

	/**
	 * Still one query with an ID or a Global Unique ID.
	 */
	public function test_one_query_for_id_and_guid(): void {
		global $wpdb;
		$p = $this->simple( 'ONEID-1' );
		\Performant\QuickOrder\Access::can_use();
		$nonce = wp_create_nonce( 'wp_rest' );
		foreach ( array( (string) $p->get_id(), '0123456789012' ) as $q ) {
			$before = $wpdb->num_queries;
			$this->search( $q, $nonce );
			$this->assertSame( 1, $wpdb->num_queries - $before );
		}
	}

	/**
	 * WooCommerce's "Hide out of stock items" ticked: out-of-stock products and parents are not suggested,
	 * on-backorder ones are. Unticked: all of them are suggested. One query either way.
	 */
	public function test_hides_out_of_stock_when_store_hides_them(): void {
		global $wpdb;
		$out = $this->simple( 'HS-OUT' );
		$out->set_stock_status( 'outofstock' );
		$out->save();
		$back = $this->simple( 'HS-BACK' );
		$back->set_stock_status( 'onbackorder' );
		$back->save();
		$this->simple( 'HS-IN' );
		$parent = $this->variable( 'HS-PAR' );
		$this->variation( $parent, 'HS-PAR-A' );
		$wpdb->update( $wpdb->wc_product_meta_lookup, array( 'stock_status' => 'outofstock' ), array( 'product_id' => $parent->get_id() ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery

		update_option( 'woocommerce_hide_out_of_stock_items', 'yes' );
		\Performant\QuickOrder\Access::can_use(); // Primes the setting's option cache; the search itself is what is counted.
		$nonce  = wp_create_nonce( 'wp_rest' );
		$before = $wpdb->num_queries;
		$this->assertSame( array( 'HS-BACK', 'HS-IN', 'HS-PAR-A' ), wp_list_pluck( $this->search( 'HS-', $nonce )->get_data(), 'sku' ) );
		$this->assertSame( 1, $wpdb->num_queries - $before );

		update_option( 'woocommerce_hide_out_of_stock_items', 'no' );
		$this->assertSame(
			array( 'HS-BACK', 'HS-IN', 'HS-OUT', 'HS-PAR', 'HS-PAR-A' ),
			wp_list_pluck( $this->search( 'HS-' )->get_data(), 'sku' )
		);
	}

	/**
	 * Give a post a featured image whose metadata lists a thumbnail size.
	 *
	 * @param int    $post_id Post.
	 * @param string $name    File name stem.
	 * @param string $size    Size name in the metadata.
	 * @return int Attachment ID.
	 */
	private function feature( int $post_id, string $name, string $size = 'woocommerce_gallery_thumbnail' ): int {
		$att = self::factory()->attachment->create( array( 'post_mime_type' => 'image/jpeg' ) );
		update_post_meta(
			$att,
			'_wp_attachment_metadata',
			array(
				'file'  => '2026/01/' . $name . '.jpg',
				'sizes' => array( $size => array( 'file' => $name . '-100x100.jpg' ) ),
			)
		);
		update_post_meta( $post_id, '_thumbnail_id', $att ); // set_post_thumbnail() refuses an attachment with no real file.
		return $att;
	}

	/**
	 * The image is the small size's address; a variation uses its parent's; none gives "".
	 */
	public function test_image_address(): void {
		$p = $this->simple( 'IMG-1' );
		$this->feature( $p->get_id(), 'pic' );
		$q = $this->simple( 'IMG-2' );
		$this->feature( $q->get_id(), 'plain', 'thumbnail' );
		$this->simple( 'IMG-3' );
		$parent = $this->variable( 'IMG-PAR' );
		$this->feature( $parent->get_id(), 'par' );
		$this->variation( $parent, 'IMG-PAR-A' );
		$by = array_column( $this->search( 'IMG-' )->get_data(), 'image', 'sku' );
		$this->assertStringEndsWith( '/2026/01/pic-100x100.jpg', $by['IMG-1'] );
		$this->assertStringEndsWith( '/2026/01/plain-100x100.jpg', $by['IMG-2'] );
		$this->assertSame( '', $by['IMG-3'] );
		$this->assertStringEndsWith( '/2026/01/par-100x100.jpg', $by['IMG-PAR-A'] );
	}

	/**
	 * Metadata without a usable size gives "".
	 */
	public function test_image_without_sizes_is_empty(): void {
		$p   = $this->simple( 'NOSZ-1' );
		$att = $this->feature( $p->get_id(), 'x', 'medium' );
		$this->assertSame( '', $this->search( 'NOSZ-1' )->get_data()[0]['image'] );
		update_post_meta( $att, '_wp_attachment_metadata', 'junk' );
		$this->assertSame( '', $this->search( 'NOSZ-1' )->get_data()[0]['image'] );
	}

	/**
	 * Offload and CDN plugins can change the host.
	 */
	public function test_image_goes_through_attachment_url_filter(): void {
		$p = $this->simple( 'CDN-1' );
		$this->feature( $p->get_id(), 'pic' );
		add_filter( 'wp_get_attachment_url', static fn( $url ) => 'https://cdn.example.test/uploads/' . basename( $url ) );
		$this->assertSame( 'https://cdn.example.test/uploads/pic-100x100.jpg', $this->search( 'CDN-1' )->get_data()[0]['image'] );
	}

	/**
	 * Ten imaged results still cost one query.
	 */
	public function test_ten_images_one_query(): void {
		global $wpdb;
		for ( $i = 0; $i < 10; $i++ ) {
			$p = $this->simple( 'TEN-' . $i );
			$this->feature( $p->get_id(), 'ten' . $i );
		}
		\Performant\QuickOrder\Access::can_use();
		$nonce  = wp_create_nonce( 'wp_rest' );
		$before = $wpdb->num_queries;
		$data   = $this->search( 'TEN-', $nonce )->get_data();
		$this->assertSame( 1, $wpdb->num_queries - $before );
		$this->assertCount( 10, $data );
		$this->assertNotSame( '', $data[9]['image'] );
	}
}
