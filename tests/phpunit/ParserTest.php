<?php
/**
 * Lines\Parser: rows and pasted "SKU, quantity" lines (SPEC F4, Must never 2 and 9).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Tests;

use Performant\QuickOrder\Lines\Parser;
use WP_UnitTestCase;

/**
 * Covers Parser::parse().
 */
class ParserTest extends WP_UnitTestCase {

	/**
	 * The SKU, quantity and error of each line, keyed by line number.
	 *
	 * @param array<string, mixed> $result Parser output.
	 * @return array<int, array{0: string, 1: int, 2: ?string}>
	 */
	private function summary( array $result ): array {
		$out = array();
		foreach ( $result['lines'] as $line ) {
			$out[ $line['line'] ] = array( $line['sku'], $line['qty'], $line['error'] );
		}
		return $out;
	}

	public function test_comma_space_tab_and_no_quantity() {
		$result = Parser::parse( array(), array(), "AB-1, 3\nCD-2 5\nEF-3\nGH-4\t7" );

		$this->assertNull( $result['error'] );
		$this->assertSame(
			array(
				1 => array( 'AB-1', 3, null ),
				2 => array( 'CD-2', 5, null ),
				3 => array( 'EF-3', 1, null ),
				4 => array( 'GH-4', 7, null ),
			),
			$this->summary( $result )
		);
	}

	public function test_blank_lines_skipped_and_spaces_trimmed() {
		$result = Parser::parse( array(), array(), "\r\n   \n  AB-1 ,  2  \r\rCD-2\n" );

		$this->assertSame(
			array(
				1 => array( 'AB-1', 2, null ),
				2 => array( 'CD-2', 1, null ),
			),
			$this->summary( $result )
		);
	}

	/**
	 * Bad quantities.
	 *
	 * @dataProvider bad_quantities
	 *
	 * @param string $qty Typed quantity.
	 */
	public function test_bad_quantity_refuses_only_its_line( string $qty ) {
		$result = Parser::parse( array(), array(), "OK-1 2\nBAD-1 {$qty}\nOK-2 3" );

		$this->assertSame(
			array(
				1 => array( 'OK-1', 2, null ),
				2 => array( 'BAD-1', 0, 'bad_quantity' ),
				3 => array( 'OK-2', 3, null ),
			),
			$this->summary( $result )
		);
		$this->assertSame( $qty, $result['lines'][1]['raw_qty'] );
	}

	/**
	 * Quantities that are not a whole number of 1 or more.
	 *
	 * @return array<string, array{0: string}>
	 */
	public function bad_quantities(): array {
		return array(
			'decimal'     => array( '2.5' ),
			'zero'        => array( '0' ),
			'negative'    => array( '-1' ),
			'text'        => array( 'abc' ),
			'plus sign'   => array( '+3' ),
			'overflow'    => array( '99999999999999999999999' ),
			'extra field' => array( '3, extra' ),
		);
	}

	public function test_leading_zero_sku_kept_as_pasted() {
		$result = Parser::parse( array(), array(), '012345, 2' );

		$this->assertSame( array( 1 => array( '012345', 2, null ) ), $this->summary( $result ) );
	}

	public function test_rows_first_then_paste_and_empty_row_skipped() {
		$result = Parser::parse( array( 'X-1', '', 'Y-2' ), array( '2', '9', '' ), 'Z-3 4' );

		$this->assertSame(
			array(
				1 => array( 'X-1', 2, null ),
				2 => array( 'Y-2', 1, null ),
				3 => array( 'Z-3', 4, null ),
			),
			$this->summary( $result )
		);
	}

	public function test_row_sku_is_sanitized_and_trimmed_and_may_hold_a_space() {
		$result = Parser::parse( array( '  AB 1<b>x</b>  ' ), array( ' 3 ' ), '' );

		$this->assertSame( array( 1 => array( 'AB 1x', 3, null ) ), $this->summary( $result ) );
	}

