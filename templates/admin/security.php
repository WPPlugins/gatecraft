<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local
$gc_problems = (array)($r['problems'] ?? []);
$gc_ok = !empty($r['ok']);
$gc_groups = [];
foreach ($gc_problems as [$gc_kind, $gc_path]) $gc_groups[$gc_kind][] = $gc_path;
?>
<div class="page-head"><div><h1>Security check</h1><p>Gatecraft compares every program file with the release once an hour, and tells the admins at once when something does not match.</p></div>
  <form method="post" action="/admin/security/run"><?php echo wp_kses( csrf_field(), allowed_html() ); ?><button class="btn btn-save" type="submit">Check now</button></form></div>

<section class="card sc-status <?php echo $gc_ok ? 'ok' : 'bad'; ?>" aria-live="polite">
  <div class="sc-icon" aria-hidden="true"><?php echo wp_kses( icon($gc_ok ? 'check' : 'alert'), allowed_html() ); ?></div>
  <div>
    <h2><?php echo esc_html( $gc_ok ? 'Every program file matches the release' : plural((int)($r['count'] ?? count($gc_problems)), 'file') . ' need your attention' ); ?></h2>
    <p class="small muted"><span><?php echo esc_html( 'Gatecraft ' . GATECRAFT_VERSION . (defined('GATECRAFT_PRO_VERSION') ? ', Gatecraft Pro ' . GATECRAFT_PRO_VERSION : '') ); ?></span> · <span><?php echo esc_html( 'Last checked ' . (!empty($r['at']) ? fmt_dt(ldate('Y-m-d H:i:s', (int)$r['at'])) : 'never') ); ?></span></p>
  </div>
</section>

<?php foreach ((array)($r['notes'] ?? []) as $gc_note): ?><div class="alert alert-info"><?php echo esc_html( $gc_note ); ?></div><?php endforeach; ?>

<?php if (!$gc_ok): ?>
<section class="card stack">
  <h2>What was found</h2>
  <?php foreach (['record' => 'The release record cannot be verified', 'changed' => 'Changed since the release', 'missing' => 'Missing files', 'extra' => 'Files that should not be here'] as $gc_k => $gc_label): if (empty($gc_groups[$gc_k])) continue; ?>
    <h3 class="sc-h"><?php echo esc_html( $gc_label ); ?> <span class="chip-n"><?php echo (int)count($gc_groups[$gc_k]); ?></span></h3>
    <ul class="sc-files"><?php foreach (array_slice($gc_groups[$gc_k], 0, 50) as $gc_p): ?><li><code translate="no"><?php echo esc_html( $gc_p ); ?></code></li><?php endforeach; ?></ul>
  <?php endforeach; ?>
  <h3 class="sc-h">What to do</h3>
  <ol class="sc-steps">
    <li>If you or your developer changed these files on purpose, put the original files back.</li>
    <li>If you did not, treat it as a break-in. Download the files listed above for your records, then delete the files that should not be here, using your hosting file manager.</li>
    <li>Upload the latest Gatecraft and Gatecraft Pro zips again under Plugins > Add New Plugin > Upload Plugin, and choose to replace the current version. That replaces every program file. Your events and bookings stay.</li>
    <li>Change the passwords of every admin, reset their authenticator apps, and check Staff and roles, the WordPress Users screen and the audit log for anything you do not recognise.</li>
    <li>Ask your hosting company to scan your account. If a file comes back, the way in may be another plugin, a theme or another site on the same hosting account.</li>
  </ol>
</section>
<?php endif; ?>

<?php if (!empty($r['advice'])): ?>
<section class="card stack">
  <h2>Recommended</h2>
  <ul class="sc-advice"><?php foreach ((array)$r['advice'] as $gc_a): ?><li><?php echo esc_html( $gc_a ); ?></li><?php endforeach; ?></ul>
</section>
<?php endif; ?>

<section class="card stack">
  <h2>Last 7 days</h2>
  <div class="sc-facts">
    <div><strong><?php echo (int)$failed; ?></strong><span>failed authenticator codes and confirmations</span></div>
  </div>
  <?php if ($alerts): ?>
    <h3 class="sc-h">Recent security alerts</h3>
    <ul class="sc-alerts"><?php foreach ($alerts as $gc_al): $gc_d = json_decode((string)$gc_al['details'], true); ?><li><span translate="no"><?php echo esc_html( (string)($gc_d['title'] ?? '') ); ?></span> <span class="small muted"><?php echo esc_html( fmt_dt($gc_al['created_at']) ); ?></span></li><?php endforeach; ?></ul>
  <?php endif; ?>
  <p class="small muted">Admins get an email at once for changes such as new administrators or managers, payment details, sign-in settings, removed authenticators, many failed staff sign-ins and files that do not match.</p>
</section>
