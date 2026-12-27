<?php
/**
 * The form's submit: Add all to cart.
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Form;

use Performant\QuickOrder\Access;
use Performant\QuickOrder\Cart\Adder;
use Performant\QuickOrder\Lines\CsvReader;
use Performant\QuickOrder\Lines\Parser;
use Performant\QuickOrder\Lines\Resolver;
use Performant\QuickOrder\Messages;
use Performant\QuickOrder\Rest\Variations;

/**
 * Checks access and the nonce, then runs each line through Parser, Resolver and Adder in order
 * (SPEC F2, F6). One bad line never blocks the others (Must never 2), and every line that is not
 * added is reported (Must never 1). The result lives only for this request (Must never 4).
 *
 * @phpstan-import-type Result from Renderer
 * @phpstan-import-type FailedLine from Renderer
 * @phpstan-type Line array{line: int, sku: string, qty: int, raw_qty: string, error: ?string}
 */
final class Handler {

	/**
	 * Most variations listed under a refused variable parent.
	 */
	private const HINT_MAX = 10;

	/**
	 * This request's result, or null when nothing was submitted.
	 *
	 * @var array|null
	 * @phpstan-var Result|null
	 */
	private static ?array $result = null;

	/**
	 * Hook the submit. WooCommerce's cart and session are loaded by template_redirect.
	 */
	public static function register(): void {
		add_action( 'template_redirect', array( self::class, 'maybe_handle' ) );
	}

	/**
	 * Handle the request when it is a POST with perfqo_add; any other request returns at once (Must never 7).
	 */
	public static function maybe_handle(): void {
		$method = isset( $_SERVER['REQUEST_METHOD'] ) ? sanitize_key( wp_unslash( $_SERVER['REQUEST_METHOD'] ) ) : '';
		// phpcs:ignore WordPress.Security.NonceVerification.Missing -- only checks the button was pressed; handle() verifies the nonce.
		if ( 'post' !== $method || ! isset( $_POST['perfqo_add'] ) ) {
			return;
		}
		// $_FILES is not slashed; CsvReader validates every key it reads.
		// phpcs:disable WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- handle() verifies the nonce before anything is added or the file is opened; values are sanitised by Parser and CsvReader.
		$file = isset( $_FILES['perfqo_csv'] ) && is_array( $_FILES['perfqo_csv'] ) ? $_FILES['perfqo_csv'] : array();
		self::handle( wp_unslash( $_POST ), $file );
		// phpcs:enable
	}

	/**
	 * Run a submit. Returns null, and adds nothing, when the visitor may not use the form.
	 *
	 * @param array<string, mixed> $post   Unslashed POST data.
	 * @param array<string, mixed> $file   The $_FILES['perfqo_csv'] entry, if any.
	 * @param CsvReader|null       $reader Reader (tests pass their own).
	 * @return array|null
	 * @phpstan-return Result|null
	 */
	public static function handle( array $post, array $file = array(), ?CsvReader $reader = null ): ?array {
		if ( ! Access::can_use() || ! function_exists( 'WC' ) || null === WC()->cart ) {
			return null;
		}

		$skus   = self::strings( $post['perfqo_sku'] ?? null );
		$qtys   = self::strings( $post['perfqo_qty'] ?? null );
		$paste  = is_string( $post['perfqo_paste'] ?? null ) ? $post['perfqo_paste'] : '';
		$parsed = Parser::parse( $skus, $qtys, $paste );

		$nonce = is_string( $post['perfqo_nonce'] ?? null ) ? $post['perfqo_nonce'] : '';
		if ( ! wp_verify_nonce( $nonce, 'perfqo_add' ) ) {
			// Nothing is added; the rows come back as typed, with no line message of their own.
			return self::finish( 0, self::kept( $parsed['lines'] ), Messages::text( 'expired' ) );
		}

		// The file is opened only now: access and the nonce have passed (F11 box 7).
		$csv = ( $reader ?? new CsvReader() )->read( $file );
		if ( null !== $csv['error'] ) {
			// Nothing from the whole form is added; rows and paste come back as typed.
			return self::finish( 0, self::kept( $parsed['lines'] ), Messages::text( $csv['error'] ) );
		}
		if ( array() !== $csv['pairs'] ) {
			$parsed = Parser::parse( $skus, $qtys, $paste, $csv['pairs'] );
		}

		if ( null !== $parsed['error'] ) {
			return self::finish( 0, array(), Messages::text( $parsed['error'] ) );
		}

		return self::run( $parsed['lines'] );
	}

