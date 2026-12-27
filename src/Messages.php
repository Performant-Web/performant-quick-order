<?php
/**
 * The text a buyer reads for a line error code.
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder;

use Performant\QuickOrder\Lines\Parser;

/**
 * Error code → translated text (SPEC F6). Not escaped here: the Renderer escapes on output.
 */
final class Messages {

	/**
	 * The message for a code, prefixed with the line and SKU when it belongs to a line.
	 *
	 * @param string $code    Error code, e.g. not_found.
	 * @param int    $line    1-based line number; 0 for a message about the whole request.
	 * @param string $sku     The line's SKU.
	 * @param string $wc_text WooCommerce's refusal text, for the refused code.
	 * @return string
	 */
	public static function text( string $code, int $line = 0, string $sku = '', string $wc_text = '' ): string {
		if ( 'expired' === $code ) {
			$text = __( 'This form has expired. Press Add all to cart again.', 'performant-quick-order' );
		} elseif ( 'cannot_reorder' === $code ) {
			$text = __( 'You cannot order this again', 'performant-quick-order' );
		} elseif ( 'too_many' === $code ) {
			/* translators: %d: the most lines one submit can hold. */
			$text = sprintf( __( 'Up to %d lines at a time', 'performant-quick-order' ), Parser::max_lines() );
		} elseif ( 'variation_hint' === $code ) {
			// $wc_text carries the already joined "SKU (attributes)" entries; no line prefix, it sits under the line's message.
			/* translators: %s: variation SKUs with their attribute values, e.g. "AB-1-BL (Blue, Large), AB-1-RD (Red, Large)". */
			$text = sprintf( __( 'Choices: %s', 'performant-quick-order' ), $wc_text );
		} elseif ( str_starts_with( $code, 'csv_' ) ) {
			$text = self::file_text( $code );
		} else {
			$text = self::reason( $code, $wc_text );
			if ( $line > 0 ) {
				/* translators: 1: line number, 2: the line's SKU, 3: the reason the line was refused. */
				$text = sprintf( __( 'Line %1$d (%2$s): %3$s', 'performant-quick-order' ), $line, $sku, $text );
			}
		}

		return (string) apply_filters( 'perfqo_message', $text, $code, $line );
	}

	/**
	 * The whole-form text for an uploaded file's error (SPEC F11 box 5).
	 *
	 * @param string $code csv_not_csv, csv_too_large, csv_empty or anything else (unreadable).
	 * @return string
	 */
	private static function file_text( string $code ): string {
		switch ( $code ) {
			case 'csv_not_csv':
				return __( 'That file is not a CSV', 'performant-quick-order' );
			case 'csv_too_large':
				return __( 'That file is too large', 'performant-quick-order' );
			case 'csv_empty':
				return __( 'The file has no lines', 'performant-quick-order' );
		}
		return __( 'The file could not be read', 'performant-quick-order' );
	}

	/**
	 * The reason for a line code. An unknown code or empty WooCommerce text still gives a
	 * visible reason, so a line never shows an empty result (Must never 1).
	 *
	 * @param string $code    Error code.
	 * @param string $wc_text WooCommerce's refusal text.
	 * @return string
	 */
	private static function reason( string $code, string $wc_text ): string {
		switch ( $code ) {
			case 'not_found':
				return __( 'SKU not found', 'performant-quick-order' );
			case 'bad_quantity':
				return __( 'Quantity must be a whole number of 1 or more', 'performant-quick-order' );
			case 'variable_parent':
				return __( 'This is a product with choices. Enter the SKU of the size or colour you want.', 'performant-quick-order' );
			case 'not_orderable':
				return __( 'This product cannot be ordered here', 'performant-quick-order' );
			case 'needs_choice':
				return __( 'This item still needs a choice of size or colour. Enter the SKU of the exact one you want.', 'performant-quick-order' );
			case 'not_purchasable':
				return __( "This product can't be bought right now.", 'performant-quick-order' );
			case 'no_longer_available':
				return __( 'This product is no longer available', 'performant-quick-order' );
			case 'ambiguous':
				return __( "More than one product has this SKU, so it can't be added. Please tell the shop.", 'performant-quick-order' );
		}

		return '' !== trim( $wc_text ) ? $wc_text : __( 'This line could not be added.', 'performant-quick-order' );
	}
}
