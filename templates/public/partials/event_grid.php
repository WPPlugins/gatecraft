<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
$covers = ['#1e293b', '#7c2d12', '#134e4a', '#3b0764', '#1e3a8a', '#365314'];
$defaultCover = upload_url(setting('default_cover'));
$view = event_list_view($view ?? null);
if ($view === 'calendar') { include_template('public/partials/event_calendar', events_calendar_data(null, (string)($category ?? ''))); return; }
$arrow = '<svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M5 12h14M13 6l6 6-6 6"/></svg>';
?>
  <div class="evc-grid evc-<?php echo esc_attr( $view ); ?>">
    <?php foreach ($events as $i => $ev): $img = upload_url($ev['cover_image']) ?: $defaultCover; $ts = lstrtotime($ev['starts_at']); ?>
      <a class="evc" href="/e/<?php echo esc_attr( $ev['slug'] ); ?>">
        <div class="evc-media" data-cover="<?php echo esc_attr( $covers[$i % count($covers)] ); ?>"<?php if ($img): ?> data-bg="<?php echo esc_url( $img ); ?>"<?php endif; ?>></div>
        <div class="evc-shade" aria-hidden="true"></div>
        <div class="evc-top">
          <div class="evc-date"><span><?php echo esc_html( ldate_h('M', $ts, event_tz($ev)) ); ?></span><b><?php echo esc_html( ldate_h('j', $ts, event_tz($ev)) ); ?></b><i><?php echo esc_html( ldate_h('D', $ts, event_tz($ev)) ); ?></i></div>
          <?php if ($ev['state']): ?><span class="evc-badge evc-badge-<?php echo esc_attr( $ev['state'][1] ); ?>"><?php echo esc_html( $ev['state'][0] ); ?></span><?php endif; ?>
        </div>
        <div class="evc-body">
          <?php if ($ev['category']): ?><span class="evc-cat"><?php echo esc_html( $ev['category'] ); ?></span><?php endif; ?>
          <h3 translate="no"><?php echo esc_html( $ev['title'] ); ?></h3>
          <div class="evc-meta">
            <span><?php echo wp_kses( icon('calendar'), allowed_html() ); ?><?php echo esc_html( fmt_dt($ev['starts_at'], $ev) ); ?></span>
            <?php if ($ev['venue_name']): ?><span><?php echo wp_kses( icon('pin'), allowed_html() ); ?><?php echo esc_html( implode(', ', array_filter([$ev['venue_name'], $ev['venue_city']])) ); ?></span><?php endif; ?>
          </div>
          <span class="evc-go"><span>Get tickets</span><i><?php echo wp_kses( $arrow, allowed_html() ); ?></i></span>
        </div>
      </a>
    <?php endforeach; ?>
  </div>
