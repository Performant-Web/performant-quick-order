<?php
/**
 * Reads an uploaded "SKU, quantity" CSV in memory (SPEC F11).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Lines;

/**
 * Pure reader: no hook but one filter, no output, no cart, no database. The file is never
 * saved or moved (Must never 4); PHP discards the temporary file at the end of the request.
 */
class CsvReader {

	public const DEFAULT_MAX_BYTES = 102400;
	public const HARD_MAX_BYTES    = 1048576;

	/**
	 * The size limit: perfqo_csv_max_bytes, clamped to 1…1048576.
	 *
	 * @return int
	 */
	public static function max_bytes(): int {
		$max = (int) apply_filters( 'perfqo_csv_max_bytes', self::DEFAULT_MAX_BYTES );
		return max( 1, min( self::HARD_MAX_BYTES, $max ) );
	}

	/**
	 * Read one $_FILES entry.
	 *
	 * @param array<string, mixed> $file A $_FILES entry (name, tmp_name, size, error).
	 * @return array{pairs: list<array{0: string, 1: string}>, error: ?string}
	 */
	public function read( array $file ): array {
		$code = $file['error'] ?? UPLOAD_ERR_NO_FILE;
		if ( UPLOAD_ERR_NO_FILE === $code ) {
			return $this->result( array(), null );
		}

		$error = $this->file_error( $file );
		if ( null !== $error ) {
			return $this->result( array(), $error );
		}

		$error = null;
		$text  = $this->load( (string) $file['tmp_name'], $error );
		if ( null !== $error ) {
			return $this->result( array(), $error );
		}
		if ( str_contains( $text, "\0" ) || ! mb_check_encoding( $text, 'UTF-8' ) ) {
			return $this->result( array(), 'csv_not_csv' );
		}
		$pairs = $this->pairs( $text );
		return $this->result( $pairs, array() === $pairs ? 'csv_empty' : null );
	}

	/**
	 * Whether PHP received this file in an upload. The one call, so tests can replace it.
	 *
	 * @param string $path Temporary path.
	 * @return bool
	 */
	protected function is_upload( string $path ): bool {
		return is_uploaded_file( $path );
	}

	/**
	 * The error that can be told before the file is opened, or null.
	 *
	 * @param array<string, mixed> $file The entry.
	 * @return string|null
	 */
	private function file_error( array $file ): ?string {
		$code = $file['error'] ?? UPLOAD_ERR_NO_FILE;
		if ( UPLOAD_ERR_INI_SIZE === $code || UPLOAD_ERR_FORM_SIZE === $code ) {
			return 'csv_too_large';
		}
		$tmp = $file['tmp_name'] ?? '';
		if ( UPLOAD_ERR_OK !== $code || ! is_string( $tmp ) || '' === $tmp || ! $this->is_upload( $tmp ) ) {
			return 'csv_unreadable';
		}
		$name = is_string( $file['name'] ?? null ) ? $file['name'] : '';
		if ( 'csv' !== strtolower( pathinfo( $name, PATHINFO_EXTENSION ) ) ) {
			return 'csv_not_csv';
		}
		if ( (int) ( $file['size'] ?? 0 ) > self::max_bytes() ) {
			return 'csv_too_large';
		}
		return null;
	}

	/**
	 * The file's text without a UTF-8 byte order mark; $error is set when it cannot be used.
	 *
	 * @param string      $path  Temporary path.
	 * @param string|null $error Error code, set by reference.
	 * @return string
	 */
	private function load( string $path, ?string &$error ): string {
		$max   = self::max_bytes();
		$bytes = file_get_contents( $path, false, null, 0, max( 0, $max + 1 ) ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local temp file, bounded read.
		if ( false === $bytes ) {
			$error = 'csv_unreadable';
			return '';
		}
		if ( strlen( $bytes ) > $max ) {
			$error = 'csv_too_large';
			return '';
		}
		return str_starts_with( $bytes, "\xEF\xBB\xBF" ) ? substr( $bytes, 3 ) : $bytes;
	}

	/**
	 * Pairs from the text: the separator is chosen once, a sku/quantity header is skipped.
	 *
	 * @param string $text UTF-8 text.
	 * @return list<array{0: string, 1: string}>
	 */
	private function pairs( string $text ): array {
		$lines = preg_split( '/\r\n|\n|\r/', $text );
		$lines = array_values( array_filter( false === $lines ? array() : $lines, static fn( $l ) => '' !== trim( $l ) ) );
		if ( array() === $lines ) {
			return array();
		}

		$sep   = $this->separator( $lines[0] );
		$pairs = array();
		foreach ( $lines as $i => $line ) {
			$cells = str_getcsv( $line, $sep, '"', '' );
			$sku   = (string) ( $cells[0] ?? '' );
			$qty   = (string) ( $cells[1] ?? '' );
			if ( 0 === $i && 'sku' === strtolower( trim( $sku ) ) && 'quantity' === strtolower( trim( $qty ) ) ) {
				continue;
			}
			$pairs[] = array( $sku, $qty );
		}
		return $pairs;
	}

	/**
	 * The first of comma, semicolon or tab found in the first line; comma when none.
	 *
	 * @param string $line First non-blank line.
	 * @return string
	 */
	private function separator( string $line ): string {
		foreach ( array( ',', ';', "\t" ) as $sep ) {
			if ( str_contains( $line, $sep ) ) {
				return $sep;
			}
		}
		return ',';
	}

	/**
	 * Result shape.
	 *
	 * @param list<array{0: string, 1: string}> $pairs Pairs.
	 * @param string|null                       $error Error code.
	 * @return array{pairs: list<array{0: string, 1: string}>, error: ?string}
	 */
	private function result( array $pairs, ?string $error ): array {
		return array(
			'pairs' => $pairs,
			'error' => $error,
		);
	}
}
