<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
/** Logo or initials mark plus the brand name. $dark = use the dark-background logo. */
$logo = upload_url(!empty($dark) ? (setting('brand_logo_dark') ?: setting('brand_logo')) : setting('brand_logo'));
?>
<a class="brand" href="<?php echo esc_url( $href ?? '/' ); ?>">
  <?php if ($logo): ?><img src="<?php echo esc_url( $logo ); ?>" alt="<?php echo esc_attr( setting('brand_name') ); ?>"><?php elseif (setting('brand_name') === 'Gatecraft'): ?><span class="brand-gc"><?php echo wp_kses( gatecraft_mark(!empty($dark) ? 'reversed' : 'color', 'brand-gc-mark'), allowed_html() ); ?><img class="brand-gc-word" src="<?php echo esc_url( asset('brand/gatecraft-wordmark-' . (!empty($dark) ? 'white' : 'black') . '.svg') ); ?>" alt="Gatecraft"></span><?php else: ?><span class="brand-mark" aria-hidden="true"><?php echo esc_html( brand_initials() ); ?></span><span><?php echo esc_html( setting('brand_name') ); ?></span><?php endif; ?>
</a>
