<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<div class="page-head"><div><h1>Check-in</h1><p>Choose the event at your door. The scanner works on any phone with a camera.</p></div></div>
<?php if (!$rows): ?><div class="empty">No published events today or coming up.</div><?php endif; ?>
<div class="grid-cards">
  <?php foreach ($rows as $r): $c = checkin_counts((int)$r['id']); ?>
    <a class="card stack-sm" href="/admin/checkin/<?php echo (int)$r['id']; ?>">
      <strong class="lead"><?php echo esc_html( $r['title'] ); ?></strong>
      <span class="small muted"><?php echo esc_html( fmt_dt($r['starts_at'], $r) ); ?><?php echo $r['venue_name'] ? ' · ' . esc_html($r['venue_name']) : ''; ?></span>
      <span class="small"><?php echo (int)$c['done']; ?> of <?php echo (int)$c['total']; ?> checked in</span>
      <?php $pct = $c['total'] ? (int)floor($c['done'] * 100 / $c['total']) : 0; ?><span class="progress" role="img" aria-label="<?php echo esc_attr( $pct . '%' ); ?>"><span class="pg-<?php echo (int)(round($pct / 5) * 5); ?>"></span></span>
      <span class="btn btn-primary mt-8"><?php echo wp_kses( icon('scan'), allowed_html() ); ?> Open scanner</span>
    </a>
  <?php endforeach; ?>
</div>
