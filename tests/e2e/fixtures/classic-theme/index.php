<?php
/**
 * Test-only classic theme (SPEC F1 box 3): the page template the classic-theme spec renders under.
 * wp_head() and wp_footer() are here, not in header.php and footer.php, so this theme needs one file.
 *
 * @package Performant\QuickOrder
 */
?><!DOCTYPE html>
<html <?php language_attributes(); ?>>
<head>
<meta charset="<?php bloginfo( 'charset' ); ?>">
<?php wp_head(); ?>
</head>
<body <?php body_class(); ?>>
<main id="perfqo-classic-fixture">
<?php
while ( have_posts() ) :
	the_post();
	?>
	<h1><?php the_title(); ?></h1>
	<?php the_content(); ?>
	<?php
endwhile;
?>
</main>
<?php wp_footer(); ?>
</body>
</html>
