<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<div class="page-head"><div><h1>Audit log</h1><p>Sign-ins and admin actions, newest first. Kept permanently in the database.</p></div></div>
<div class="chip-bar">
  <?php echo wp_kses( filter_chips('kind', $kind, ['' => ['Everything', null], 'login' => ['Sign-ins', null], 'orders' => ['Bookings', null], 'events' => ['Events', null], 'settings' => ['Settings', null], 'users' => ['Staff', null], 'audience' => ['Audience', null]], array_filter(['q' => $q]), 'Filter the log'), allowed_html() ); ?>
  <form method="get" class="log-search" role="search"><?php if ($kind !== ''): ?><input type="hidden" name="kind" value="<?php echo esc_attr( $kind ); ?>"><?php endif; ?><label class="sr-only" for="log-q">Search the log</label><input id="log-q" type="search" name="q" value="<?php echo esc_attr( $q ); ?>" placeholder="Search actions, details or people"></form>
</div>
<section class="card card-flush">
  <div class="table-wrap"><table class="table">
    <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Item</th><th>Details</th><th>IP</th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td class="small nowrap" title="<?php echo esc_attr( fmt_dt($r['created_at']) ); ?>"><?php echo esc_html( fmt_short($r['created_at']) ); ?></td>
        <td class="small"><?php echo esc_html( $r['email'] ?? 'System' ); ?></td>
        <td class="small strong"><?php echo esc_html( $r['action'] ); ?></td>
        <td class="small"><?php if ($r['entity'] === 'order' && $r['entity_id']): ?><a href="/admin/orders/<?php echo (int)$r['entity_id']; ?>">Booking <?php echo (int)$r['entity_id']; ?></a><?php elseif ($r['entity'] === 'event' && $r['entity_id']): ?><a href="/admin/events/<?php echo (int)$r['entity_id']; ?>">Event <?php echo (int)$r['entity_id']; ?></a><?php else: ?><?php echo esc_html( trim(($r['entity'] ?? '') . ' ' . ($r['entity_id'] ?? '')) ); ?><?php endif; ?></td>
        <td class="tiny mono"><?php echo esc_html( mb_substr((string)$r['details'], 0, 160) ); ?></td>
        <td class="tiny"><?php echo esc_html( $r['ip'] ); ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <div class="card-body"><?php echo wp_kses( paginate($total, 50, $page, array_filter(['kind' => $kind, 'q' => $q])), allowed_html() ); ?></div>
</section>
