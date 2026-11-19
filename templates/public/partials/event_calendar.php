<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local
/**
 * The month calendar view of public events (events_calendar_data()), drawn on the server in the Gatecraft Business
 * calendar's style (assets/app.css, "Month calendar view"). @var string $month @var int $days @var int $start @var array $byDay
 */
$gc_link = fn(string $m) => add_query_arg('gc_month', $m);
// Month and weekday names in the visitor's language (intl beyond English and Japanese).
$gc_tz = wp_timezone();
$gc_mname = fn(int $t) => intl_date($t, $gc_tz, 'MMMM') ?: ldate_h('F', $t);
$gc_dow = fn(int $t) => intl_date($t, $gc_tz, 'EEE') ?: ldate_h('D', $t);
$gc_names = [];
for ($gc_i = 1; $gc_i <= 7; $gc_i++) $gc_names[] = $gc_dow((int)lstrtotime('2027-03-0' . $gc_i . ' 12:00:00')); // 1 March 2027 is a Monday
$gc_cells = array_merge(array_fill(0, $start - 1, 0), range(1, $days));
while (count($gc_cells) % 7) $gc_cells[] = 0;
$gc_chev = fn(string $d) => '<svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="' . ($d === 'l' ? 'M15 18l-6-6 6-6' : 'M9 18l6-6-6-6') . '"/></svg>';
?>
<section class="cal cal-static" aria-label="<?php echo esc_attr( $gc_mname($ts) . ' ' . ldate('Y', $ts) ); ?>">
  <div class="cal-bar">
    <div class="cal-head"><h2 class="cal-title"><?php echo esc_html( $gc_mname($ts) ); ?> <span class="cal-yr"><?php echo esc_html( ldate('Y', $ts) ); ?></span></h2></div>
    <div class="cal-bar-r"><div class="cal-navs">
      <a class="cal-nav" href="<?php echo esc_url( $gc_link($prev) ); ?>" rel="nofollow" aria-label="Previous month"><?php echo wp_kses( $gc_chev('l'), allowed_html() ); ?></a>
      <a class="cal-nav cal-today" href="<?php echo esc_url( $gc_link(ldate('Y-m')) ); ?>" rel="nofollow">Today</a>
      <a class="cal-nav" href="<?php echo esc_url( $gc_link($next) ); ?>" rel="nofollow" aria-label="Next month"><?php echo wp_kses( $gc_chev('r'), allowed_html() ); ?></a>
    </div></div>
  </div>
  <div class="cal-month">
    <div class="cal-wk-head" aria-hidden="true"><?php foreach ($gc_names as $gc_n): ?><div class="cal-wd"><?php echo esc_html( $gc_n ); ?></div><?php endforeach; ?></div>
    <?php foreach (array_chunk($gc_cells, 7) as $gc_row): ?>
      <div class="cal-row">
        <?php foreach ($gc_row as $gc_d): if (!$gc_d): ?><div class="cal-cell is-out" aria-hidden="true"></div><?php continue; endif;
          $gc_ymd = sprintf('%s-%02d', $month, $gc_d); $gc_evs = $byDay[$gc_d] ?? []; ?>
          <div class="cal-cell<?php echo $gc_ymd === $today ? ' is-today' : ''; ?><?php echo $gc_ymd < $today ? ' is-before' : ''; ?><?php echo $gc_evs ? ' has-ev' : ''; ?>">
            <span class="cal-num"><span class="cal-wd-m"><?php echo esc_html( $gc_dow((int)lstrtotime($gc_ymd . ' 12:00:00')) ); ?></span> <?php echo (int)$gc_d; ?></span>
            <?php if ($gc_evs): ?><div class="cal-pills">
              <?php foreach ($gc_evs as $gc_ev): ?>
                <a class="cal-pill" href="/e/<?php echo esc_attr( $gc_ev['slug'] ); ?>"><time><?php echo esc_html( fmt_time($gc_ev['starts_at'], $gc_ev) ); ?></time><span class="cal-pill-t" translate="no"><?php echo esc_html( $gc_ev['title'] ); ?></span></a>
              <?php endforeach; ?>
            </div><?php endif; ?>
          </div>
        <?php endforeach; ?>
      </div>
    <?php endforeach; ?>
  </div>
  <?php if (!$byDay): ?><p class="small muted cal-empty">No events this month.</p><?php endif; ?>
</section>