	public function test_row_bad_quantity_keeps_raw_value() {
		$result = Parser::parse( array( 'X-1' ), array( 'two' ), '' );

		$this->assertSame( 'bad_quantity', $result['lines'][0]['error'] );
		$this->assertSame( 'two', $result['lines'][0]['raw_qty'] );
		$this->assertSame( 0, $result['lines'][0]['qty'] );
	}

	public function test_101_lines_give_no_line_and_too_many() {
		$result = Parser::parse( array(), array(), $this->paste( 101 ) );

		$this->assertSame( array(), $result['lines'] );
		$this->assertSame( 'too_many', $result['error'] );
	}

	public function test_rows_count_towards_the_limit() {
		$result = Parser::parse( array( 'R-1' ), array( '1' ), $this->paste( 100 ) );

		$this->assertSame( array(), $result['lines'] );
		$this->assertSame( 'too_many', $result['error'] );
	}

	public function test_100_lines_are_all_returned() {
		$result = Parser::parse( array(), array(), "\n\n" . $this->paste( 100 ) . "\n\n" );

		$this->assertNull( $result['error'] );
		$this->assertCount( 100, $result['lines'] );
		$this->assertSame( 100, $result['lines'][99]['line'] );
	}

	public function test_limit_filter_is_clamped() {
		add_filter( 'perfqo_max_lines', static fn() => 1000 );
		$this->assertSame( 500, Parser::max_lines() );
		$this->assertCount( 500, Parser::parse( array(), array(), $this->paste( 500 ) )['lines'] );
		$this->assertSame( 'too_many', Parser::parse( array(), array(), $this->paste( 501 ) )['error'] );
		remove_all_filters( 'perfqo_max_lines' );

		add_filter( 'perfqo_max_lines', static fn() => 0 );
		$this->assertSame( 1, Parser::max_lines() );
		$this->assertSame( 'too_many', Parser::parse( array(), array(), $this->paste( 2 ) )['error'] );
		remove_all_filters( 'perfqo_max_lines' );

		$this->assertSame( 100, Parser::max_lines() );
	}

	public function test_file_pairs_follow_rows_and_paste() {
		$result = Parser::parse(
			array( 'A', 'B' ),
			array( '1', '2' ),
			'C, 3',
			array( array( 'D', '4' ), array( 'E', '' ) )
		);
		$this->assertSame( array( 1, 2, 3, 4, 5 ), array_keys( $this->summary( $result ) ) );
		$this->assertSame( array( 'A', 'B', 'C', 'D', 'E' ), array_column( $result['lines'], 'sku' ) );
	}

	public function test_file_pairs_count_toward_the_limit() {
		$skus   = array_map( static fn( $i ) => "R-{$i}", range( 1, 50 ) );
		$file   = array_map( static fn( $i ) => array( "F-{$i}", '1' ), range( 1, 21 ) );
		$result = Parser::parse( $skus, array(), self::paste_lines( 30 ), $file );
		$this->assertSame( 'too_many', $result['error'] );
		$this->assertSame( array(), $result['lines'] );
	}

	public function test_bad_file_quantity_does_not_stop_the_next_line() {
		$result = Parser::parse( array(), array(), '', array( array( 'A', '2.5' ), array( 'B', '2' ) ) );
		$this->assertSame( 'bad_quantity', $result['lines'][0]['error'] );
		$this->assertNull( $result['lines'][1]['error'] );
	}

	private static function paste_lines( int $count ): string {
		return implode( "\n", array_map( static fn( $i ) => "P-{$i}", range( 1, $count ) ) );
	}

	/**
	 * A paste of $count valid lines.
	 *
	 * @param int $count Lines.
	 * @return string
	 */
	private function paste( int $count ): string {
		return implode( "\n", array_map( static fn( $i ) => "SKU-{$i}, 1", range( 1, $count ) ) );
	}
}
