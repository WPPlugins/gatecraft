<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
$evOpts = ['' => 'All events'];
foreach ($events as $x) $evOpts[$x['id']] = $x['title'] . ' (' . fmt_date($x['starts_at'], $x) . ')';
$multiCur = !$ev && count($currencies ?? []) > 1;
$qs = http_build_query(array_filter(['event' => $ev['id'] ?? null, 'from' => $from, 'to' => $to, 'cur' => $multiCur ? $cur : null]));
$x = fn(string $kind, string $fmt) => '/admin/export/' . $kind . '?' . $qs . ($qs ? '&' : '') . 'format=' . $fmt . '&_wpnonce=' . wp_create_nonce('gatecraft_export');
$gc_s = $summary;
$xlsx = in_array('xlsx', (array)apply_filters('gatecraft_export_formats', []), true);
?>
<div class="page-head"><div><h1>Reports and exports</h1><p><?php echo $ev ? esc_html($ev['title']) : 'All events'; ?><?php echo $from || $to ? ' · bookings placed ' . esc_html(($from ? fmt_date($from) : 'start') . ' to ' . ($to ? fmt_date($to) : 'today')) : ''; ?></p></div></div>
<form class="card filters" method="get">
  <?php echo wp_kses( field('select', 'event', 'Event', $ev['id'] ?? '', ['options' => $evOpts]), allowed_html() ); ?>
  <?php echo wp_kses( field('date', 'from', 'From', $from ?? ''), allowed_html() ); ?>
  <?php echo wp_kses( field('date', 'to', 'To', $to ?? ''), allowed_html() ); ?>
  <?php if ($multiCur): $co = []; foreach ($currencies as $c => $n) $co[$c] = $c . ' (' . plural((int)$n, 'booking') . ')'; ?>
  <?php echo wp_kses( field('select', 'cur', 'Currency', $cur, ['options' => $co, 'help' => 'Amounts in different currencies are reported separately.']), allowed_html() ); ?>
  <?php endif; ?>
  <button class="btn btn-primary" type="submit">Apply</button>
</form>

<section class="kpis kpis-compact">
  <div class="kpi"><div class="k">Net revenue</div><div class="v"><?php echo esc_html( money($gc_s['revenue']) ); ?></div><div class="s">Confirmed bookings</div></div>
  <div class="kpi"><div class="k">Discounts given</div><div class="v"><?php echo esc_html( money($gc_s['discounts']) ); ?></div><div class="s">Gross <?php echo esc_html( money($gc_s['gross']) ); ?></div></div>
  <div class="kpi"><div class="k">Tickets issued</div><div class="v"><?php echo esc_html( number_format($gc_s['tickets']) ); ?></div><div class="s"><?php echo esc_html( plural($gc_s['paid_orders'], 'order') ); ?><?php if ($gc_s['comp_tickets']): ?><br><?php echo esc_html( $gc_s['comp_tickets'] . ' on the guest list' ); ?><?php endif; ?><?php if ($gc_s['door_tickets']): ?><br><?php echo esc_html( $gc_s['door_tickets'] . ' sold at the door' ); ?><?php endif; ?></div></div>
  <div class="kpi"><div class="k">Average booking</div><div class="v"><?php echo esc_html( money($gc_s['avg_order']) ); ?></div></div>
  <?php if ($gc_s['tax'] > 0 || setting('tax_mode') !== 'none'): ?><div class="kpi"><div class="k">Tax collected</div><div class="v"><?php echo esc_html( money($gc_s['tax']) ); ?></div><div class="s">Included in net revenue</div></div><?php endif; ?>
  <div class="kpi"><div class="k">Refunded</div><div class="v"><?php echo esc_html( money($gc_s['refunded']) ); ?></div></div>
  <?php if (feature('approvals') || $gc_s['awaiting_approval']): ?>
  <div class="kpi"><div class="k">Open requests</div><div class="v"><?php echo esc_html( $gc_s['awaiting_approval'] + $gc_s['pending_payment'] ); ?></div><div class="s"><?php echo esc_html( $gc_s['awaiting_approval'] ); ?> approval, <?php echo esc_html( $gc_s['pending_payment'] ); ?> payment</div></div>
  <?php else: ?>
  <div class="kpi"><div class="k">Awaiting payment</div><div class="v"><?php echo esc_html( $gc_s['pending_payment'] ); ?></div><div class="s">Reserved, not yet paid</div></div>
  <?php endif; ?>
