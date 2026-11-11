<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
/* The license at a glance: where the license year stands, and what is and is not included right now. $l is a license_summary(). */
$st = $l['state'];
[$tone] = license_state_text($l);
$gc_year = license_year($l);
$until = $l['expires'] !== '' ? fmt_date($l['expires']) : '';
$head = match ($st) {
    'active' => ['Your license is active', 'Updates and email support are included until ' . $until . '.'],
    'expiring' => [plural(max(0, $l['days_left']), 'day') . ' left on your license', 'Renew before ' . $until . ' to keep updates and support without a gap.'],
    'expired' => ['Your license ended on ' . $until, 'Gatecraft keeps working exactly as it is, with every version released until ' . $until . '. Renew to get updates and support again.'],
    'wrong_domain' => ['This license is for another domain', 'The saved license is for ' . $l['domain'] . ', and this site is ' . $l['here'] . '. Add the license issued for this domain.'],
    'invalid' => ['The saved license is not valid', 'Paste the license you received to get updates and support.'],
    'legacy' => ['Older key', 'This key is from a version before the public release and cannot be checked, so it does not unlock updates. Add the signed license you received.'],
    default => ['No license yet', 'Everything works without a license. Add one to receive updates and email support.'],
};
$covered = in_array($st, ['active', 'expiring'], true);
$facts = [
    ['download', 'Updates', $covered ? 'Included until ' . $until : ($st === 'expired' ? 'Versions released until ' . $until : 'Need a license'), $covered ? 'ok' : 'off'],
    ['mail', 'Email support', $covered ? 'Included until ' . $until : 'Not included', $covered ? 'ok' : 'off'],
    ['check', 'Your software', 'Keeps working, always', 'ok'],
];
?>
<div class="lic-status lic-<?php echo esc_attr( $tone ); ?>">
  <div class="ls-head">
    <span class="ls-ic" aria-hidden="true"><?php echo wp_kses( icon($covered ? 'shield' : ($st === 'expired' ? 'clock' : 'alert')), allowed_html() ); ?></span>
    <div class="ls-text"><h2><?php echo esc_html( $head[0] ); ?></h2><p><?php echo esc_html( $head[1] ); ?></p></div>
    <?php echo wp_kses( match ($st) { 'active' => badge('ok', 'Active'), 'expiring' => badge('warn', 'Ending soon'), 'expired' => badge('warn', 'Expired'), 'legacy' => badge('draft', 'Older key'), default => badge('draft', 'Not licensed') }, allowed_html() ); ?>
  </div>
  <?php if ($gc_year): ?>
  <div class="ls-year">
    <div class="row-between tiny muted"><span><?php echo esc_html( 'Started ' . fmt_date($gc_year['start']) ); ?></span><span><?php echo esc_html( ($st === 'expired' ? 'Ended ' : 'Ends ') . $until ); ?></span></div>
    <span class="progress ls-bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="<?php echo (int)$gc_year['pct']; ?>" aria-label="License year"><span class="pg-<?php echo (int)$gc_year['step']; ?>"></span></span>
  </div>
  <?php endif; ?>
  <div class="ls-facts">
    <?php foreach ($facts as [$ic, $label, $val, $ok]): ?>
      <div class="ls-fact ls-<?php echo esc_attr( $ok ); ?>"><span class="ls-fic"><?php echo wp_kses( icon($ic), allowed_html() ); ?></span><span><span class="tiny muted"><?php echo esc_html( $label ); ?></span><strong><?php echo esc_html( $val ); ?></strong></span></div>
    <?php endforeach; ?>
  </div>
  <?php if ($l['serial'] !== '' || $l['client'] !== ''): ?>
  <dl class="ls-meta">
    <?php if ($l['client'] !== ''): ?><div><dt>Licensed to</dt><dd><?php echo esc_html( $l['client'] ); ?></dd></div><?php endif; ?>
    <?php if ($l['domain'] !== ''): ?><div><dt>Domain</dt><dd><?php echo esc_html( $l['domain'] ); ?></dd></div><?php endif; ?>
    <?php if ($l['serial'] !== ''): ?><div><dt>License number</dt><dd class="mono"><?php echo esc_html( $l['serial'] ); ?></dd></div><?php endif; ?>
    <?php if ($until !== ''): ?><div><dt>Valid until</dt><dd><?php echo esc_html( $until ); ?></dd></div><?php endif; ?>
  </dl>
  <?php endif; ?>
  <p class="small muted ls-how">A license runs for one year and includes every update we release, with new features, bug fixes and security fixes, plus email support. If you do not renew, this installation carries on working exactly as it is, with every version released during your license. Renewing brings back updates and support from the day you renew.</p>
</div>
