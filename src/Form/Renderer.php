<?php
/**
 * The quick order form's markup.
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Form;

use Performant\QuickOrder\Access;
use Performant\QuickOrder\Lines\Parser;

/**
 * The [perfqo_form] shortcode: rows, paste box, button, and the result of the last submit
 * (SPEC F1, F6). Works without JavaScript; styled by the theme's own classes (P3).
 *
 * @phpstan-type FailedLine array{line: int, sku: string, raw_qty: string, text: string, hint: string}
 * @phpstan-type Result array{added: int, failed: list<FailedLine>, notice: ?string}
 */
class Renderer {

	public const SHORTCODE = 'perfqo_form';

	/**
	 * Empty rows the form shows, and the least it tops failed lines up to.
	 */
	private const ROWS = 5;

	/**
	 * The row number the template row is printed with, then swapped for {n}: the labels' number is
	 * formatted by translated strings, so it goes in as a number, not as the placeholder.
	 */
	private const TEMPLATE_N = 987654321;

	/**
	 * Forms rendered in this request, so each form's ids are unique on the page.
	 *
	 * @var int
	 */
	private static int $count = 0;

	/**
	 * Add the shortcode on init. Nothing else runs on pages without the form (Must never 7).
	 */
	public static function register(): void {
		add_action( 'init', array( self::class, 'add_shortcode' ) );
	}

	/**
	 * Register the shortcode.
	 */
	public static function add_shortcode(): void {
		add_shortcode( self::SHORTCODE, array( self::class, 'shortcode' ) );
	}

	/**
	 * The shortcode callback. Attributes are unused in v0.1.
	 *
	 * @return string
	 */
	public static function shortcode(): string {
		return self::render( Handler::result() );
	}

	/**
	 * The form, or the login message when the visitor may not use it.
	 *
	 * @param array|null $result The Handler's result, or null before a submit.
	 * @phpstan-param Result|null $result
	 * @return string
	 */
	public static function render( ?array $result = null ): string {
		// The form can sit in a template part or widget that the page's content doesn't reveal, so the
		// render itself marks the request (SPEC F9). The login link depends on who is looking, too.
		Cacheless::mark();

		if ( ! Access::can_use() ) {
			return sprintf(
				'<p class="perfqo-login"><a href="%s">%s</a></p>',
				esc_url( Access::login_url() ),
				esc_html__( 'Log in to order', 'performant-quick-order' )
			);
		}

		Suggest::enqueue();
		VariationPicker::enqueue();
		$prefix = 'perfqo-' . ( ++self::$count );
		$failed = null === $result ? array() : $result['failed'];

		return '<div class="perfqo">'
			. ( null === $result ? '' : self::summary( $result, $prefix ) )
			. '<form method="post" enctype="multipart/form-data" class="perfqo-form"' . Suggest::form_attributes() . VariationPicker::form_attributes() . '>'
			. wp_nonce_field( 'perfqo_add', 'perfqo_nonce', true, false )
			. self::rows( $failed, $prefix )
			. self::add_row( $prefix )
			. self::paste_box( $prefix )
			. ( static::file_uploads_on() ? self::file_field( $prefix ) : '' )
			. sprintf(
				'<p class="perfqo-actions"><button type="submit" name="perfqo_add" value="1" class="button wp-element-button">%s</button></p>',
				esc_html__( 'Add all to cart', 'performant-quick-order' )
			)
			. '</form></div>';
	}

	/**
	 * The summary, the whole-form notice and the list of failed lines (F6 box 1); the reorder
	 * summary in My Account uses the same markup (F12 box 2).
	 *
	 * @param array  $result The Handler's or Reorder's result.
	 * @param string $prefix Id prefix for this form, so each failed line links to its row; '' when
	 *                       there are no rows to link to.
	 * @phpstan-param Result $result
	 * @return string
	 */
	public static function summary( array $result, string $prefix = '' ): string {
		$added = (int) $result['added'];
		/* translators: %d: number of lines added to the cart. */
		$summary = esc_html( sprintf( _n( '%d line added', '%d lines added', $added, 'performant-quick-order' ), $added ) );
		if ( $added > 0 && function_exists( 'wc_get_cart_url' ) ) {
			$summary .= sprintf( ' <a href="%s">%s</a>', esc_url( wc_get_cart_url() ), esc_html__( 'View cart', 'performant-quick-order' ) );
		}
		$html = '<div class="perfqo-summary" role="status">' . $summary . '</div>';

		if ( ! empty( $result['notice'] ) ) {
			$html .= '<p class="perfqo-notice" role="alert">' . esc_html( $result['notice'] ) . '</p>';
		}
		$items = '';
		if ( array() !== $result['failed'] ) {
			foreach ( $result['failed'] as $i => $line ) {
				if ( '' === $line['text'] ) {
					continue; // A row kept as typed, with no message of its own (an expired form).
				}
				$items .= '' === $prefix
					? '<li>' . esc_html( $line['text'] ) . '</li>'
					: sprintf( '<li><a href="#%s">%s</a></li>', esc_attr( $prefix . '-sku-' . ( $i + 1 ) ), esc_html( $line['text'] ) );
			}
		}
		if ( '' !== $items ) {
			$html .= '<ul class="perfqo-errors" role="alert">' . $items . '</ul>';
		}
		return $html;
	}