</section>

<section class="card">
  <div class="row-between"><h2>Revenue per day</h2><span class="small muted">Last 30 days, by payment date</span></div>
  <?php echo wp_kses( bar_chart_svg($daily, 'revenue', 'Revenue per day over the last 30 days', fn($v) => money((int)$v)), allowed_html() ); ?>
</section>

<div class="split">
  <div class="main stack">
    <?php if ($ev): ?>
    <section class="card card-flush">
      <div class="card-head"><h2>Sales by category</h2></div>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Category</th><th class="num">Price</th><th>Sold</th><th>Held</th><th class="num">Gross</th></tr></thead>
        <tbody>
        <?php foreach ($types as $t): ?>
          <tr><td class="strong"><?php echo esc_html( $t['category'] ); ?></td><td class="num"><?php echo (int)$t['price'] > 0 ? esc_html(money((int)$t['price'])) : 'Free'; ?></td>
            <td><?php echo (int)$t['sold']; ?> / <?php echo (int)$t['capacity']; ?></td><td><?php echo (int)$t['held']; ?></td><td class="num"><?php echo esc_html( money((int)$t['gross']) ); ?></td></tr>
        <?php endforeach; ?>
        <?php if (!$types): ?><tr><td colspan="5" class="muted">No ticket categories yet.</td></tr><?php endif; ?>
        </tbody>
      </table></div>
    </section>
    <?php endif; ?>
    <?php slot('reports_main', ['ev' => $ev, 'from' => $from, 'to' => $to]); ?>
  </div>
  <div class="side stack">
    <section class="card stack">
      <h2>Export</h2>
      <?php foreach ([['attendees', 'Attendee list', 'One row per ticket: code, category, buyer, answers and check-in time.', (bool)$ev],
                      ['orders', 'Bookings', 'One row per booking with status, discount, payment method and dates.', true],
                      ['sales', $xlsx ? 'Sales workbook' : 'Sales summary', $xlsx ? 'Summary, sales by category, daily sales and discounts. CSV contains the summary only.' : 'Revenue, tickets, discounts and refunds for the period.', true]] as [$k, $l, $d, $ok]): ?>
        <div class="stack-sm divider-top">
          <div><strong><?php echo esc_html( $l ); ?></strong><p class="small muted"><?php echo esc_html( $d ); ?></p></div>
          <?php if ($ok): ?><div class="row"><?php if ($xlsx): ?><a class="btn btn-sm" href="<?php echo esc_url( $x($k, 'xlsx') ); ?>"><?php echo wp_kses( icon('download'), allowed_html() ); ?> Excel (.xlsx)</a><?php endif; ?><a class="btn btn-sm" href="<?php echo esc_url( $x($k, 'csv') ); ?>"><?php echo wp_kses( icon('download'), allowed_html() ); ?> CSV</a></div>
          <?php else: ?><p class="small muted">Choose an event first.</p><?php endif; ?>
        </div>
      <?php endforeach; ?>
    </section>
    <?php if ($checkin): ?>
    <section class="card stack-sm">
      <h2>Check-in</h2>
      <?php $pct = $checkin['total'] ? round($checkin['done'] * 100 / $checkin['total']) : 0; ?>
      <div class="meter"><span data-width="<?php echo esc_attr( $pct ); ?>"></span></div>
      <p class="small"><?php echo (int)$checkin['done']; ?> of <?php echo (int)$checkin['total']; ?> checked in (<?php echo esc_html( $pct ); ?>%)</p>
      <p class="small muted">Scans: <?php echo esc_html( (int)($scans['ok'] ?? 0) ); ?> valid, <?php echo esc_html( (int)($scans['duplicate'] ?? 0) ); ?> repeat, <?php echo esc_html( (int)(($scans['invalid'] ?? 0) + ($scans['void'] ?? 0) + ($scans['wrong_event'] ?? 0)) ); ?> rejected.</p>
    </section>
    <?php endif; ?>
  </div>
</div>
