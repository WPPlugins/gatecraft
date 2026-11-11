<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php $fl = take_flashes(); if ($fl): ?>
<div class="flashes" role="status">
  <?php foreach ($fl as [$gc_type, $msg]): ?><div class="alert alert-<?php echo esc_attr( ['error' => 'error', 'success' => 'success', 'warn' => 'warn'][$gc_type] ?? 'info' ); ?>"><?php echo esc_html( $msg ); ?></div><?php endforeach; ?>
</div>
<?php endif; ?>
