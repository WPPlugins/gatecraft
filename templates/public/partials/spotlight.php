<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
$img = upload_url($ev['cover_image']) ?: upload_url(setting('default_cover'));
$onSale = array_filter($ev['offer'], fn($c) => $c['state'] === 'on_sale');
$venue = implode(', ', array_filter([$ev['venue_name'], $ev['venue_city']]));
$t = lstrtotime($ev['starts_at']);
?>
<section class="spot" aria-label="Next event">
  <div class="wrap spot-grid">
    <?php if ($img): ?>
    <div class="spot-media" data-cover="#1e293b" data-bg="<?php echo esc_url( $img ); ?>">
      <div class="date-tile"><span><?php echo esc_html( ldate_h('M', $t, event_tz($ev)) ); ?></span><b><?php echo esc_html( ldate_h('j', $t, event_tz($ev)) ); ?></b></div>
    </div>
    <?php else: ?>
    <div class="spot-media spot-poster" aria-hidden="true">
      <span><?php echo esc_html( ldate_h('l', $t, event_tz($ev)) ); ?></span><b><?php echo esc_html( ldate_h('j', $t, event_tz($ev)) ); ?></b><span><?php echo esc_html( ldate_h('F Y', $t, event_tz($ev)) ); ?></span><i><?php echo esc_html( fmt_time($ev['starts_at'], $ev) ); ?></i>
    </div>
    <?php endif; ?>
    <div class="spot-body">
      <p class="spot-eyebrow">Next event<?php echo $ev['when'] !== '' ? ' · ' . esc_html($ev['when']) : ''; ?></p>
      <h1><?php echo esc_html( $ev['title'] ); ?></h1>
      <p class="spot-meta"><strong><?php echo esc_html( fmt_dt($ev['starts_at'], $ev) ); ?></strong><?php echo $ev['doors_at'] ? ' <span class="muted">· Doors ' . esc_html(fmt_time($ev['doors_at'], $ev)) . '</span>' : ''; ?><?php echo $venue !== '' ? '<br><span class="muted">' . esc_html($venue) . '</span>' : ''; ?></p>
      <?php if ($ev['summary']): ?><p class="spot-summary"><?php echo esc_html( $ev['summary'] ); ?></p><?php endif; ?>
      <?php if ($ev['offer']): ?>
      <ul class="spot-prices">
        <?php foreach (array_slice($ev['offer'], 0, 6) as $c): ?>
        <li class="<?php echo esc_attr( $c['state'] === 'on_sale' ? '' : 'off' ); ?>">
          <span><?php echo esc_html( $c['name'] ); ?></span>
          <?php if ($c['state'] === 'on_sale'): ?><b><?php echo (int)$c['tier']['price'] > 0 ? esc_html(money((int)$c['tier']['price'], event_currency($ev))) : 'Free'; ?></b>
          <?php elseif ($c['state'] === 'upcoming'): ?><em><?php echo esc_html( setting('label_upcoming') ); ?></em>
          <?php else: ?><em><?php echo esc_html( setting('label_sold_out') ); ?></em><?php endif; ?>
        </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
      <div class="row spot-cta">
        <a class="btn btn-primary btn-lg" href="/e/<?php echo esc_attr( $ev['slug'] ); ?>"><?php echo $onSale ? 'Get tickets' : 'View event'; ?></a>
        <?php if ($ev['state']): ?><span class="badge badge-<?php echo esc_attr( $ev['state'][1] ); ?>"><?php echo esc_html( $ev['state'][0] ); ?></span><?php endif; ?>
      </div>
    </div>
  </div>
</section>