	/**
	 * The table of rows: the failed lines with the buyer's values, topped up with empty rows (F6 box 3).
	 *
	 * @param array  $failed Failed lines.
	 * @param string $prefix Id prefix for this form.
	 * @phpstan-param list<FailedLine> $failed
	 * @return string
	 */
	private static function rows( array $failed, string $prefix ): string {
		$rows  = '';
		$total = max( self::ROWS, count( $failed ) );
		for ( $i = 0; $i < $total; $i++ ) {
			$rows .= self::row( $i + 1, $failed[ $i ] ?? null, $prefix );
		}

		return sprintf(
			'<table class="shop_table perfqo-rows"><thead><tr><th scope="col">%s</th><th scope="col">%s</th></tr></thead><tbody>%s</tbody></table>',
			esc_html__( 'SKU', 'performant-quick-order' ),
			esc_html__( 'Quantity', 'performant-quick-order' ),
			$rows
		);
	}

	/**
	 * The "Add a row" button and the empty row it copies (F1). Hidden until suggest.js shows it, so
	 * without JavaScript the form is unchanged. The script puts the row number in place of {n}; the
	 * labels stay translated here. The rows may grow to the line limit, which the server still checks.
	 *
	 * @param string $prefix Id prefix for this form.
	 * @return string
	 */
	private static function add_row( string $prefix ): string {
		return sprintf(
			'<button type="button" class="button wp-element-button perfqo-add-row" data-perfqo-max-rows="%d" hidden>%s</button><template class="perfqo-row-template">%s</template>',
			Parser::max_lines(),
			esc_html__( 'Add a row', 'performant-quick-order' ),
			str_replace( (string) self::TEMPLATE_N, '{n}', self::row( self::TEMPLATE_N, null, $prefix ) )
		);
	}

	/**
	 * One row: a SKU field and a quantity field, each labelled for screen readers, and the
	 * line's message beside it when it failed.
	 *
	 * @param int        $n      1-based row number.
	 * @param array|null $line   The failed line shown in this row, or null for an empty row.
	 * @param string     $prefix Id prefix for this form.
	 * @phpstan-param FailedLine|null $line
	 * @return string
	 */
	private static function row( int $n, ?array $line, string $prefix ): string {
		$sku_id   = $prefix . '-sku-' . $n;
		$qty_id   = $prefix . '-qty-' . $n;
		$error_id = $prefix . '-error-' . $n;
		$invalid  = null !== $line && '' !== $line['text'];
		$hint_id  = $prefix . '-hint-' . $n;
		$hint     = $invalid ? $line['hint'] : '';
		$ids      = $error_id . ( '' === $hint ? '' : ' ' . $hint_id );
		$describe = ! $invalid ? '' : sprintf( ' aria-invalid="true" aria-describedby="%s"', esc_attr( $ids ) );
		$message  = ! $invalid ? '' : sprintf( '<p id="%s" class="perfqo-error">%s</p>', esc_attr( $error_id ), esc_html( $line['text'] ) );
		if ( '' !== $hint ) {
			$message .= sprintf( '<p id="%s" class="perfqo-variation-hint">%s</p>', esc_attr( $hint_id ), esc_html( $hint ) );
		}

		return sprintf(
			'<tr class="perfqo-row"><td><label class="screen-reader-text" for="%1$s">%2$s</label><input type="text" id="%1$s" name="perfqo_sku[]" value="%3$s" autocomplete="off"%4$s>%5$s</td>'
			. '<td><label class="screen-reader-text" for="%6$s">%7$s</label><input type="number" id="%6$s" name="perfqo_qty[]" value="%8$s" min="1" step="1" inputmode="numeric"%4$s></td></tr>',
			esc_attr( $sku_id ),
			/* translators: %d: row number. */
			esc_html( sprintf( __( 'SKU, line %d', 'performant-quick-order' ), $n ) ),
			esc_attr( null === $line ? '' : $line['sku'] ),
			$describe,
			$message,
			esc_attr( $qty_id ),
			/* translators: %d: row number. */
			esc_html( sprintf( __( 'Quantity, line %d', 'performant-quick-order' ), $n ) ),
			esc_attr( null === $line ? '1' : $line['raw_qty'] )
		);
	}

	/**
	 * The CSV file field, always empty: browsers cannot refill a file input (F11). The server
	 * decides what the file holds by reading it, so accept is only a hint to the browser.
	 *
	 * @param string $prefix Id prefix for this form.
	 * @return string
	 */
	private static function file_field( string $prefix ): string {
		$id = $prefix . '-csv';
		return sprintf(
			'<p class="perfqo-csv"><label for="%1$s">%2$s</label><input type="file" id="%1$s" name="perfqo_csv" accept=".csv,text/csv"></p>',
			esc_attr( $id ),
			esc_html__( 'Upload a CSV', 'performant-quick-order' )
		);
	}

	/**
	 * Whether the host accepts file uploads (PHP's file_uploads). With it off PHP drops the file before
	 * WordPress runs, so the field would promise what cannot happen; the form hides it instead (SPEC §11).
	 * Read only: the setting is a system setting and cannot be changed at runtime.
	 *
	 * @return bool
	 */
	protected static function file_uploads_on(): bool {
		return (bool) ini_get( 'file_uploads' );
	}

	/**
	 * The paste box, always empty (F4).
	 *
	 * @param string $prefix Id prefix for this form.
	 * @return string
	 */
	private static function paste_box( string $prefix ): string {
		$id = $prefix . '-paste';
		return sprintf(
			'<p class="perfqo-paste"><label for="%1$s">%2$s</label><textarea id="%1$s" name="perfqo_paste" rows="5" aria-describedby="%3$s"></textarea><span id="%3$s" class="perfqo-hint">%4$s</span></p>',
			esc_attr( $id ),
			esc_html__( 'Or paste a list', 'performant-quick-order' ),
			esc_attr( $id . '-hint' ),
			esc_html__( 'One line each: SKU, quantity', 'performant-quick-order' )
		);
	}
}
