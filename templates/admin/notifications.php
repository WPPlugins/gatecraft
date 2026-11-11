<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<div class="page-head">
  <div><h1>Notifications</h1><p>Alerts for your team. Choose which ones you get in Settings, Notifications.</p></div>
  <?php if ($rows): ?><form method="post" action="/admin/notifications/read"><?php echo wp_kses( csrf_field(), allowed_html() ); ?><button class="btn" type="submit"><?php echo wp_kses( icon('check'), allowed_html() ); ?> Mark all as read</button></form><?php endif; ?>
</div>
<section class="card card-flush">
  <?php if (!$rows): ?><div class="card-body muted">No notifications yet.</div><?php endif; ?>
  <?php foreach ($rows as $n): ?>
    <div class="notif <?php echo esc_attr( $n['read_at'] ? 'read' : 'unread' ); ?>">
      <?php
        // The kind of alert, from its wording: green for money in, blue for decisions, amber for waiting, rose for problems.
        $tt = (string)$n['title'];
        [$tone, $ic] = match (true) {
            (bool)preg_match('/mismatch|Unmatched|double|closed booking|over capacity|Capacity exceeded|refused|failed|could not/i', $tt) => ['rose', 'alert'],
            str_starts_with($tt, 'Paid booking') => ['green', 'check'],
            str_starts_with($tt, 'Approval needed') => ['blue', 'inbox'],
            str_starts_with($tt, 'Payment to confirm') => ['amber', 'clock'],
            (bool)preg_match('/sold|capacity/i', $tt) => ['violet', 'chart'],
            (bool)preg_match('/Sheets/i', $tt) => ['slate', 'download'],
            default => ['slate', 'bell'],
        };
      ?>
      <span class="notif-ic ic-<?php echo esc_attr( $tone ); ?>" aria-hidden="true"><?php echo wp_kses( icon($ic), allowed_html() ); ?></span>
      <div class="grow stack-sm tight">
        <?php if ($n['link']): ?><a class="strong" href="<?php echo esc_url( $n['link'] ); ?>"><?php echo esc_html( $n['title'] ); ?></a><?php else: ?><strong><?php echo esc_html( $n['title'] ); ?></strong><?php endif; ?>
        <?php if ($n['body']): ?><span class="small muted"><?php echo esc_html( $n['body'] ); ?></span><?php endif; ?>
      </div>
      <span class="tiny muted nowrap" title="<?php echo esc_attr( fmt_dt($n['created_at']) ); ?>"><?php echo esc_html( fmt_short($n['created_at']) ); ?></span><?php if (!$n['read_at']): ?><span class="dot" aria-label="Unread"></span><?php endif; ?>
    </div>
  <?php endforeach; ?>
</section>
