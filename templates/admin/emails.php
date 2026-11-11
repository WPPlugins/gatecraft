<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<div class="page-head"><div><h1>Email log</h1><p>Every email the system has sent or will send. Failed emails retry automatically up to 6 times.</p></div></div>
<div class="chip-bar">
  <?php echo wp_kses( filter_chips('status', $status, ['' => ['All', array_sum(array_map('intval', $counts))], 'queued' => ['Waiting', (int)($counts['queued'] ?? 0) + (int)($counts['sending'] ?? 0)], 'sent' => ['Sent', (int)($counts['sent'] ?? 0)], 'failed' => ['Failed', (int)($counts['failed'] ?? 0)]], array_filter(['q' => $q]), 'Filter emails'), allowed_html() ); ?>
  <form method="get" class="log-search" role="search"><?php if ($status !== ''): ?><input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>"><?php endif; ?><label class="sr-only" for="log-q">Search emails</label><input id="log-q" type="search" name="q" value="<?php echo esc_attr( $q ); ?>" placeholder="Search by address or subject"></form>
</div>
<section class="card card-flush">
  <?php if (!$rows): ?><div class="card-body muted">No emails yet.</div><?php else: ?>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>To</th><th>Subject</th><th>Status</th><th>Created</th><th>Sent</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($rows as $r): ?>
      <tr>
        <td class="small"><?php echo esc_html( $r['to_email'] ); ?></td>
        <td class="small"><?php echo esc_html( $r['subject'] ); ?><?php if ($r['last_error']): ?><div class="tiny text-red"><?php echo esc_html( $r['last_error'] ); ?></div><?php endif; ?></td>
        <td><?php echo wp_kses( badge($r['status'] === 'sent' ? 'ok' : ($r['status'] === 'failed' ? 'invalid' : 'draft'), ucfirst($r['status']) . ($r['attempts'] > 1 ? ' (' . (int)$r['attempts'] . ' tries)' : '')), allowed_html() ); ?></td>
        <td class="small nowrap" title="<?php echo esc_attr( fmt_dt($r['created_at']) ); ?>"><?php echo esc_html( fmt_short($r['created_at']) ); ?></td>
        <td class="small nowrap" title="<?php echo esc_attr( fmt_dt($r['sent_at']) ); ?>"><?php echo esc_html( fmt_short($r['sent_at']) ); ?></td>
        <td class="num"><?php if ($r['status'] === 'failed'): ?><form method="post" action="/admin/emails/<?php echo (int)$r['id']; ?>/retry" class="inline-form"><?php echo wp_kses( csrf_field(), allowed_html() ); ?><button class="btn btn-sm" type="submit">Retry</button></form><?php endif; ?></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
  <div class="card-body"><?php echo wp_kses( paginate($total, 50, $page, array_filter(['status' => $status, 'q' => $q])), allowed_html() ); ?></div>
  <?php endif; ?>
</section>
