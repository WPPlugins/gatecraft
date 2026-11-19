<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
$gc_tabs = (array)apply_filters('gatecraft_event_tabs', ['details' => ['Details', ''], 'tickets' => ['Tickets and prices', '/tickets'],
         'discounts' => ['Discounts', '/discounts'], 'announcements' => ['Announcements', '/announcements'], 'sponsors' => ['Sponsors', '/sponsors'], 'emails' => ['Emails', '/emails'], 'backup' => ['Backup', '/backup'], 'attendees' => ['Attendees', '/attendees']], $ev);
// One row, in the order people work: set up and sell, then the page, then the rest. Add-on tabs go at the end.
$gc_order = ['details', 'tickets', 'questions', 'discounts', 'attendees', '|', 'design', 'announcements', 'sponsors', '|', 'emails', 'backup'];
$sorted = [];
foreach ($gc_order as $k) if ($k === '|' || isset($gc_tabs[$k])) $sorted[] = $k;
foreach (array_keys($gc_tabs) as $k) if (!in_array($k, $gc_order, true)) $sorted[] = $k;
$cats = (int)qv('SELECT COUNT(*) FROM {ticket_categories} WHERE event_id = ? AND is_active = 1', [$ev['id']]);
$paidN = (int)qv("SELECT COUNT(*) FROM {orders} WHERE event_id = ? AND status = 'paid'", [$ev['id']]);
$steps = $ev['status'] === 'draft' ? [
    ['Details and date', true, '/admin/events/' . (int)$ev['id']],
    ['Venue', !empty($ev['venue_id']), '/admin/events/' . (int)$ev['id'] . '#f_venue_id'],
    ['At least one ticket category', $cats > 0, '/admin/events/' . (int)$ev['id'] . '/tickets'],
    ['Cover image (optional)', !empty($ev['cover_image']), '/admin/events/' . (int)$ev['id'] . '#cover'],
] : [];
$ready = $steps && !empty($ev['venue_id']) && $cats > 0;
?>
<div class="page-head">
  <div>
    <a class="back" href="/admin/events"><?php echo wp_kses( icon('arrow-left'), allowed_html() ); ?> Events</a>
    <h1 class="mt-8"><?php echo esc_html( $ev['title'] ); ?></h1>
    <div class="row small muted mt-8"><?php echo wp_kses( badge($ev['status']), allowed_html() ); ?> <?php echo esc_html( fmt_dt($ev['starts_at'], $ev) ); ?><?php echo !empty($ev['venue_name']) ? ' · ' . esc_html($ev['venue_name']) : ''; ?></div>
  </div>
  <div class="row">
    <a class="btn" href="/e/<?php echo esc_attr( $ev['slug'] ); ?>" target="_blank"><?php echo wp_kses( icon('external'), allowed_html() ); ?> <?php echo esc_html( $ev['status'] === 'published' ? 'View public page' : 'Preview' ); ?></a>
    <a class="btn" href="/admin/orders?event=<?php echo (int)$ev['id']; ?>"><?php echo wp_kses( icon('cart'), allowed_html() ); ?> Bookings<?php if ($paidN): ?> <span class="tab-count"><?php echo (int)$paidN; ?></span><?php endif; ?></a>
    <a class="btn" href="/admin/orders/new?event=<?php echo (int)$ev['id']; ?>"><?php echo wp_kses( icon('plus'), allowed_html() ); ?> Add guest</a>
    <a class="btn" href="/admin/reports?event=<?php echo (int)$ev['id']; ?>"><?php echo wp_kses( icon('chart'), allowed_html() ); ?> Report</a>
    <a class="btn" href="/admin/checkin/<?php echo (int)$ev['id']; ?>"><?php echo wp_kses( icon('scan'), allowed_html() ); ?> Check-in</a>
    <a class="btn" href="/admin/events/<?php echo (int)$ev['id']; ?>/duplicate">Duplicate</a>
  </div>
</div>
<?php if ($steps): $done = count(array_filter($steps, fn($x) => $x[1])); ?>
<section class="card setup-steps" aria-label="Before you publish">
  <div class="row-between"><h2>Before you publish</h2><span class="small muted"><?php echo esc_html( $done . ' of ' . count($steps) . ' done' ); ?></span></div>
  <ol>
    <?php foreach ($steps as [$label, $ok, $href]): ?><li class="<?php echo $ok ? 'ok' : ''; ?>"><a href="<?php echo esc_url( $href ); ?>"><?php echo wp_kses( icon($ok ? 'check' : 'info'), allowed_html() ); ?><span><?php echo esc_html( $label ); ?></span></a></li><?php endforeach; ?>
    <li class="setup-go"><?php if ($ready): ?><form method="post" action="/admin/events/<?php echo (int)$ev['id']; ?>/publish" class="inline-form" data-confirm="The event page goes live and tickets go on sale." data-confirm-title="Publish this event?" data-confirm-ok="Publish" data-confirm-tone="ok"><?php echo wp_kses( csrf_field(), allowed_html() ); ?><button class="btn btn-save btn-sm" type="submit">Publish now</button></form><?php else: ?><span class="small muted">Publish once the venue and a ticket category are set.</span><?php endif; ?></li>
  </ol>
</section>
<?php endif; ?>
<nav class="tabs tabs-scroll" aria-label="Event sections">
  <?php foreach ($sorted as $k): if ($k === '|'): ?><span class="tab-sep" aria-hidden="true"></span><?php continue; endif; [$label, $suffix] = $gc_tabs[$k]; ?>
    <a class="tab<?php echo $tab === $k ? ' on' : ''; ?>" href="/admin/events/<?php echo esc_attr( (int)$ev['id'] . $suffix ); ?>"<?php echo $tab === $k ? ' aria-current="page"' : ''; ?>><?php echo esc_html( $label ); ?><?php if ($k === 'announcements' && ($liveN = count(live_announcements((int)$ev['id'])))): ?> <span class="tab-count"><?php echo (int)$liveN; ?></span><?php endif; ?><?php if ($k === 'tickets' && !$cats): ?> <span class="tab-dot" title="No ticket categories yet"></span><?php endif; ?></a>
  <?php endforeach; ?>
</nav>
