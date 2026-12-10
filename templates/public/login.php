<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<section class="auth-wrap">
  <div class="auth-card">
    <?php include_template('partials/flashes'); ?>
    <div class="stack-sm">
      <h1>Sign in</h1>
      <p class="muted">See all your tickets in one place and check out faster.</p>
    </div>
    <?php if ($pending): ?>
      <p><span>We sent a code to this address:</span> <strong><?php echo esc_html( $pending['email'] ); ?></strong></p>
      <form method="post" action="/login/verify" class="stack-sm">
        <?php echo wp_kses( csrf_field(), allowed_html() ); ?>
        <?php echo wp_kses( field('text', 'code', 'Sign-in code', '', ['required' => true, 'autofocus' => true, 'autocomplete' => 'one-time-code', 'inputmode' => 'numeric', 'maxlength' => 7]), allowed_html() ); ?>
        <button class="btn btn-primary btn-lg btn-block" type="submit">Sign in</button>
      </form>
      <p class="small muted">No email? Check your spam folder.</p>
      <p class="small"><a class="btn btn-sm" href="/login?<?php echo esc_attr( http_build_query(['restart' => 1, 'next' => $next]) ); ?>">Ask for a new code</a></p>
    <?php else: ?>
      <?php if (google_signin_on()): ?>
        <a class="btn btn-google btn-lg btn-block" href="/auth/google?<?php echo esc_attr( http_build_query(['next' => $next]) ); ?>"><?php include_template('partials/google_g'); ?>Continue with Google</a>
        <p class="small muted">We only receive your name, email address and profile photo from Google.<?php echo esc_html( setting_on('guest_checkout') ? ' You can also buy tickets as a guest from any event page.' : '' ); ?></p>
      <?php endif; ?>
      <form method="post" action="/login/code" class="stack-sm<?php echo google_signin_on() ? ' divider-top' : ''; ?>">
        <?php echo wp_kses( csrf_field() . spam_field(), allowed_html() ); ?>
        <input type="hidden" name="next" value="<?php echo esc_attr( $next ); ?>">
        <?php echo wp_kses( field('email', 'email', 'Email', '', ['required' => true, 'autocomplete' => 'email', 'maxlength' => 190, 'help' => 'We email you a code. No password needed.']), allowed_html() ); ?>
        <button class="btn btn-primary btn-lg btn-block" type="submit">Email me a code</button>
      </form>
    <?php endif; ?>
    <div class="divider-top stack-sm">
      <p class="tiny muted">Staff sign in with a password and a code from an authenticator app.</p>
      <a class="btn btn-block" href="<?php echo esc_url( $wpLogin ); ?>">Staff sign-in</a>
    </div>
  </div>
</section>
