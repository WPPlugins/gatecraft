<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<section class="wrap page stack-lg">
  <?php include_template('partials/flashes'); ?>
  <div><a class="back" href="/account"><?php echo wp_kses( icon('arrow-left'), allowed_html() ); ?> My tickets</a><h1 class="mt-8">Account security</h1></div>
  <div class="card stack">
    <p>Ticketing role: <strong><?php echo esc_html( ['admin' => 'Admin', 'manager' => 'Manager', 'checkin' => 'Check-in staff'][$u['role']] ?? 'Customer' ); ?></strong></p>
    <p class="small muted">Change your password on your WordPress profile. If you sign in with Google, protect that Google account with 2-step verification.</p>
    <div><a class="btn" href="<?php echo esc_url( $profile ); ?>">Open my profile</a></div>
  </div>
</section>
