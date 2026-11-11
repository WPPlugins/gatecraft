<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php $items = admin_quick_create(); ?>
<button type="button" class="btn btn-sm qf-open" data-qf-open title="Find (Ctrl+K)"><?php echo wp_kses( icon('list'), allowed_html() ); ?><span class="qf-label">Find</span><kbd class="qf-kbd" data-qf-kbd>Ctrl K</kbd></button>
<?php if ($items): ?>
<details class="qnew">
  <summary class="btn btn-sm btn-save"><?php echo wp_kses( icon('plus'), allowed_html() ); ?><span>New</span></summary>
  <div class="qnew-menu" role="menu">
    <?php foreach ($items as [, $label, $href, $ic]): ?><a role="menuitem" href="<?php echo esc_url( $href ); ?>"><?php echo wp_kses( icon($ic), allowed_html() ); ?><?php echo esc_html( $label ); ?></a><?php endforeach; ?>
  </div>
</details>
<?php endif; ?>
