<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<section class="auth-wrap">
  <div class="auth-card center">
    <span class="muted strong"><?php echo (int)$code; ?></span>
    <h1><?php echo esc_html( $title ); ?></h1>
    <p class="muted"><?php echo esc_html( $message ); ?></p>
    <a class="btn btn-primary" href="/">Go to events</a>
  </div>
</section>
