<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<div class="page-head">
  <div><h1>Dashboard</h1><p>Last 30 days, as of <?php echo esc_html( fmt_dt(now()) ); ?>.</p></div>
  <?php if (can('events')): ?><a class="btn btn-save" href="/admin/events/new"><?php echo wp_kses( icon('plus'), allowed_html() ); ?> New event</a><?php endif; ?>
</div>
<?php slot('dashboard_top'); ?>

<section class="kpis">
  <a class="kpi" href="/admin/reports"><div class="k">Revenue, last 30 days</div><div class="v"><?php echo esc_html( money((int)$kpi['revenue'], site_currency()) ); ?></div><div class="s"><?php echo esc_html( plural((int)$kpi['orders'], 'paid booking') ); ?><?php echo !empty($kpi['other']) ? esc_html(' · ' . implode(' + ', array_map(fn($c, $v) => money((int)$v, (string)$c), array_keys($kpi['other']), $kpi['other']))) : ''; ?></div></a>
  <a class="kpi" href="/admin/events"><div class="k">Tickets for upcoming events</div><div class="v"><?php echo esc_html( number_format($tickets) ); ?></div><div class="s">Issued and valid</div></a>
  <a class="kpi" href="/admin/events"><div class="k">Upcoming events</div><div class="v"><?php echo esc_html( $upcoming ); ?></div><div class="s">Published and on sale</div></a>
  <a class="kpi" href="/admin/orders?status=pending_payment"><div class="k">Awaiting payment</div><div class="v"><?php echo esc_html( $pending ); ?></div><div class="s">Seats on hold</div></a>
</section>

<section class="split">
  <div class="card main">
    <div class="row-between"><h2>Tickets sold per day</h2><span class="small muted">Last 14 days</span></div>
    <?php echo wp_kses( bar_chart_svg($daily, 'tickets', 'Tickets sold per day over the last 14 days', fn($v) => (string)$v), allowed_html() ); ?>
  </div>
  <div class="side stack">
    <?php slot('dashboard_side'); ?>
    <div class="card stack-sm">
      <div class="row-between"><h2>Payments to confirm</h2><a class="small strong" href="/admin/orders?status=pending_payment">Open all</a></div>
      <?php if (!$queue): ?><p class="muted small">Nothing waiting. Bookings paid by bank transfer, PayPay, cash and other offline methods appear here until you confirm the payment.</p><?php endif; ?>
      <?php foreach ($queue as $r): ?>
        <a class="list-item" href="/admin/orders/<?php echo (int)$r['id']; ?>">
          <span class="row-between"><strong><?php echo esc_html( $r['buyer_name'] ); ?></strong><span class="small strong"><?php echo esc_html( money((int)$r['total'], $r['currency']) ); ?></span></span>
          <span class="small muted"><?php echo esc_html( payment_label($r) ); ?> · <?php echo esc_html( plural((int)$r['qty'], 'ticket') ); ?> · <?php echo esc_html( $r['event_title'] ); ?></span>
        </a>
      <?php endforeach; ?>
    </div>
  </div>
</section>

<section class="card card-flush">
  <div class="card-head"><h2>Upcoming events</h2><a class="small strong" href="/admin/events">Manage events</a></div>
  <?php if (!$events): ?><div class="card-body muted">No upcoming events. <a href="/admin/events/new">Create one</a>.</div><?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Event</th><th>Date</th><th>Venue</th><th>Sold or held</th><th class="num">Revenue</th><th>Status</th></tr></thead>
    <tbody>
    <?php foreach ($events as $ev): $pct = $ev['cap'] ? min(100, round($ev['sold'] * 100 / $ev['cap'])) : 0; ?>
      <tr>
        <td><a class="rowlink" href="/admin/events/<?php echo (int)$ev['id']; ?>"><?php echo esc_html( $ev['title'] ); ?></a></td>
        <td><?php echo esc_html( fmt_dt($ev['starts_at'], $ev) ); ?></td>
        <td><?php echo esc_html( $ev['venue_name'] ?? '' ); ?></td>
        <td><div class="small"><?php echo (int)$ev['sold']; ?><?php echo esc_html( $ev['cap'] ? ' of ' . (int)$ev['cap'] : '' ); ?></div><div class="meter<?php echo $pct >= 100 ? ' full' : ''; ?>"><span data-width="<?php echo esc_attr( $pct ); ?>"></span></div></td>
        <td class="num"><?php echo esc_html( money($ev['revenue'], event_currency($ev)) ); ?></td>
        <td><?php echo wp_kses( badge($ev['status']), allowed_html() ); ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
