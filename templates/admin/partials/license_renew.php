<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
/* Add or renew a license. $l is a license_summary(); $action and $removeAction are form addresses; $file allows a .gclicense upload. */
$st = $l['state'];
$renew = in_array($st, ['active', 'expiring', 'expired'], true);
?>
<section class="card stack lic-renew" id="renew">
  <div class="card-title"><span class="ct-ic ic-green"><?php echo wp_kses( icon($renew ? 'star' : 'plus'), allowed_html() ); ?></span><h2><?php echo esc_html( $renew ? 'Renew license' : ($st === 'none' ? 'Add your license' : 'Replace license') ); ?></h2></div>
  <p class="small muted"><?php echo esc_html( $renew ? 'When you renew, you receive a new license. Paste it here: updates and support start again straight away, and your settings and data stay as they are.' : 'Paste the license you received. It is a signed text block that starts with BEGIN GATECRAFT LICENSE.' ); ?></p>
  <?php if (GATECRAFT_RENEW_URL !== '' || GATECRAFT_SUPPORT_EMAIL !== ''): ?>
  <div class="row">
    <?php if (GATECRAFT_RENEW_URL !== ''): ?><a class="btn" href="<?php echo esc_url( GATECRAFT_RENEW_URL ); ?>" target="_blank" rel="noopener"><?php echo wp_kses( icon('external'), allowed_html() ); ?> <?php echo esc_html( $renew ? 'Get a renewal' : 'Get a license' ); ?></a><?php endif; ?>
    <?php if (GATECRAFT_SUPPORT_EMAIL !== ''): ?><a class="btn" href="mailto:<?php echo esc_attr( GATECRAFT_SUPPORT_EMAIL ); ?>"><?php echo wp_kses( icon('mail'), allowed_html() ); ?> <?php echo esc_html( GATECRAFT_SUPPORT_EMAIL ); ?></a><?php endif; ?>
  </div>
  <?php endif; ?>
  <form method="post" action="<?php echo esc_attr( $action ); ?>" class="stack"<?php echo $file ? ' enctype="multipart/form-data"' : ''; ?>>
    <?php echo wp_kses( csrf_field(), allowed_html() ); ?>
    <div class="field"><label for="f_license_key"><?php echo esc_html( $renew ? 'New license' : 'License' ); ?></label>
      <textarea id="f_license_key" name="license_key" rows="5" class="mono lic-text" spellcheck="false" autocomplete="off" placeholder="-----BEGIN GATECRAFT LICENSE-----&#10;…&#10;-----END GATECRAFT LICENSE-----"></textarea>
      <?php if ($file): ?><small class="help">Or choose the .gclicense file you received: <input type="file" name="license_file" accept=".gclicense,.txt,text/plain"></small><?php endif; ?></div>
    <div class="form-actions">
      <?php if ($st !== 'none'): ?><button class="btn btn-cancel" type="submit" form="lic-remove">Remove license</button><?php endif; ?>
      <button class="btn btn-save" type="submit"><?php echo esc_html( $renew ? 'Renew license' : 'Save license' ); ?></button>
    </div>
  </form>
  <?php if ($st !== 'none'): ?><form id="lic-remove" method="post" action="<?php echo esc_attr( $removeAction ); ?>" class="inline-form" data-confirm="Remove the license from this site? Gatecraft keeps working, but updates and support stop until you add a license." data-confirm-tone="danger" data-confirm-ok="Remove"><?php echo wp_kses( csrf_field(), allowed_html() ); ?></form><?php endif; ?>
</section>
