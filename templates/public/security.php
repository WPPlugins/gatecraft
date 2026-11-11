<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<section class="wrap page stack-lg">
  <?php include_template('partials/flashes'); ?>
  <div><a class="back" href="/account"><?php echo wp_kses( icon('arrow-left'), allowed_html() ); ?> My tickets</a><h1 class="mt-8">Account security</h1></div>
  <div class="card stack">
    <p>Ticketing role: <strong><?php echo esc_html( ['admin' => 'Admin', 'manager' => 'Manager', 'checkin' => 'Check-in staff'][$u['role']] ?? 'Customer' ); ?></strong></p>
    <p>Two-step verification: <strong><?php echo esc_html( $u['totp_enabled'] ? 'on (authenticator app)' : (staff_2fa_required() ? 'set up at your next password sign-in' : 'not required') ); ?></strong></p>
    <p class="small muted">Change your password on your WordPress profile. If you lose your authenticator, ask a ticketing admin to reset it. If you sign in with Google, protect that Google account with 2-step verification.</p>
    <div><a class="btn" href="<?php echo esc_url( $profile ); ?>">Open my profile</a></div>
  </div>
  <?php if ($u['totp_enabled'] && ($n = trust_count((int)$u['id'])) > 0): ?>
  <form class="card stack-sm" method="post" action="/account/security/forget-browsers">
    <?php echo wp_kses( csrf_field(), allowed_html() ); ?>
    <h2>Remembered browsers</h2>
    <p class="small muted"><?php echo esc_html( $n === 1 ? '1 browser skips the authenticator code.' : $n . ' browsers skip the authenticator code.' ); ?> Forget them if you used a shared computer or lost a device. This browser is included.</p>
    <div><button class="btn" type="submit">Forget remembered browsers</button></div>
  </form>
  <?php endif; ?>
</section>