	/**
	 * Lines handed back as typed, with no line message of their own.
	 *
	 * @param array $lines Parsed lines.
	 * @phpstan-param list<Line> $lines
	 * @return array
	 * @phpstan-return list<FailedLine>
	 */
	private static function kept( array $lines ): array {
		$kept = array();
		foreach ( $lines as $line ) {
			$kept[] = self::failed( $line, '' );
		}
		return $kept;
	}

	/**
	 * The result of this request's submit, for the Renderer; null when there was none.
	 *
	 * @return array|null
	 * @phpstan-return Result|null
	 */
	public static function result(): ?array {
		return self::$result;
	}

	/**
	 * Forget the result (tests).
	 */
	public static function reset(): void {
		self::$result = null;
	}

	/**
	 * Add each line in order; a refused line is recorded and the next goes on.
	 *
	 * @param array $lines Parsed lines.
	 * @phpstan-param list<Line> $lines
	 * @return array
	 * @phpstan-return Result
	 */
	private static function run( array $lines ): array {
		$resolver = new Resolver();
		$adder    = new Adder();
		$added    = 0;
		$failed   = array();

		foreach ( $lines as $line ) {
			$hint = '';
			$text = self::add_line( $line, $resolver, $adder, $hint );
			if ( null === $text ) {
				++$added;
			} else {
				$failed[] = self::failed( $line, $text, $hint );
			}
		}

		return self::finish( $added, $failed, null );
	}

	/**
	 * Add one line; null when it was added, else the message for it.
	 *
	 * @param array    $line     Parsed line.
	 * @param Resolver $resolver Resolver.
	 * @param Adder    $adder    Adder.
	 * @param string   $hint     Set to the variation hint when the line is a variable parent with choices.
	 * @phpstan-param Line $line
	 * @return string|null
	 */
	private static function add_line( array $line, Resolver $resolver, Adder $adder, string &$hint ): ?string {
		if ( null !== $line['error'] ) {
			return Messages::text( $line['error'], $line['line'], $line['sku'] );
		}

		$resolved = $resolver->resolve( $line['sku'] );
		if ( isset( $resolved['error'] ) ) {
			if ( 'variable_parent' === $resolved['error'] && isset( $resolved['product_id'] ) ) {
				$hint = self::variation_hint( $resolved['product_id'], $line );
			}
			return Messages::text( $resolved['error'], $line['line'], $line['sku'] );
		}

		$outcome = $adder->add( $resolved, $line['qty'] );
		return $outcome['added'] ? null : Messages::text( 'refused', $line['line'], $line['sku'], $outcome['text'] );
	}

	/**
	 * The choices under a refused variable parent (F13 box 6); '' when it has none to list.
	 *
	 * @param int   $parent_id The parent's product id.
	 * @param array $line      Parsed line.
	 * @phpstan-param Line $line
	 * @return string
	 */
	private static function variation_hint( int $parent_id, array $line ): string {
		$entries = array();
		foreach ( Variations::of_parent( $parent_id, self::HINT_MAX )['variations'] as $variation ) {
			$entries[] = '' === $variation['attributes'] ? $variation['sku'] : $variation['sku'] . ' (' . $variation['attributes'] . ')';
		}
		if ( array() === $entries ) {
			return '';
		}
		return Messages::text( 'variation_hint', $line['line'], $line['sku'], implode( ', ', $entries ) );
	}

	/**
	 * A failed line in the Renderer's shape.
	 *
	 * @param array  $line Parsed line.
	 * @param string $text Its message.
	 * @param string $hint The choices under it, or ''.
	 * @phpstan-param Line $line
	 * @return array
	 * @phpstan-return FailedLine
	 */
	private static function failed( array $line, string $text, string $hint = '' ): array {
		return array(
			'line'    => $line['line'],
			'sku'     => $line['sku'],
			'raw_qty' => $line['raw_qty'],
			'text'    => $text,
			'hint'    => $hint,
		);
	}

	/**
	 * Keep the result for this request and return it.
	 *
	 * @param int         $added  Lines added.
	 * @param array       $failed Failed lines.
	 * @param string|null $notice Whole-form notice.
	 * @phpstan-param list<FailedLine> $failed
	 * @return array
	 * @phpstan-return Result
	 */
	private static function finish( int $added, array $failed, ?string $notice ): array {
		self::$result = array(
			'added'  => $added,
			'failed' => $failed,
			'notice' => $notice,
		);
		return self::$result;
	}

	/**
	 * Posted rows as a list of strings; anything that is not an array of strings is empty.
	 *
	 * @param mixed $value Posted value.
	 * @return array<int, string>
	 */
	private static function strings( mixed $value ): array {
		if ( ! is_array( $value ) ) {
			return array();
		}
		$strings = array();
		foreach ( $value as $index => $item ) {
			$strings[ (int) $index ] = is_string( $item ) ? $item : '';
		}
		return $strings;
	}
}
