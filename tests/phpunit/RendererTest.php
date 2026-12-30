<?php
/**
 * Form\Renderer: the [perfqo_form] markup and line results (SPEC F1, F6, §10).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Tests;

use Performant\QuickOrder\Access;
use Performant\QuickOrder\Form\Renderer;
use Performant\QuickOrder\Lines\Parser;
use WP_UnitTestCase;

/**
 * Covers Renderer::render() and the shortcode.
 */
class RendererTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		delete_option( 'perfqo_logged_in_only' );
		wp_set_current_user( 0 );
	}

	/**
	 * The HTML as a DOM for XPath queries.
	 *
	 * @param string $html Markup.
	 * @return \DOMXPath
	 */
	private function xpath( string $html ): \DOMXPath {
		$dom = new \DOMDocument();
		libxml_use_internal_errors( true );
		$dom->loadHTML( '<?xml encoding="utf-8"?><html><body>' . $html . '</body></html>' );
		libxml_clear_errors();
		// A browser keeps <template> content out of the document (and the form); libxml does not.
		foreach ( iterator_to_array( $dom->getElementsByTagName( 'template' ) ) as $template ) {
			$template->parentNode->removeChild( $template ); // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- DOM API.
		}
		return new \DOMXPath( $dom );
	}

	/**
	 * Assert every input/textarea has a <label for> pointing at it.
	 *
	 * @param \DOMXPath $xp DOM.
	 */
	private function assert_all_labelled( \DOMXPath $xp ): void {
		foreach ( $xp->query( '//form//input[@type!="hidden"] | //form//textarea' ) as $field ) {
			$id = $field->getAttribute( 'id' );
			$this->assertNotSame( '', $id );
			$this->assertSame( 1, $xp->query( '//label[@for="' . $id . '"]' )->length, "Field $id has a label" );
		}
	}

	public function test_shortcode_renders_five_rows_paste_box_button_and_nonce() {
		$xp = $this->xpath( do_shortcode( '[perfqo_form]' ) );

		$this->assertSame( 1, $xp->query( '//form[@method="post"][contains(@class,"perfqo-form")]' )->length );
		$this->assertSame( 5, $xp->query( '//input[@type="text"][@name="perfqo_sku[]"]' )->length );
		$qty = $xp->query( '//input[@type="number"][@name="perfqo_qty[]"][@min="1"][@step="1"]' );
		$this->assertSame( 5, $qty->length );
		foreach ( $qty as $field ) {
			$this->assertSame( '1', $field->getAttribute( 'value' ) );
		}
		$this->assertSame( 1, $xp->query( '//textarea[@name="perfqo_paste"]' )->length );
		$this->assertStringContainsString( 'One line each: SKU, quantity', $xp->document->saveHTML() );
		$button = $xp->query( '//button[@type="submit"][@name="perfqo_add"][@value="1"]' );
		$this->assertSame( 1, $button->length );
		$this->assertSame( 'Add all to cart', trim( $button->item( 0 )->textContent ) );
		$this->assertSame( 1, $xp->query( '//input[@type="hidden"][@name="perfqo_nonce"]' )->length );
		$this->assert_all_labelled( $xp );
		$this->assertSame( 0, $xp->query( '//*[@role="alert"] | //*[contains(@class,"perfqo-summary")]' )->length );
	}

	/**
	 * Suggestions are drawn by the script as a listbox (SPEC F3); the markup is a plain text field,
	 * and the form carries what the script reads.
	 */
	public function test_sku_fields_are_plain_text_without_a_datalist() {
		$xp = $this->xpath( do_shortcode( '[perfqo_form]' ) );

		$this->assertSame( 0, $xp->query( '//datalist | //input[@list] | //*[@role="combobox"]' )->length );
		$form = $xp->query( '//form' )->item( 0 );
		$this->assertStringContainsString( 'performant-quick-order/v1/sku', $form->getAttribute( 'data-perfqo-rest' ) );
		$this->assertNotSame( '', $form->getAttribute( 'data-perfqo-nonce' ) );
		$this->assertStringContainsString( '%d', $form->getAttribute( 'data-perfqo-text-found' ) );
	}

	public function test_form_is_multipart_with_csv_field_after_the_paste_box() {
		$xp = $this->xpath( do_shortcode( '[perfqo_form]' ) );

		$form = $xp->query( '//form[contains(@class,"perfqo-form")]' );
		$this->assertSame( 'multipart/form-data', $form->item( 0 )->getAttribute( 'enctype' ) );

		$file = $xp->query( '//input[@type="file"][@name="perfqo_csv"][@accept=".csv,text/csv"]' );
		$this->assertSame( 1, $file->length );
		$this->assertSame( 1, $xp->query( '//input[@type="file"]' )->length );
		$this->assertSame( 'Upload a CSV', trim( $xp->query( '//label[@for="' . $file->item( 0 )->getAttribute( 'id' ) . '"]' )->item( 0 )->textContent ) );

		$this->assertSame(
			1,
			$xp->query( '//p[contains(@class,"perfqo-paste")]/following-sibling::*[1][contains(@class,"perfqo-csv")]' )->length,
			'The file field sits right after the paste box'
		);
		$this->assert_all_labelled( $xp );
	}

	public function test_no_file_field_when_host_file_uploads_are_off_and_the_rest_still_works() {
		// PHP drops the file before WordPress runs when file_uploads is off, so the field would promise
		// what cannot happen (SPEC §11). file_uploads is a system setting, so the test overrides the check.
		$uploads_off = new class() extends Renderer {
			protected static function file_uploads_on(): bool {
				return false;
			}
		};

		$xp = $this->xpath( $uploads_off::render() );

		$this->assertSame( 0, $xp->query( '//input[@type="file"] | //*[contains(@class,"perfqo-csv")]' )->length );
		$this->assertSame( 5, $xp->query( '//input[@name="perfqo_sku[]"]' )->length );
		$this->assertSame( 1, $xp->query( '//textarea[@name="perfqo_paste"]' )->length );
		$this->assertSame( 1, $xp->query( '//button[@name="perfqo_add"]' )->length );
		$this->assertSame( 0, $xp->query( '//*[@role="alert"]' )->length, 'Nothing is said about the host setting' );
		$this->assert_all_labelled( $xp );
	}

	/**
	 * F1: "Add a row" is printed hidden, for suggest.js to show, with the line limit and one empty
	 * row to copy. The row's number is {n}; its labels are translated here.
	 */
	public function test_add_a_row_button_is_hidden_with_an_empty_row_template() {
		$html = do_shortcode( '[perfqo_form]' );
		$xp   = $this->xpath( $html );

		$button = $xp->query( '//table[contains(@class,"perfqo-rows")]/following-sibling::*[1][self::button][@type="button"][@hidden][contains(@class,"button")]' );
		$this->assertSame( 1, $button->length, 'The button sits right after the rows, hidden' );
		$this->assertSame( 'Add a row', trim( $button->item( 0 )->textContent ) );
		$this->assertSame( (string) Parser::max_lines(), $button->item( 0 )->getAttribute( 'data-perfqo-max-rows' ) );

		$this->assertSame( 1, preg_match( '#<template class="perfqo-row-template">(.*?)</template>#s', $html, $m ) );
		$this->assertSame( 1, substr_count( $m[1], '<tr' ) );
		$this->assertMatchesRegularExpression( '#id="perfqo-\d+-sku-\{n\}"#', $m[1] );
		$this->assertStringContainsString( '>SKU, line {n}</label>', $m[1] );
		$this->assertStringContainsString( '>Quantity, line {n}</label>', $m[1] );
		$this->assertStringContainsString( 'name="perfqo_qty[]" value="1"', $m[1] );
		$this->assertStringContainsString( 'name="perfqo_sku[]" value=""', $m[1] );
	}

	public function test_add_a_row_follows_the_line_limit_filter() {
		$limit = static fn() => 12;

		add_filter( 'perfqo_max_lines', $limit );
		$xp = $this->xpath( do_shortcode( '[perfqo_form]' ) );
		remove_filter( 'perfqo_max_lines', $limit );

		$this->assertSame( '12', $xp->query( '//button[contains(@class,"perfqo-add-row")]' )->item( 0 )->getAttribute( 'data-perfqo-max-rows' ) );
	}

	public function test_login_message_has_no_csv_field() {
		update_option( Access::OPTION, 'yes' );
		$html = do_shortcode( '[perfqo_form]' );
		delete_option( Access::OPTION );

		$this->assertStringContainsString( 'perfqo-login', $html );
		$this->assertStringNotContainsString( 'type="file"', $html );
		$this->assertStringNotContainsString( 'Add a row', $html );
		$this->assertStringNotContainsString( '<template', $html );
		$this->assertStringNotContainsString( 'enctype', $html );
	}

	public function test_failed_line_with_a_hint_prints_it_under_its_error() {
		if ( ! function_exists( 'wc_get_cart_url' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		$line = array(
			'line'    => 1,
			'sku'     => 'P-1',
			'raw_qty' => '1',
			'text'    => 'Line 1 (P-1): choices',
			'hint'    => 'Choices: P-1-A (Blue)',
		);
		$html = Renderer::render(
			array(
				'added'  => 0,
				'failed' => array( $line ),
				'notice' => null,
			)
		);
		$xp   = $this->xpath( $html );
		$hint = $xp->query( '//p[contains(@class,"perfqo-variation-hint")]' );
		$this->assertSame( 1, $hint->length );
		$this->assertSame( 'Choices: P-1-A (Blue)', $hint->item( 0 )->textContent );
		$this->assertStringContainsString( 'perfqo-error', $hint->item( 0 )->previousSibling->getAttribute( 'class' ) );
		$ids = explode( ' ', $xp->query( '//input[@name="perfqo_sku[]"]' )->item( 0 )->getAttribute( 'aria-describedby' ) );
		$this->assertCount( 2, $ids );
		$this->assertSame( $hint->item( 0 )->getAttribute( 'id' ), $ids[1] );

		$line['hint'] = '';
		$plain        = $this->xpath(
			Renderer::render(
				array(
					'added'  => 0,
					'failed' => array( $line ),
					'notice' => null,
				)
			)
		);
		$this->assertSame( 0, $plain->query( '//p[contains(@class,"perfqo-variation-hint")]' )->length );
		$this->assertCount( 1, explode( ' ', $plain->query( '//input[@name="perfqo_sku[]"]' )->item( 0 )->getAttribute( 'aria-describedby' ) ) );
	}

	public function test_result_with_failed_lines_reopens_them_with_messages() {
		if ( ! function_exists( 'wc_get_cart_url' ) ) {
			$this->markTestSkipped( 'WooCommerce is not active.' );
		}
		$html = Renderer::render(
			array(
				'added'  => 3,
				'failed' => array(
					array(
						'line'    => 2,
						'sku'     => 'NOPE-1',
						'raw_qty' => '4',
						'text'    => 'Line 2 (NOPE-1): SKU not found',
						'hint'    => '',
					),
					array(
						'line'    => 4,
						'sku'     => 'AB-<2>',
						'raw_qty' => 'abc',
						'text'    => 'Line 4 (AB-<2>): Quantity must be a whole number of 1 or more',
						'hint'    => '',
					),
				),
				'notice' => null,
			)
		);
		$xp   = $this->xpath( $html );

		$summary = $xp->query( '//div[contains(@class,"perfqo-summary")][@role="status"]' );
		$this->assertSame( 1, $summary->length );
		$this->assertStringContainsString( '3 lines added', $summary->item( 0 )->textContent );
		$this->assertSame( 1, $xp->query( '//div[contains(@class,"perfqo-summary")]//a[@href="' . wc_get_cart_url() . '"]' )->length );

		$skus = $xp->query( '//input[@name="perfqo_sku[]"]' );
		$qtys = $xp->query( '//input[@name="perfqo_qty[]"]' );
		$this->assertSame( 5, $skus->length );
		$this->assertSame( 'NOPE-1', $skus->item( 0 )->getAttribute( 'value' ) );
		$this->assertSame( '4', $qtys->item( 0 )->getAttribute( 'value' ) );
		$this->assertSame( 'AB-<2>', $skus->item( 1 )->getAttribute( 'value' ) );
		$this->assertSame( 'abc', $qtys->item( 1 )->getAttribute( 'value' ) );
		$this->assertSame( '', $skus->item( 2 )->getAttribute( 'value' ) );
		$this->assertSame( '1', $qtys->item( 2 )->getAttribute( 'value' ) );
		$this->assertStringNotContainsString( 'AB-<2>', $html, 'Output is escaped' );

		foreach ( array( 0, 1 ) as $i ) {
			$described = $skus->item( $i )->getAttribute( 'aria-describedby' );
			$this->assertNotSame( '', $described );
			$this->assertStringContainsString( 'Line ' . ( 2 * $i + 2 ), $xp->query( '//*[@id="' . $described . '"]' )->item( 0 )->textContent );
		}

		$alert = $xp->query( '//*[@role="alert"]//li' );
		$this->assertSame( 2, $alert->length );
		$this->assertSame( 'Line 2 (NOPE-1): SKU not found', $alert->item( 0 )->textContent );
		$this->assertSame( '', $xp->query( '//textarea[@name="perfqo_paste"]' )->item( 0 )->textContent );
		$this->assert_all_labelled( $xp );
	}

	public function test_all_added_empties_the_form() {
		$xp = $this->xpath(
			Renderer::render(
				array(
					'added'  => 1,
					'failed' => array(),
					'notice' => null,
				)
			)
		);

		$this->assertStringContainsString( '1 line added', $xp->query( '//div[contains(@class,"perfqo-summary")]' )->item( 0 )->textContent );
		$this->assertSame( 0, $xp->query( '//*[@role="alert"]' )->length );
		$skus = $xp->query( '//input[@name="perfqo_sku[]"]' );
		$this->assertSame( 5, $skus->length );
		foreach ( $skus as $field ) {
			$this->assertSame( '', $field->getAttribute( 'value' ) );
		}
	}

	public function test_notice_is_an_alert_and_no_cart_link_when_nothing_added() {
		$xp = $this->xpath(
			Renderer::render(
				array(
					'added'  => 0,
					'failed' => array(),
					'notice' => 'Up to 100 lines at a time',
				)
			)
		);

		$alert = $xp->query( '//*[@role="alert"]' );
		$this->assertSame( 1, $alert->length );
		$this->assertSame( 'Up to 100 lines at a time', trim( $alert->item( 0 )->textContent ) );
		$this->assertSame( 0, $xp->query( '//div[contains(@class,"perfqo-summary")]//a' )->length );
	}

	public function test_expired_form_keeps_rows_without_line_messages() {
		$xp = $this->xpath(
			Renderer::render(
				array(
					'added'  => 0,
					'failed' => array(
						array(
							'line'    => 1,
							'sku'     => 'KEEP-1',
							'raw_qty' => '2',
							'text'    => '',
							'hint'    => '',
						),
					),
					'notice' => 'This form has expired. Press Add all to cart again.',
				)
			)
		);

		$this->assertSame( 1, $xp->query( '//*[@role="alert"]' )->length );
		$this->assertSame( 'KEEP-1', $xp->query( '//input[@name="perfqo_sku[]"]' )->item( 0 )->getAttribute( 'value' ) );
		$this->assertSame( '2', $xp->query( '//input[@name="perfqo_qty[]"]' )->item( 0 )->getAttribute( 'value' ) );
		$this->assertSame( 0, $xp->query( '//*[@aria-invalid]' )->length );
	}

	public function test_shortcode_costs_at_most_one_query_with_cold_option() {
		global $wpdb;
		wp_cache_delete( 'perfqo_logged_in_only', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_load_alloptions();
		get_option( 'permalink_structure' ); // Autoloaded on a real site; the REST URL reads it.

		$before = $wpdb->num_queries;
		do_shortcode( '[perfqo_form]' );
		$this->assertLessThanOrEqual( 1, $wpdb->num_queries - $before );
	}
}
