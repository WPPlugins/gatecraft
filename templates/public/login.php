<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<section class="auth-wrap">
  <div class="auth-card">
    <?php include_template('partials/flashes'); ?>
    <div class="stack-sm">
      <h1>Sign in</h1>
      <p class="muted">See all your tickets in one place and check out faster.</p>
    </div>
    <?php if (google_signin_on()): ?>
      <a class="btn btn-google btn-lg btn-block" href="/auth/google?<?php echo esc_attr( http_build_query(['next' => $next]) ); ?>"><?php include_template('partials/google_g'); ?>Continue with Google</a>
      <p class="small muted">We only receive your name, email address and profile photo from Google.<?php echo esc_html( setting_on('guest_checkout') ? ' You can also buy tickets as a guest from any event page.' : '' ); ?></p>
    <?php endif; ?>
    <div class="<?php echo google_signin_on() ? 'divider-top ' : ''; ?>stack-sm">
      <a class="btn btn-block" href="<?php echo esc_url( $wpLogin ); ?>">Sign in with a password</a>
      <p class="tiny muted">Staff accounts confirm the sign-in with a code from an authenticator app.</p>
    </div>
  </div>
</section>
