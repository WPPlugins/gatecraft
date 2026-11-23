<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php include_template('admin/partials/event_head', ['ev' => $ev, 'tab' => 'attendees']); ?>
<?php $pct = $sum['total'] ? (int)floor($sum['done'] * 100 / $sum['total']) : 0; ?>
<section class="kpis kpis-tight">
  <div class="kpi kpi-icon"><span class="kpi-ic ic-blue"><?php echo wp_kses( icon('ticket'), allowed_html() ); ?></span><div><div class="k">Valid tickets</div><div class="v"><?php echo (int)$sum['total']; ?></div><?php if ($sum['comp'] || $sum['door']): ?><div class="s"><?php echo esc_html( trim(($sum['comp'] ? $sum['comp'] . ' on the guest list' : '') . ($sum['comp'] && $sum['door'] ? ', ' : '') . ($sum['door'] ? $sum['door'] . ' sold at the door' : '')) ); ?></div><?php endif; ?></div></div>
  <div class="kpi kpi-icon"><span class="kpi-ic ic-green"><?php echo wp_kses( icon('scan'), allowed_html() ); ?></span><div class="grow"><div class="k">Checked in</div><div class="v"><?php echo (int)$sum['done']; ?> <span class="small muted"><?php echo esc_html( $pct . '%' ); ?></span></div><span class="progress"><span class="pg-<?php echo (int)(round($pct / 5) * 5); ?>"></span></span></div></div>
  <div class="kpi kpi-icon"><span class="kpi-ic ic-amber"><?php echo wp_kses( icon('clock'), allowed_html() ); ?></span><div><div class="k">Still to arrive</div><div class="v"><?php echo (int)($sum['total'] - $sum['done']); ?></div></div></div>
</section>
<form class="card filters" method="get">
  <?php echo wp_kses( field('search', 'q', 'Search', $q, ['placeholder' => 'Name, email, ticket code or booking reference']), allowed_html() ); ?>
  <button class="btn" type="submit">Search</button>
  <a class="btn" href="/admin/export/attendees?event=<?php echo (int)$ev['id']; ?>&amp;format=xlsx&amp;_wpnonce=<?php echo esc_attr( wp_create_nonce('gatecraft_export') ); ?>"><?php echo wp_kses( icon('download'), allowed_html() ); ?> Excel</a>
  <a class="btn" href="/admin/export/attendees?event=<?php echo (int)$ev['id']; ?>&amp;format=csv&amp;_wpnonce=<?php echo esc_attr( wp_create_nonce('gatecraft_export') ); ?>"><?php echo wp_kses( icon('download'), allowed_html() ); ?> CSV</a>
</form>
<section class="card card-flush">
  <?php if (!$rows): ?><div class="card-body muted">No tickets<?php echo esc_html( $q !== '' ? ' match your search' : ' issued yet' ); ?>.</div><?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Attendee</th><th>Ticket</th><th>Code</th><th>Booking</th><th>Check-in</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td><strong><?php echo esc_html( $r['holder_token'] ? ($r['holder_name'] ?: 'Ticket holder') : $r['buyer_name'] ); ?></strong><div class="tiny muted"><?php echo esc_html( $r['holder_token'] ? 'Transferred from ' . $r['buyer_name'] : $r['buyer_email'] ); ?></div></td>
        <td class="small"><?php echo esc_html( $r['category_name'] ); ?></td>
        <td class="mono small"><?php echo esc_html( format_code($r['code']) ); ?></td>
        <td><a href="/admin/orders/<?php echo (int)$r['order_id']; ?>" class="mono small"><?php echo esc_html( $r['reference'] ); ?></a></td>
        <td><?php echo wp_kses( $r['status'] !== 'valid' ? badge('void', 'Void') : ($r['checked_in_at'] ? badge('ok', 'In ' . fmt_time($r['checked_in_at'])) : '<span class="small muted">Not yet</span>'), allowed_html() ); ?></td>
        <td class="num"><?php if ($r['checked_in_at']): ?><form method="post" action="/admin/tickets/<?php echo (int)$r['id']; ?>/undo" class="inline-form" data-confirm="Undo the check-in for this ticket?"><?php echo wp_kses( csrf_field(), allowed_html() ); ?><input type="hidden" name="_return" value="/admin/events/<?php echo (int)$ev['id']; ?>/attendees"><button class="btn btn-sm" type="submit">Undo</button></form><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
