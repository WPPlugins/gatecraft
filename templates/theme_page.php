<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template variables are local to include_template() ?>
<?php
/** A ticketing page inside a classic theme: the theme's header, the page body (built by our templates), the theme's footer. */
get_header();
?>
<main class="gatecraft-main" id="main"><?php echo wp_kses( $html, allowed_html() ); ?></main>
<?php
get_footer();
