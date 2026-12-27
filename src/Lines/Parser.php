<?php
/**
 * Turns the form's rows and paste box into numbered lines.
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Lines;

/**
 * Pure parsing (SPEC F4): no hook, no output, no cart. Each line carries its own error,
 * so one bad line never blocks the others (Must never 2).
 */
final class Parser {

	public const DEFAULT_MAX_LINES = 100;
	public const HARD_MAX_LINES    = 500;

	/**
	 * Parse the posted rows and the paste box.
	 *
	 * @param array<int|string, mixed>          $skus       Posted perfqo_sku[] values.
	 * @param array<int|string, mixed>          $qtys       Posted perfqo_qty[] values, same index as $skus.
	 * @param string                            $paste      The paste box.
	 * @param list<array{0: string, 1: string}> $file_pairs Pairs from Lines\CsvReader, numbered after the paste box.
	 * @return array{lines: list<array{line: int, sku: string, qty: int, raw_qty: string, error: ?string}>, error: ?string}
	 */
	public static function parse( array $skus, array $qtys, string $paste, array $file_pairs = array() ): array {
		$pairs = array_merge( self::row_pairs( $skus, $qtys ), self::paste_pairs( $paste ), self::file_pairs( $file_pairs ) );

		// Must never 9: past the limit nothing is returned, so nothing can be added.
		if ( count( $pairs ) > self::max_lines() ) {
			return array(
				'lines' => array(),
				'error' => 'too_many',
			);
		}

		$lines = array();
		foreach ( $pairs as $index => $pair ) {
			$lines[] = self::line( $index + 1, $pair[0], $pair[1] );
		}

		return array(
			'lines' => $lines,
			'error' => null,
		);
	}

	/**
	 * The line limit: perfqo_max_lines, clamped to 1…500.
	 *
	 * @return int
	 */
	public static function max_lines(): int {
		$max = (int) apply_filters( 'perfqo_max_lines', self::DEFAULT_MAX_LINES );
		return max( 1, min( self::HARD_MAX_LINES, $max ) );
	}

	/**
	 * Rows with a SKU, in index order, as [sku, raw quantity]. Empty rows take no number.
	 *
	 * @param array<int|string, mixed> $skus Posted SKUs.
	 * @param array<int|string, mixed> $qtys Posted quantities.
	 * @return list<array{0: string, 1: string}>
	 */
	private static function row_pairs( array $skus, array $qtys ): array {
		$pairs = array();
		foreach ( $skus as $index => $sku ) {
			$sku = self::clean( $sku );
			if ( '' === $sku ) {
				continue;
			}
			$pairs[] = array( $sku, self::clean( $qtys[ $index ] ?? '' ) );
		}
		return $pairs;
	}

	/**
	 * CSV pairs, sanitised and trimmed like the rest; a pair with no SKU takes no number.
	 *
	 * @param list<array{0: string, 1: string}> $file_pairs Raw pairs from the CSV reader.
	 * @return list<array{0: string, 1: string}>
	 */
	private static function file_pairs( array $file_pairs ): array {
		$pairs = array();
		foreach ( $file_pairs as $pair ) {
			$sku = self::clean( $pair[0] );
			if ( '' === $sku ) {
				continue;
			}
			$pairs[] = array( $sku, self::clean( $pair[1] ) );
		}
		return $pairs;
	}

	/**
	 * Non-blank pasted lines as [sku, raw quantity]. The first run of commas, tabs or spaces splits.
	 *
	 * @param string $paste The paste box.
	 * @return list<array{0: string, 1: string}>
	 */
	private static function paste_pairs( string $paste ): array {
		$pairs = array();
		$texts = preg_split( '/\r\n|\n|\r/', $paste );
		foreach ( false === $texts ? array() : $texts as $text ) {
			$text = trim( $text, " \t," );
			if ( '' === $text ) {
				continue;
			}
			$parts = preg_split( '/[,\t ]+/', $text, 2 );
			if ( false === $parts ) {
				$parts = array( $text );
			}
			$pairs[] = array( self::clean( $parts[0] ), self::clean( $parts[1] ?? '' ) );
		}
		return $pairs;
	}

	/**
	 * One numbered line; a bad quantity sets the error and qty 0.
	 *
	 * @param int    $number  1-based line number across the request.
	 * @param string $sku     The SKU, as typed.
	 * @param string $raw_qty The quantity, as typed ('' means 1).
	 * @return array{line: int, sku: string, qty: int, raw_qty: string, error: ?string}
	 */
	private static function line( int $number, string $sku, string $raw_qty ): array {
		$qty = self::quantity( $raw_qty );
		return array(
			'line'    => $number,
			'sku'     => $sku,
			'qty'     => $qty ?? 0,
			'raw_qty' => $raw_qty,
			'error'   => null === $qty ? 'bad_quantity' : null,
		);
	}

	/**
	 * A whole number of 1 or more, or null. Only digits: "+3" is refused, as nothing is guessed.
	 *
	 * @param string $raw Typed quantity.
	 * @return int|null
	 */
	private static function quantity( string $raw ): ?int {
		if ( '' === $raw ) {
			return 1;
		}
		if ( ! ctype_digit( $raw ) ) {
			return null;
		}
		// FILTER_VALIDATE_INT refuses "03"; a leading zero in a quantity is still a whole number.
		$qty = filter_var( ltrim( $raw, '0' ), FILTER_VALIDATE_INT, array( 'options' => array( 'min_range' => 1 ) ) );
		return false === $qty ? null : $qty;
	}

	/**
	 * Sanitize then trim a posted value (SPEC §13); anything not a string or number is empty.
	 *
	 * @param mixed $value Posted value.
	 * @return string
	 */
	private static function clean( mixed $value ): string {
		if ( ! is_string( $value ) && ! is_int( $value ) ) {
			return '';
		}
		return trim( sanitize_text_field( (string) $value ) );
	}
}
