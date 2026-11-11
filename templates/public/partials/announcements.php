<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php if (!empty($announcements)): ?>
<div class="announcements stack-sm" aria-label="Announcements">
  <?php foreach ($announcements as $a): $ic = $a['level'] === 'info' ? 'info' : 'alert'; ?>
    <aside class="announce announce-<?php echo esc_attr( $a['level'] ); ?>"<?php echo $a['level'] === 'urgent' ? ' role="alert"' : ''; ?>>
      <span class="announce-icon"><?php echo wp_kses( icon($ic), allowed_html() ); ?></span>
      <div class="announce-body">
        <div class="announce-head"><strong translate="no"><?php echo esc_html( $a['title'] ); ?></strong><span class="announce-date"><?php echo esc_html( fmt_dt($a['show_from'] ?: $a['created_at']) ); ?></span></div>
        <?php if ($a['body']): ?><div class="rich" translate="no"><?php echo wp_kses( rich_render($a['body']), rich_allowed_html() ); ?></div><?php endif; ?>
      </div>
    </aside>
  <?php endforeach; ?>
</div>
<?php endif; ?>
