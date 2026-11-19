<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<div class="page-head">
  <div><h1>Events</h1><p>Create events, set up tickets and track sales.</p></div>
  <div class="row"><a class="btn" href="/admin/events/import">Import an event</a> <a class="btn btn-save" href="/admin/events/new"><?php echo wp_kses( icon('plus'), allowed_html() ); ?> New event</a></div>
</div>
<div class="chip-bar">
  <?php if ($venue): ?><a class="venue-filter" href="/admin/events?<?php echo esc_attr( http_build_query(array_filter(['when' => $when, 'status' => $status])) ); ?>" title="Show every venue"><?php echo wp_kses( icon('building'), allowed_html() ); ?> <span translate="no"><?php echo esc_html( $venue['name'] ); ?></span> <b aria-hidden="true">&times;</b></a><?php endif; ?>
  <?php echo wp_kses( filter_chips('when', $when, ['upcoming' => ['Upcoming', $counts['upcoming']], 'past' => ['Past', $counts['past']], 'all' => ['All dates', null]], array_filter(['status' => $status, 'venue' => $venue['id'] ?? null]), 'When'), allowed_html() ); ?>
  <?php echo wp_kses( filter_chips('status', $status, ['' => ['Any status', null], 'published' => ['Published', null], 'draft' => ['Drafts', $counts['draft']], 'cancelled' => ['Cancelled', null], 'archived' => ['Archived', null]], array_filter(['when' => $when, 'venue' => $venue['id'] ?? null]), 'Status'), allowed_html() ); ?>
</div>
<section class="card card-flush">
  <?php if (!$rows): ?><div class="card-body muted">No events match. <a href="/admin/events/new">Create an event</a>.</div><?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Event</th><th>Date</th><th>Venue</th><th>Sold or held</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): $pct = $r['cap'] ? min(100, round($r['sold'] * 100 / $r['cap'])) : 0; ?>
      <tr data-href="/admin/events/<?php echo (int)$r['id']; ?>">
        <td><a class="rowlink" href="/admin/events/<?php echo (int)$r['id']; ?>"><?php echo esc_html( $r['title'] ); ?></a><div class="tiny muted">/e/<?php echo esc_html( $r['slug'] ); ?><?php echo esc_html( $r['visibility'] === 'unlisted' ? ' · unlisted' : '' ); ?></div></td>
        <td><?php echo esc_html( fmt_dt($r['starts_at'], $r) ); ?></td>
        <td><?php echo esc_html( $r['venue_name'] ?? '' ); ?></td>
        <td><div class="small"><?php echo (int)$r['sold']; ?><?php echo esc_html( $r['cap'] ? ' of ' . (int)$r['cap'] : '' ); ?></div><div class="meter<?php echo $pct >= 100 ? ' full' : ''; ?>"><span data-width="<?php echo esc_attr( $pct ); ?>"></span></div></td>
        <td><?php echo wp_kses( badge($r['status']), allowed_html() ); ?></td>
        <td class="num"><a class="btn btn-sm" href="/admin/events/<?php echo (int)$r['id']; ?>/tickets">Tickets</a> <a class="btn btn-sm" href="/admin/reports?event=<?php echo (int)$r['id']; ?>">Report</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <?php endif; ?>
</section>
