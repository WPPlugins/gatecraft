<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php $more = count($others) > 12; $others = array_slice($others, 0, 12); ?>
<div class="ev-dates">
  <span class="small strong">Choose a date</span>
  <div class="ev-dates-list">
    <?php foreach ($others as $o): $on = (int)$o['id'] === (int)$ev['id']; ?>
      <a class="ev-date<?php echo $on ? ' on' : ''; ?>" href="/e/<?php echo esc_attr( $o['slug'] ); ?>#tickets"<?php echo $on ? ' aria-current="page"' : ''; ?>><?php echo esc_html( fmt_date($o['starts_at'], $o) ); ?><span><?php echo esc_html( fmt_time($o['starts_at'], $o) ); ?></span></a>
    <?php endforeach; ?>
  </div>
  <?php if ($more): ?><span class="tiny muted">More dates are announced later.</span><?php endif; ?>
</div>
