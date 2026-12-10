<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<section class="wrap page stack-lg">
  <?php include_template('partials/flashes'); ?>
  <div class="row-between">
    <div><h1>My tickets</h1><p class="muted"><?php echo esc_html( $u['email'] ); ?></p><?php $langMenu = language_menu(true); if ($langMenu !== ''): ?><div class="lang-pref small"><span class="muted">Language</span> <?php echo wp_kses( $langMenu, allowed_html() ); ?></div><?php endif; ?></div>
    <?php if (is_staff($u)): ?><a class="btn" href="/account/security"><?php echo wp_kses( icon('shield'), allowed_html() ); ?> Account security</a><?php endif; ?>
    <?php if ($u['customer_id']): ?><form method="post" action="/logout/everywhere" class="inline-form"><?php echo wp_kses( csrf_field(), allowed_html() ); ?><button class="btn" type="submit">Sign out everywhere</button></form><?php endif; ?>
  </div>
  <?php foreach (['Upcoming' => $upcoming, 'Past' => $past] as $label => $list): ?>
    <section class="stack">
      <h2><?php echo esc_html( $label ); ?></h2>
      <?php if (!$list): ?>
        <div class="empty"><?php if ($label === 'Upcoming'): ?>No upcoming tickets yet. <a href="/">Browse events</a>.<?php else: ?>Nothing here yet.<?php endif; ?></div>
      <?php else: ?>
        <div class="card card-flush"><div class="table-wrap"><table class="table">
          <thead><tr><th>Event</th><th>Date</th><th>Tickets</th><th>Status</th><th></th></tr></thead>
          <tbody>
          <?php foreach ($list as $o): ?>
            <tr>
              <td><a class="rowlink" href="/order/<?php echo esc_attr( $o['public_token'] ); ?>"><?php echo esc_html( $o['event_title'] ); ?></a><div class="tiny muted"><?php echo esc_html( implode(', ', array_filter([$o['venue_name'], $o['venue_city']])) ); ?></div></td>
              <td><?php echo esc_html( fmt_dt($o['starts_at'], $o) ); ?></td>
              <td><?php echo (int)$o['ticket_count']; ?></td>
              <td><?php echo wp_kses( order_badge($o), allowed_html() ); ?></td>
              <td class="num"><a class="btn btn-sm" href="/order/<?php echo esc_attr( $o['public_token'] ); ?>">Open</a></td>
            </tr>
          <?php endforeach; ?>
          </tbody>
        </table></div></div>
      <?php endif; ?>
    </section>
  <?php endforeach; ?>
</section>
