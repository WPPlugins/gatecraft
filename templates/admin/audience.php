<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php /** @var string $q @var array $rows @var int $total @var int $page @var array $stats */ ?>
<div class="page-head">
  <div><h1>Audience</h1><p>People who agreed to hear from you when they booked, with the wording they agreed to and when. Unsubscribe links in your emails keep working.</p></div>
</div>

<section class="kpis aud-kpis">
  <div class="kpi"><div class="k">Subscribed</div><div class="v"><?php echo esc_html( number_format($stats['subscribed']) ); ?></div><div class="s">Agreed to hear from you</div></div>
  <div class="kpi"><div class="k">New in 30 days</div><div class="v"><?php echo esc_html( number_format($stats['recent']) ); ?></div></div>
  <div class="kpi"><div class="k">Unsubscribed</div><div class="v"><?php echo esc_html( number_format($stats['unsubscribed']) ); ?></div></div>
</section>

<form class="card aud-filters" method="get">
  <div class="row">
    <?php echo wp_kses( field('search', 'q', 'Search', $q, ['placeholder' => 'Name or email']), allowed_html() ); ?>
    <button class="btn btn-primary" type="submit">Search</button>
    <?php if ($q !== ''): ?><a class="btn btn-ghost" href="/admin/audience">Clear</a><?php endif; ?>
  </div>
</form>

<section class="card card-flush">
  <div class="card-head"><strong><?php echo esc_html( $total === 1 ? '1 person' : number_format($total) . ' people' ); ?></strong></div>
  <?php if (!$rows): ?>
    <div class="card-body empty"><?php echo esc_html( $q === '' ? 'Nobody yet. Buyers who agree at checkout appear here.' : 'Nobody matches this search.' ); ?></div>
  <?php else: ?>
  <div class="table-wrap"><table class="table aud-table">
    <thead><tr><th>Person</th><th class="num">Bookings</th><th class="num">Spent</th><th>Last booking</th><th>Joined</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $c): ?>
      <tr>
        <td><span class="strong" translate="no"><?php echo esc_html( $c['name'] ?: $c['email'] ); ?></span>
          <?php if ($c['status'] === 'unsubscribed'): ?> <span class="badge badge-grey"><?php echo esc_html( $c['unsubscribed_at'] === null ? 'Not subscribed' : 'Unsubscribed' ); ?></span><?php endif; ?>
          <div class="tiny muted" translate="no"><?php echo esc_html( $c['name'] ? $c['email'] : 'No name yet' ); ?><?php echo $c['language'] ? ' · ' . esc_html( strtoupper($c['language']) ) : ''; ?></div></td>
        <td class="num"><?php echo (int)$c['orders_count']; ?><span class="tiny muted"> · <?php echo esc_html( plural((int)$c['tickets_count'], 'ticket') ); ?></span></td>
        <td class="num"><?php echo esc_html( money((int)$c['total_spent'], site_currency()) ); ?></td>
        <td class="small"><?php echo esc_html( $c['last_order_at'] ? fmt_date($c['last_order_at']) : '-' ); ?></td>
        <td class="small"><?php echo esc_html( fmt_date($c['created_at']) ); ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <div class="card-body"><?php echo wp_kses( paginate($total, 50, $page, $q !== '' ? ['q' => $q] : []), allowed_html() ); ?></div>
  <?php endif; ?>
</section>
<p class="small muted">Gatecraft Pro adds filters, saved lists, tags, export, adding people who agreed elsewhere, and emails to the list.</p>
