<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php if ($showNew && $latest): $ja = current_language() === 'ja'; ?>
<a class="whatsnew" href="/admin/release-notes">
  <span class="wn-ic"><?php echo wp_kses( icon('star'), allowed_html() ); ?></span>
  <span class="wn-t"><strong><?php echo esc_html( 'Gatecraft ' . GATECRAFT_VERSION . ' is installed' ); ?></strong><span class="small" translate="no"><?php echo esc_html( $ja ? $latest['ja'] : $latest['en'] ); ?></span></span>
  <span class="btn btn-sm">See what's new</span>
</a>
<?php endif; ?>
<?php if ($lic): [$tone, $text] = license_state_text($lic); ?>
<div class="lic-banner lic-<?php echo esc_attr( $tone ); ?>">
  <?php echo wp_kses( icon($lic['state'] === 'expiring' ? 'clock' : 'alert'), allowed_html() ); ?>
  <span><strong><?php echo esc_html( $text ); ?>.</strong> <?php echo esc_html( $lic['state'] === 'expired' ? 'Gatecraft keeps working as it is. Renew to get new versions, fixes and support again.' : ($lic['state'] === 'expiring' ? 'Renew before then to keep updates and support without a gap.' : 'Check the license.') ); ?></span>
  <a class="btn btn-sm" href="<?php echo esc_attr( $lic['url'] ); ?>"><?php echo esc_html( in_array($lic['state'], ['expired', 'expiring'], true) ? 'Renew' : 'Open license' ); ?></a>
</div>
<?php endif; ?>
