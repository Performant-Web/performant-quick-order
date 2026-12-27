<?php
/**
 * Lines\CsvReader: an uploaded CSV read in memory (SPEC F11).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Tests;

use Performant\QuickOrder\Lines\CsvReader;
use WP_UnitTestCase;

/**
 * Covers CsvReader::read() and max_bytes().
 */
class CsvReaderTest extends WP_UnitTestCase {

	/**
	 * Reader that trusts the files the tests write.
	 *
	 * @return CsvReader
	 */
	private function reader(): CsvReader {
		return new class() extends CsvReader {
			protected function is_upload( string $path ): bool {
				return file_exists( $path );
			}
		};
	}

	/**
	 * Write a temp file and read it as an upload.
	 *
	 * @param string $content File bytes.
	 * @param string $name    Client file name.
	 * @return array{pairs: array, error: ?string}
	 */
	private function read( string $content, string $name = 'orders.csv' ): array {
		$path = get_temp_dir() . 'perfqo-' . wp_generate_password( 8, false ) . '.csv';
		file_put_contents( $path, $content ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$result = $this->reader()->read(
			array(
				'name'     => $name,
				'tmp_name' => $path,
				'size'     => strlen( $content ),
				'error'    => UPLOAD_ERR_OK,
			)
		);
		unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		return $result;
	}

	public function test_separators_and_missing_quantity() {
		$want = array( array( 'AB-1', '3' ), array( 'CD-2', '' ) );
		$this->assertSame( $want, $this->read( "AB-1,3\nCD-2" )['pairs'] );
		$this->assertSame( $want, $this->read( "AB-1;3\nCD-2" )['pairs'] );
		$this->assertSame( $want, $this->read( "AB-1\t3\nCD-2" )['pairs'] );
	}

	public function test_bom_header_quotes_blank_lines_and_extra_columns() {
		$want = array( array( 'AB-1', '3' ) );
		$this->assertSame( $want, $this->read( "\xEF\xBB\xBFAB-1,3" )['pairs'] );
		$this->assertSame( $want, $this->read( "SKU,Quantity\nAB-1,3" )['pairs'] );
		$this->assertSame( $want, $this->read( "sku;quantity\nAB-1;3" )['pairs'] );
		$this->assertSame( $want, $this->read( '"AB-1","3"' )['pairs'] );
		$this->assertSame( $want, $this->read( "\r\n\r\nAB-1,3,extra\r\n\r\n" )['pairs'] );
		$this->assertSame( array( array( 'AB-1', 'sku' ) ), $this->read( 'AB-1,sku' )['pairs'] );
	}

	public function test_formula_cell_is_unchanged() {
		$this->assertSame( array( array( '=SUM(A1)', '' ) ), $this->read( '=SUM(A1)' )['pairs'] );
	}

	public function test_no_file_says_nothing() {
		$result = $this->reader()->read( array( 'error' => UPLOAD_ERR_NO_FILE ) );
		$this->assertSame( array(), $result['pairs'] );
		$this->assertNull( $result['error'] );
		$this->assertNull( $this->reader()->read( array() )['error'] );
	}

	public function test_file_level_errors() {
		$this->assertSame( 'csv_not_csv', $this->read( 'AB-1,3', 'orders.xlsx' )['error'] );
		$this->assertSame( 'csv_not_csv', $this->read( "AB-1,3\0" )['error'] );
		$this->assertSame( 'csv_not_csv', $this->read( "AB-\xFF,3" )['error'] );
		$this->assertSame( 'csv_empty', $this->read( "SKU,Quantity\n" )['error'] );
		$this->assertSame( 'csv_empty', $this->read( "\n \n\n" )['error'] );
		$this->assertSame( 'csv_too_large', $this->read( str_repeat( 'a', 102401 ) )['error'] );
		$this->assertNull( $this->read( str_repeat( 'a', 102400 ) )['error'] );
	}

	public function test_upload_error_codes() {
		$ini = $this->reader()->read( array( 'error' => UPLOAD_ERR_INI_SIZE ) );
		$this->assertSame( 'csv_too_large', $ini['error'] );
		$part = $this->reader()->read( array( 'error' => UPLOAD_ERR_PARTIAL ) );
		$this->assertSame( 'csv_unreadable', $part['error'] );

		$path = get_temp_dir() . 'perfqo-not-uploaded.csv';
		file_put_contents( $path, 'AB-1' ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$real = ( new CsvReader() )->read(
			array(
				'name'     => 'a.csv',
				'tmp_name' => $path,
				'size'     => 4,
				'error'    => UPLOAD_ERR_OK,
			)
		);
		unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		$this->assertSame( 'csv_unreadable', $real['error'] );
	}

	public function test_max_bytes_is_clamped() {
		$this->assertSame( 102400, CsvReader::max_bytes() );
		add_filter( 'perfqo_csv_max_bytes', static fn() => 5 * 1024 * 1024 );
		$this->assertSame( 1048576, CsvReader::max_bytes() );
		remove_all_filters( 'perfqo_csv_max_bytes' );
	}

	public function test_read_runs_no_queries_and_writes_nothing() {
		global $wpdb;
		$uploads = wp_get_upload_dir()['basedir'];
		$before  = is_dir( $uploads ) ? scandir( $uploads ) : array();
		$queries = $wpdb->num_queries;
		$options = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options}" ); // phpcs:ignore WordPress.DB
		$meta    = $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta}" ); // phpcs:ignore WordPress.DB
		$after_q = $wpdb->num_queries;

		$this->read( "AB-1,3\nCD-2" );

		$this->assertSame( $after_q, $wpdb->num_queries );
		$this->assertGreaterThan( $queries, $after_q );
		$this->assertSame( $options, $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->options}" ) ); // phpcs:ignore WordPress.DB
		$this->assertSame( $meta, $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->postmeta}" ) ); // phpcs:ignore WordPress.DB
		$this->assertSame( $before, is_dir( $uploads ) ? scandir( $uploads ) : array() );
	}
}
