<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<section class="wrap page stack-lg">
  <h1><?php echo esc_html( $title ); ?></h1>
  <?php if ($text !== ''): ?><section class="card"><div class="prose"><?php echo esc_html( $text ); ?></div></section><?php endif; ?>
  <?php if ($business !== ''): ?><section class="card"><h2 class="mb-10">Business details</h2><div class="prose"><?php echo esc_html( $business ); ?></div></section><?php endif; ?>
</section>
