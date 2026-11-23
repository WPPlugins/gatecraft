<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
$evOpts = ['' => 'All events'];
foreach ($events as $x) $evOpts[$x['id']] = $x['title'];
$stOpts = ['' => 'Any status'];
foreach (array_merge(feature('approvals') ? ['awaiting_approval'] : [], ['pending_payment', 'paid'], feature('approvals') ? ['rejected'] : [], ['cancelled', 'expired', 'refunded']) as $gc_s) $stOpts[$gc_s] = status_label($gc_s);
$typeOpts = ['' => 'Any type', 'online' => 'Booked online', 'comp' => 'Guest list', 'door' => 'Sold at the door', 'imported' => 'Imported'];
$qs = http_build_query(array_filter(['event' => $f['event'] ?: null, 'status' => $f['status'], 'type' => $f['type'], 'q' => $f['q'], 'from' => $f['from'], 'to' => $f['to']]));
?>
<div class="page-head">
  <div><h1>Bookings</h1><p><?php echo esc_html( $total === 1 ? "1 matching booking." : number_format($total) . " matching bookings." ); ?></p></div>
  <div class="row">
    <?php if (in_array('xlsx', (array)apply_filters('gatecraft_export_formats', []), true)): ?>
    <a class="btn" href="/admin/export/orders?<?php echo esc_attr( $qs . ($qs ? '&' : '') . 'format=xlsx' . '&_wpnonce=' . wp_create_nonce('gatecraft_export') ); ?>"><?php echo wp_kses( icon('download'), allowed_html() ); ?> Excel</a>
    <?php endif; ?>
    <a class="btn" href="/admin/export/orders?<?php echo esc_attr( $qs . ($qs ? '&' : '') . 'format=csv' . '&_wpnonce=' . wp_create_nonce('gatecraft_export') ); ?>"><?php echo wp_kses( icon('download'), allowed_html() ); ?> CSV</a>
    <a class="btn btn-save" href="/admin/orders/new<?php echo $f['event'] ? '?event=' . (int)$f['event'] : ''; ?>"><?php echo wp_kses( icon('plus'), allowed_html() ); ?> New booking</a>
  </div>
</div>
<?php
$chips = ['' => ['All', array_sum(array_map('intval', $byStatus))]];
foreach (array_keys($stOpts) as $gc_s) if ($gc_s !== '' && (!empty($byStatus[$gc_s]) || in_array($gc_s, ['paid', 'pending_payment'], true) || ($gc_s === 'awaiting_approval' && feature('approvals')))) $chips[$gc_s] = [status_label($gc_s), (int)($byStatus[$gc_s] ?? 0)];
echo wp_kses( filter_chips('status', $f['status'], $chips, array_filter(['event' => $f['event'] ?: null, 'type' => $f['type'], 'q' => $f['q'], 'from' => $f['from'], 'to' => $f['to']]), 'Booking status'), allowed_html() );
?>
<form class="card filters" method="get" data-autosubmit>
  <?php echo wp_kses( field('search', 'q', 'Search', $f['q'], ['placeholder' => 'Reference, name or email']), allowed_html() ); ?>
  <?php echo wp_kses( field('select', 'event', 'Event', $f['event'] ?: '', ['options' => $evOpts]), allowed_html() ); ?>
  <?php echo wp_kses( field('select', 'type', 'Type', $f['type'], ['options' => $typeOpts]), allowed_html() ); ?>
  <?php if ($f['status'] !== ''): ?><input type="hidden" name="status" value="<?php echo esc_attr( $f['status'] ); ?>"><?php endif; ?>
  <?php echo wp_kses( field('date', 'from', 'From', $f['from']), allowed_html() ); ?>
  <?php echo wp_kses( field('date', 'to', 'To', $f['to']), allowed_html() ); ?>
  <button class="btn btn-primary" type="submit">Filter</button>
  <?php if ($f['q'] || $f['event'] || $f['type'] || $f['from'] || $f['to'] || $f['status']): ?><a class="btn btn-ghost" href="?">Clear</a><?php endif; ?>
</form>
<section class="card card-flush">
  <?php if (!$rows): ?><div class="card-body muted">No bookings found.</div><?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Reference</th><th>Buyer</th><th>Event</th><th>Tickets</th><th class="num">Total</th><th>Payment</th><th>Status</th><th>Created</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr data-href="/admin/orders/<?php echo (int)$r['id']; ?>">
        <td><a class="rowlink mono" href="/admin/orders/<?php echo (int)$r['id']; ?>"><?php echo esc_html( $r['reference'] ); ?></a></td>
        <td><?php echo esc_html( $r['buyer_name'] ); ?><div class="tiny muted"><?php echo esc_html( $r['buyer_email'] ); ?></div></td>
        <td class="small"><?php echo esc_html( $r['event_title'] ); ?></td>
        <td><?php echo (int)$r['qty']; ?></td>
        <td class="num"><?php echo (int)$r['total'] > 0 ? esc_html(money((int)$r['total'], $r['currency'])) : 'Free'; ?></td>
        <td><?php echo wp_kses( payment_chip($r), allowed_html() ); ?></td>
        <td><?php echo wp_kses( order_badge($r), allowed_html() ); ?></td>
        <td class="small nowrap" title="<?php echo esc_attr( fmt_dt($r['created_at']) ); ?>"><?php echo esc_html( fmt_short($r['created_at']) ); ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php echo wp_kses( paginate($total, 50, $page, array_filter(['event' => $f['event'] ?: null, 'status' => $f['status'], 'q' => $f['q'], 'from' => $f['from'], 'to' => $f['to']])), allowed_html() ); ?>
  <?php endif; ?>
</section>
