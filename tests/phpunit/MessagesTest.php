<?php
/**
 * Messages: the text a buyer reads for each line error code (SPEC F6).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Tests;

use Performant\QuickOrder\Messages;
use WP_UnitTestCase;

/**
 * Covers Messages::text().
 */
class MessagesTest extends WP_UnitTestCase {

	/**
	 * Each code's text, with the line prefix.
	 *
	 * @dataProvider codes
	 *
	 * @param string $code Error code.
	 * @param string $text Expected text after the prefix.
	 */
	public function test_code_text_with_line_prefix( string $code, string $text ) {
		$this->assertSame( 'Line 3 (AB-1): ' . $text, Messages::text( $code, 3, 'AB-1' ) );
	}

	/**
	 * Codes and their texts.
	 *
	 * @return array<string, array{0: string, 1: string}>
	 */
	public function codes(): array {
		return array(
			'not_found'           => array( 'not_found', 'SKU not found' ),
			'bad_quantity'        => array( 'bad_quantity', 'Quantity must be a whole number of 1 or more' ),
			'variable_parent'     => array( 'variable_parent', 'This is a product with choices. Enter the SKU of the size or colour you want.' ),
			'not_orderable'       => array( 'not_orderable', 'This product cannot be ordered here' ),
			'needs_choice'        => array( 'needs_choice', 'This item still needs a choice of size or colour. Enter the SKU of the exact one you want.' ),
			'not_purchasable'     => array( 'not_purchasable', "This product can't be bought right now." ),
			'ambiguous'           => array( 'ambiguous', "More than one product has this SKU, so it can't be added. Please tell the shop." ),
			'no_longer_available' => array( 'no_longer_available', 'This product is no longer available' ),
			'unknown code'        => array( 'no_such_code', 'This line could not be added.' ),
			'refused, empty'      => array( 'refused', 'This line could not be added.' ),
		);
	}

	public function test_file_codes_have_no_line_prefix() {
		$this->assertSame( 'That file is not a CSV', Messages::text( 'csv_not_csv' ) );
		$this->assertSame( 'That file is too large', Messages::text( 'csv_too_large' ) );
		$this->assertSame( 'The file has no lines', Messages::text( 'csv_empty' ) );
		$this->assertSame( 'The file could not be read', Messages::text( 'csv_unreadable', 3, 'X' ) );

		$seen = array();
		add_filter(
			'perfqo_message',
			static function ( $text, $code, $line ) use ( &$seen ) {
				$seen = array( $code, $line );
				return $text;
			},
			10,
			3
		);
		Messages::text( 'csv_empty' );
		remove_all_filters( 'perfqo_message' );
		$this->assertSame( array( 'csv_empty', 0 ), $seen );
	}

	public function test_variation_hint_has_no_line_prefix_and_is_filterable() {
		$this->assertSame( 'Choices: A-1 (Blue), A-2 (Red)', Messages::text( 'variation_hint', 3, 'A', 'A-1 (Blue), A-2 (Red)' ) );

		$seen = array();
		add_filter(
			'perfqo_message',
			static function ( $text, $code, $line ) use ( &$seen ) {
				$seen = array( $code, $line );
				return $text;
			},
			10,
			3
		);
		Messages::text( 'variation_hint', 3, 'A', 'A-1' );
		remove_all_filters( 'perfqo_message' );
		$this->assertSame( array( 'variation_hint', 3 ), $seen );
	}

	public function test_too_many_names_the_limit_without_prefix() {
		$this->assertSame( 'Up to 100 lines at a time', Messages::text( 'too_many' ) );

		add_filter( 'perfqo_max_lines', static fn() => 20 );
		$this->assertSame( 'Up to 20 lines at a time', Messages::text( 'too_many', 4, 'X' ) );
		remove_all_filters( 'perfqo_max_lines' );
	}

	public function test_refused_passes_woocommerce_text_through() {
		$wc = 'You cannot add that amount to the cart &mdash; we have 4 in stock.';
		$this->assertSame( 'Line 2 (CD-2): ' . $wc, Messages::text( 'refused', 2, 'CD-2', $wc ) );
	}

	public function test_filter_receives_text_code_and_line() {
		$seen = array();
		add_filter(
			'perfqo_message',
			static function ( $text, $code, $line ) use ( &$seen ) {
				$seen = array( $text, $code, $line );
				return 'filtered';
			},
			10,
			3
		);

		$this->assertSame( 'filtered', Messages::text( 'not_found', 5, 'ZZ' ) );
		$this->assertSame( array( 'Line 5 (ZZ): SKU not found', 'not_found', 5 ), $seen );
		remove_all_filters( 'perfqo_message' );
	}

	/**
	 * Reorder's whole-request refusal has no line prefix.
	 */
	public function test_cannot_reorder_has_no_prefix() {
		$this->assertSame( 'You cannot order this again', Messages::text( 'cannot_reorder' ) );
	}
}
