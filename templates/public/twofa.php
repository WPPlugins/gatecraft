<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<section class="auth-wrap">
  <div class="auth-card">
    <?php include_template('partials/flashes'); ?>
    <div class="stack-sm">
      <h1>Two-step verification</h1>
      <?php if ($enroll): ?>
        <p class="muted">Set up an authenticator app for <?php echo esc_html( $email ); ?>. Scan this code with Google Authenticator, Microsoft Authenticator, 1Password or similar, then enter the 6-digit code it shows.</p>
      <?php else: ?>
        <p class="muted">Enter the 6-digit code from your authenticator app.</p>
      <?php endif; ?>
    </div>
    <?php if ($enroll): ?>
      <div class="qr-box" role="img" aria-label="Setup QR code for your authenticator app"><?php echo wp_kses( $qr, allowed_html() ); ?></div>
      <details><summary class="small strong">Cannot scan? Enter the key manually</summary><p class="mono small mt-8"><?php echo esc_html( trim(chunk_split($secret, 4, ' ')) ); ?></p></details>
    <?php endif; ?>
    <form method="post" action="/login/2fa" class="stack">
      <?php echo wp_kses( csrf_field(), allowed_html() ); ?>
      <?php echo wp_kses( field('text', 'code', 'Authentication code', '', ['required' => true, 'autocomplete' => 'one-time-code', 'inputmode' => 'numeric', 'pattern' => '[0-9 ]{6,7}', 'maxlength' => 7, 'class' => 'otp', 'autofocus' => true]), allowed_html() ); ?>
      <?php if (trust_days() > 0): ?><label class="field-check"><input type="checkbox" name="remember_browser" value="1"><span>Remember this browser for <?php echo esc_html( trust_days() ); ?> days<small class="help">You will not be asked for a code here until then. Leave this off on a shared or public computer.</small></span></label><?php endif; ?>
      <button class="btn btn-primary btn-lg btn-block" type="submit"><?php echo $enroll ? 'Turn on and sign in' : 'Verify and sign in'; ?></button>
      <a class="btn btn-cancel btn-block" href="/login?staff=1">Cancel</a>
    </form>
  </div>
</section>
