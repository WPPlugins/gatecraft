<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<section class="card empty-state">
  <span class="muted strong"><?php echo (int)$code; ?></span>
  <h1><?php echo esc_html( $title ); ?></h1>
  <p class="muted"><?php echo esc_html( $message ); ?></p>
  <a class="btn btn-primary" href="<?php echo esc_url( $back ); ?>"><?php echo wp_kses( icon('arrow-left'), allowed_html() ); ?> <?php echo esc_html( $backLabel ); ?></a>
</section>
