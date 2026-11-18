<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<div class="cf-wrap">
<form class="card stack cf-card" method="post" action="/admin/confirm" autocomplete="off">
  <div class="cf-icon" aria-hidden="true"><?php echo wp_kses( icon('shield'), allowed_html() ); ?></div>
  <h1>Confirm it's you</h1>
  <p><span><?php echo esc_html( $why ); ?></span> <span><?php echo esc_html( $askPassword && $askCode ? 'Enter your password and authenticator code to go on.' : ($askCode ? 'Enter your authenticator code to go on.' : ($askPassword ? 'Enter your password to go on.' : 'Select Confirm and continue to go on.')) ); ?></span> <span>You will not be asked again for 15 minutes.</span></p>
  <?php if ($hasFiles): ?><div class="alert alert-info">Files you chose on the previous page are not carried over. Add them again after this step.</div><?php endif; ?>
  <?php echo wp_kses( csrf_field(), allowed_html() ); ?>
  <input type="hidden" name="k" value="<?php echo esc_attr( $k ); ?>">
  <?php if ($askPassword): ?><?php echo wp_kses( field('password', '_rp', 'Your password', '', ['required' => true, 'autocomplete' => 'current-password', 'autofocus' => true]), allowed_html() ); ?><?php endif; ?>
  <?php if ($askCode): ?><?php echo wp_kses( field('text', '_rc', 'Authenticator code', '', ['required' => true, 'inputmode' => 'numeric', 'autocomplete' => 'one-time-code', 'maxlength' => 7, 'pattern' => '[0-9 ]{6,7}', 'autofocus' => !$askPassword]), allowed_html() ); ?><?php endif; ?>
  <div class="row cf-actions">
    <button class="btn btn-save" type="submit">Confirm and continue</button>
    <a class="btn btn-cancel" href="<?php echo esc_url( map_url( $back ) ); ?>">Cancel</a>
  </div>
  <p class="small muted">This protects your site if someone else gets hold of a signed-in browser.</p>
</form>
</div>
