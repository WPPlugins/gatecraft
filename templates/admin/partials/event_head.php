<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
$gc_tabs = (array)apply_filters('gatecraft_event_tabs', ['details' => ['Details', ''], 'tickets' => ['Tickets and prices', '/tickets'],
         'discounts' => ['Discounts', '/discounts'], 'announcements' => ['Announcements', '/announcements'], 'sponsors' => ['Sponsors', '/sponsors'], 'emails' => ['Emails', '/emails'], 'backup' => ['Backup', '/backup'], 'attendees' => ['Attendees', '/attendees']], $ev);
// Sections with their own views and a ⋯ menu for occasional jobs, as in the Business Edition (includes/eventnav.php).
$gc_nav = event_nav($ev, $gc_tabs, $tab);
$gc_cur = $gc_nav['active'] ? $gc_nav['sections'][$gc_nav['active']] : null;
$id = (int)$ev['id'];
$cats = (int)qv('SELECT COUNT(*) FROM {ticket_categories} WHERE event_id = ? AND is_active = 1', [$id]);
$paidN = (int)qv("SELECT COUNT(*) FROM {orders} WHERE event_id = ? AND status = 'paid'", [$id]);
$liveN = isset($gc_tabs['announcements']) ? count(live_announcements($id)) : 0;
$steps = $ev['status'] === 'draft' ? [
    ['Details and date', true, '/admin/events/' . $id],
    ['Venue', !empty($ev['venue_id']), '/admin/events/' . $id . '#f_venue_id'],
    ['At least one ticket category', $cats > 0, '/admin/events/' . $id . '/tickets'],
    ['Cover image (optional)', !empty($ev['cover_image']), '/admin/events/' . $id . '#cover'],
] : [];
$ready = $steps && !empty($ev['venue_id']) && $cats > 0;
$gc_menu_icons = ['duplicate' => 'copy', 'backup' => 'download', 'repeat' => 'calendar'];
?>
<div class="page-head ev-head">
  <div>
    <a class="back" href="/admin/events"><?php echo wp_kses( icon('arrow-left'), allowed_html() ); ?> Events</a>
    <h1 class="mt-8" translate="no"><?php echo esc_html( $ev['title'] ); ?></h1>
    <div class="row small muted mt-8"><?php echo wp_kses( badge($ev['status']), allowed_html() ); ?> <?php echo esc_html( fmt_dt($ev['starts_at'], $ev) ); ?><?php echo !empty($ev['venue_name']) ? ' · ' . esc_html($ev['venue_name']) : ''; ?></div>
  </div>
  <div class="row ev-head-actions">
    <a class="btn" href="/e/<?php echo esc_attr( $ev['slug'] ); ?>" target="_blank"><?php echo wp_kses( icon('external'), allowed_html() ); ?> <?php echo esc_html( $ev['status'] === 'published' ? 'View page' : 'Preview' ); ?></a>
    <a class="btn" href="/admin/checkin/<?php echo (int)$id; ?>"><?php echo wp_kses( icon('scan'), allowed_html() ); ?> Check-in</a>
    <details class="ev-more">
      <summary class="btn" aria-label="More actions"><?php echo wp_kses( icon('dots'), allowed_html() ); ?></summary>
      <div class="ev-more-menu" role="menu">
        <?php if (can('reports')): ?><a role="menuitem" href="/admin/reports?event=<?php echo (int)$id; ?>"><?php echo wp_kses( icon('chart'), allowed_html() ); ?> Report</a><?php endif; ?>
        <a role="menuitem" href="/admin/orders?event=<?php echo (int)$id; ?>"><?php echo wp_kses( icon('cart'), allowed_html() ); ?> All bookings<?php if ($paidN): ?> <span class="tab-count"><?php echo (int)$paidN; ?></span><?php endif; ?></a>
        <?php foreach ($gc_nav['menu'] as $k => [$label, $href]): ?><a role="menuitem" href="<?php echo esc_attr( $href ); ?>"<?php echo $tab === $k ? ' aria-current="page"' : ''; ?>><?php echo wp_kses( icon($gc_menu_icons[$k] ?? 'file'), allowed_html() ); ?> <?php echo esc_html( $label ); ?></a><?php endforeach; ?>
      </div>
    </details>
  </div>
</div>
<?php if ($steps): $done = count(array_filter($steps, fn($x) => $x[1])); ?>
<section class="card setup-steps" aria-label="Before you publish">
  <div class="row-between"><h2>Before you publish</h2><span class="small muted"><?php echo esc_html( $done . ' of ' . count($steps) . ' done' ); ?></span></div>
  <ol>
    <?php foreach ($steps as [$label, $ok, $href]): ?><li class="<?php echo $ok ? 'ok' : ''; ?>"><a href="<?php echo esc_url( $href ); ?>"><?php echo wp_kses( icon($ok ? 'check' : 'info'), allowed_html() ); ?><span><?php echo esc_html( $label ); ?></span></a></li><?php endforeach; ?>
    <li class="setup-go"><?php if ($ready): ?><form method="post" action="/admin/events/<?php echo (int)$id; ?>/publish" class="inline-form" data-confirm="The event page goes live and tickets go on sale." data-confirm-title="Publish this event?" data-confirm-ok="Publish" data-confirm-tone="ok"><?php echo wp_kses( csrf_field(), allowed_html() ); ?><button class="btn btn-save btn-sm" type="submit">Publish now</button></form><?php else: ?><span class="small muted">Publish once the venue and a ticket category are set.</span><?php endif; ?></li>
  </ol>
</section>
<?php endif; ?>
<nav class="ev-nav tabs-scroll" aria-label="Event sections">
  <?php foreach ($gc_nav['sections'] as $k => $s): $on = $gc_nav['active'] === $k; ?>
  <a class="ev-nav-i<?php echo $on ? ' on' : ''; ?>" href="<?php echo esc_attr( $s['href'] ); ?>"<?php echo $on ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $s['label'] ); ?><?php if ($k === 'tickets' && !$cats): ?> <span class="tab-dot" title="No ticket categories yet"></span><?php endif; ?><?php if ($k === 'messages' && $liveN): ?> <span class="tab-count" title="Announcements showing now"><?php echo (int)$liveN; ?></span><?php endif; ?></a>
  <?php endforeach; ?>
</nav>
<?php if ($gc_cur && (count($gc_cur['views']) > 1 || $gc_nav['active'] === 'guests')): ?>
<div class="ev-sub">
  <?php if (count($gc_cur['views']) > 1): ?>
  <nav class="ev-sub-nav tabs-scroll" aria-label="<?php echo esc_attr( $gc_cur['label'] ); ?>">
    <?php foreach ($gc_cur['views'] as $k => [$label, $href]): ?><a class="ev-sub-i<?php echo $tab === $k ? ' on' : ''; ?>" href="<?php echo esc_attr( $href ); ?>"<?php echo $tab === $k ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?></a><?php endforeach; ?>
  </nav>
  <?php endif; ?>
  <?php if ($gc_nav['active'] === 'guests'): ?>
  <div class="row ev-sub-actions"><a class="btn btn-sm" href="/admin/orders?event=<?php echo (int)$id; ?>"><?php echo wp_kses( icon('cart'), allowed_html() ); ?> All bookings</a> <a class="btn btn-sm btn-save" href="/admin/orders/new?event=<?php echo (int)$id; ?>"><?php echo wp_kses( icon('plus'), allowed_html() ); ?> Add guest</a></div>
  <?php endif; ?>
</div>
<?php endif; ?>
