<?php
/**
 * Keeps the form page out of page caches (SPEC F9).
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Form;

/**
 * The form shows each visitor's own nonce, so a shared cached copy of its page would serve one
 * visitor's nonce to others. Only pages that show the form are affected.
 */
final class Cacheless {

	/**
	 * The block the form is inserted as, for pages built with the block editor.
	 */
	public const BLOCK = 'performant/quick-order';

	/**
	 * Hook the check on template_redirect, before any output (SPEC §9 component 7).
	 */
	public static function register(): void {
		add_action( 'template_redirect', array( self::class, 'maybe_mark' ), 5 );
	}

	/**
	 * Mark the request when the single page being viewed contains the form.
	 */
	public static function maybe_mark(): void {
		if ( ! is_singular() ) {
			return;
		}

		$post = get_queried_object();
		if ( $post instanceof \WP_Post && self::has_form( $post ) ) {
			self::mark();
		}
	}

	/**
	 * Whether a post's content shows the form, by shortcode or by block.
	 *
	 * @param \WP_Post $post The post.
	 * @return bool
	 */
	public static function has_form( \WP_Post $post ): bool {
		return has_shortcode( $post->post_content, Renderer::SHORTCODE ) || has_block( self::BLOCK, $post );
	}

	/**
	 * Tell page caches not to store this request. Headers are only sent while they are still open;
	 * the constant reaches cache plugins that read it at shutdown. Safe to call more than once.
	 */
	public static function mark(): void {
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			// DONOTCACHEPAGE is the name page caches read, so it can't take the plugin prefix.
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound
		}

		if ( ! headers_sent() ) {
			// Core's no-cache set holds every directive SPEC F9 lists (design-guidance 4).
			nocache_headers();
		}
	}
}
