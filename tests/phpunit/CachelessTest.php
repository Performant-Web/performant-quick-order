<?php
/**
 * Form\Cacheless: no-cache headers and DONOTCACHEPAGE on the form page only (SPEC F9).
 *
 * Tests that define DONOTCACHEPAGE run in their own process, because a constant cannot be undefined.
 *
 * @package Performant\QuickOrder
 */

namespace Performant\QuickOrder\Tests;

use Performant\QuickOrder\Form\Cacheless;
use Performant\QuickOrder\Form\Renderer;
use WP_UnitTestCase;

/**
 * Covers Cacheless::maybe_mark(), Cacheless::mark() and the nonce the form prints.
 */
class CachelessTest extends WP_UnitTestCase {

	public function set_up() {
		parent::set_up();
		wp_set_current_user( 0 );
		delete_option( 'perfqo_logged_in_only' );
		if ( ! post_type_exists( 'product' ) ) {
			register_post_type( 'product', array( 'public' => true ) );
		}
	}

	/**
	 * Read the headers mark() asks for, through the nocache_headers filter core applies.
	 *
	 * @return array<string, string>
	 */
	private function nocache_headers_sent(): array {
		return wp_get_nocache_headers();
	}

	/**
	 * Run maybe_mark() as template_redirect would, for the page the test has navigated to.
	 */
	private function run_template_redirect(): void {
		Cacheless::maybe_mark();
	}

	/**
	 * A page with the form marks the request.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_singular_page_with_shortcode_is_marked() {
		$id = self::factory()->post->create( array( 'post_content' => 'Intro [perfqo_form] outro' ) );
		$this->go_to( get_permalink( $id ) );

		$this->run_template_redirect();

		$this->assertTrue( defined( 'DONOTCACHEPAGE' ) );
		$this->assertTrue( DONOTCACHEPAGE );
	}

	/**
	 * A page with the form marks the request.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_singular_page_with_block_is_marked() {
		$id = self::factory()->post->create( array( 'post_content' => '<!-- wp:performant/quick-order /-->' ) );
		$this->go_to( get_permalink( $id ) );

		$this->run_template_redirect();

		$this->assertTrue( defined( 'DONOTCACHEPAGE' ) );
	}

	/**
	 * A page with the form marks the request.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_page_without_form_defines_nothing() {
		$id = self::factory()->post->create( array( 'post_content' => 'Just text' ) );
		$this->go_to( get_permalink( $id ) );

		$this->run_template_redirect();

		$this->assertFalse( defined( 'DONOTCACHEPAGE' ) );
	}

	/**
	 * A page with the form marks the request.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_product_page_is_not_marked() {
		$id = self::factory()->post->create(
			array(
				'post_type'    => 'product',
				'post_content' => 'A product description',
			)
		);
		$this->go_to( get_permalink( $id ) );

		$this->run_template_redirect();

		$this->assertFalse( defined( 'DONOTCACHEPAGE' ) );
	}

	/**
	 * A page with the form marks the request.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_archive_page_is_not_marked_by_template_redirect() {
		$this->go_to( home_url( '/?s=nothing' ) );

		$this->run_template_redirect();

		$this->assertFalse( defined( 'DONOTCACHEPAGE' ) );
	}

	/**
	 * A page with the form marks the request.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_rendering_the_shortcode_marks_even_outside_a_singular_page() {
		$this->go_to( home_url( '/?s=nothing' ) );

		Renderer::render();

		$this->assertTrue( defined( 'DONOTCACHEPAGE' ) );
		$this->assertTrue( DONOTCACHEPAGE );
	}

	/**
	 * A page with the form marks the request.
	 *
	 * @runInSeparateProcess
	 * @preserveGlobalState disabled
	 */
	public function test_mark_is_idempotent() {
		Cacheless::mark();
		Cacheless::mark();

		$this->assertTrue( DONOTCACHEPAGE );
	}

	public function test_nocache_headers_carry_the_directives_spec_f9_lists() {
		$headers = $this->nocache_headers_sent();

		$this->assertStringContainsString( 'no-cache', $headers['Cache-Control'] );
		$this->assertStringContainsString( 'must-revalidate', $headers['Cache-Control'] );
		$this->assertStringContainsString( 'max-age=0', $headers['Cache-Control'] );
		$this->assertStringContainsString( 'private', $headers['Cache-Control'] );
	}

	public function test_two_users_get_different_add_nonces() {
		$first  = $this->nonce_for_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );
		$second = $this->nonce_for_user( self::factory()->user->create( array( 'role' => 'customer' ) ) );

		$this->assertNotSame( '', $first );
		$this->assertNotSame( $first, $second );
	}

	/**
	 * The perfqo_nonce value the form prints for a user.
	 *
	 * @param int $user_id User to render the form as.
	 * @return string
	 */
	private function nonce_for_user( int $user_id ): string {
		wp_set_current_user( $user_id );
		$html = Renderer::render();
		wp_set_current_user( 0 );

		preg_match( '/name="perfqo_nonce" value="([^"]+)"/', $html, $match );
		return $match[1] ?? '';
	}
}
