<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
$show = $q === '' ? $rows : array_values(array_filter($rows, fn($r) => mb_stripos($r['name'] . ' ' . $r['city'] . ' ' . $r['region'] . ' ' . $r['address'], $q) !== false));
$active = array_filter($rows, fn($r) => (int)$r['is_active'] === 1);
$seats = array_sum(array_map(fn($r) => (int)$r['capacity'], $active));
$upcoming = array_sum(array_map(fn($r) => (int)$r['upcoming'], $rows));
// Seat bars: widths come from a nonce'd style block, because the content policy blocks inline style attributes.
$css = '';
foreach ($show as $r) {
    $sum = 0;
    foreach ($secs[(int)$r['id']] ?? [] as $gc_s) { $css .= '.gatecraft-admin:not(#gatecraft-x) .vb-' . (int)$gc_s['id'] . '{flex-grow:' . max(1, (int)$gc_s['capacity']) . '}'; $sum += (int)$gc_s['capacity']; }
    if ($sum && (int)$r['capacity'] > $sum) $css .= '.gatecraft-admin:not(#gatecraft-x) .vb-free-' . (int)$r['id'] . '{flex-grow:' . ((int)$r['capacity'] - $sum) . '}';
}
?>
<?php inline_css($css); ?>
<div class="page-head">
  <div><h1>Venues</h1><p>Seats, sections and location, set once. Every event at a venue starts from these.</p></div>
  <a class="btn btn-save" href="/admin/venues?new=1"><?php echo wp_kses( icon('plus'), allowed_html() ); ?> New venue</a>
</div>

<?php if ($rows): ?>
<div class="kpis kpis-tight">
  <div class="kpi kpi-icon"><span class="kpi-ic ic-teal"><?php echo wp_kses( icon('building'), allowed_html() ); ?></span><div><div class="k">Active venues</div><div class="v"><?php echo count($active); ?></div><?php if (count($rows) > count($active)): ?><div class="s"><?php echo esc_html( (count($rows) - count($active)) . ' inactive' ); ?></div><?php endif; ?></div></div>
  <div class="kpi kpi-icon"><span class="kpi-ic ic-blue"><?php echo wp_kses( icon('users'), allowed_html() ); ?></span><div><div class="k">Seats</div><div class="v"><?php echo esc_html( number_format($seats) ); ?></div><div class="s">Across active venues</div></div></div>
  <div class="kpi kpi-icon"><span class="kpi-ic ic-violet"><?php echo wp_kses( icon('calendar'), allowed_html() ); ?></span><div><div class="k">Upcoming events</div><div class="v"><?php echo (int)$upcoming; ?></div><div class="s">At these venues</div></div></div>
</div>
<?php if (count($rows) > 6): ?>
<form method="get" action="/admin/venues" class="venue-search"><?php echo wp_kses( field('search', 'q', 'Find a venue', $q, ['placeholder' => 'Name, city or address']), allowed_html() ); ?></form>
<?php endif; ?>
<?php endif; ?>

<div class="venue-grid">
  <?php foreach ($show as $r): $ss = $secs[(int)$r['id']] ?? []; $place = implode(', ', array_filter([$r['city'], $r['region']])); ?>
  <article class="venue-card<?php echo $r['is_active'] ? '' : ' off'; ?>">
    <header class="vc-head">
      <span class="vc-ic"><?php echo wp_kses( icon('building'), allowed_html() ); ?></span>
      <div class="vc-title">
        <h2><a href="/admin/venues?id=<?php echo (int)$r['id']; ?>" translate="no"><?php echo esc_html( $r['name'] ); ?></a></h2>
        <span class="small muted vc-place"><?php echo wp_kses( icon('pin'), allowed_html() ); ?> <span translate="no"><?php echo esc_html( $place !== '' ? $place : ($r['address'] ?: '') ); ?></span><?php if ($place === '' && !$r['address']): ?>No address yet<?php endif; ?></span>
      </div>
      <?php if (!$r['is_active']): ?><span class="badge badge-grey">Inactive</span><?php endif; ?>
    </header>
    <div class="vc-cap"><strong><?php echo esc_html( number_format((int)$r['capacity']) ); ?></strong> <span class="muted">seats</span><?php if ($ss): ?><span class="muted small"> · <?php echo esc_html( plural(count($ss), 'section') ); ?></span><?php endif; ?></div>
    <?php if ($ss): ?>
      <div class="seatbar" role="img" aria-label="<?php echo esc_attr( implode(', ', array_map(fn($gc_s) => $gc_s['name'] . ' ' . (int)$gc_s['capacity'], $ss)) ); ?>">
        <?php foreach ($ss as $i => $gc_s): ?><span class="sc-<?php echo (int)($i % 8); ?> vb-<?php echo (int)$gc_s['id']; ?>"></span><?php endforeach; ?>
        <?php $free = (int)$r['capacity'] - array_sum(array_map(fn($gc_s) => (int)$gc_s['capacity'], $ss)); if ($free > 0): ?><span class="sc-free vb-free-<?php echo (int)$r['id']; ?>"></span><?php endif; ?>
      </div>
      <ul class="seat-legend">
        <?php foreach ($ss as $i => $gc_s): ?><li><i class="dot sc-<?php echo (int)($i % 8); ?>"></i><span translate="no"><?php echo esc_html( $gc_s['name'] ); ?></span> <b><?php echo (int)$gc_s['capacity']; ?></b></li><?php endforeach; ?>
      </ul>
    <?php else: ?>
      <p class="small muted vc-nosec">No sections. Add them to sell Floor, Balcony and so on separately.</p>
    <?php endif; ?>
    <div class="vc-meta small">
      <a href="/admin/events?venue=<?php echo (int)$r['id']; ?>"><?php echo wp_kses( icon('calendar'), allowed_html() ); ?> <?php echo esc_html( (int)$r['upcoming'] . ' upcoming' . ((int)$r['past'] ? ', ' . (int)$r['past'] . ' past' : '') ); ?></a>
      <?php if ($r['next_at']): ?><span><?php echo wp_kses( icon('clock'), allowed_html() ); ?> <?php echo esc_html( 'Next ' . fmt_date($r['next_at']) ); ?></span><?php endif; ?>
    </div>
    <footer class="vc-actions">
      <a class="btn btn-sm" href="/admin/venues?id=<?php echo (int)$r['id']; ?>">Edit</a>
      <?php if ($r['is_active']): ?><a class="btn btn-sm" href="/admin/events/new?venue=<?php echo (int)$r['id']; ?>"><?php echo wp_kses( icon('plus'), allowed_html() ); ?> Event here</a><?php endif; ?>
      <?php if ($r['map_url']): ?><a class="btn btn-sm btn-ghost" href="<?php echo esc_url( $r['map_url'] ); ?>" target="_blank" rel="noopener" aria-label="Open map"><?php echo wp_kses( icon('external'), allowed_html() ); ?> Map</a><?php endif; ?>
    </footer>
  </article>
  <?php endforeach; ?>
  <?php if ($q === ''): ?>
  <a class="venue-card venue-add" href="/admin/venues?new=1">
    <span class="vc-ic"><?php echo wp_kses( icon('plus'), allowed_html() ); ?></span>
    <strong>Add a venue</strong>
    <span class="small muted">Name, address, seats and sections.</span>
  </a>
  <?php elseif (!$show): ?>
  <div class="empty">No venue matches "<?php echo esc_attr( $q ); ?>".</div>
  <?php endif; ?>
</div>
