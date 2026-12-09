<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
$u = current_user();
$unread = unread_notifications((int)$u['id']);
$gc_page = isset($_GET['page']) ? sanitize_key(wp_unslash($_GET['page'])) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: marks the current menu entry
?>
<div class="wrap gatecraft gatecraft-admin gc-shell shape-rounded" data-sec="<?php echo esc_attr( admin_section() ); ?>" data-csrf="<?php echo esc_attr( csrf_token() ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce('gatecraft') ); ?>" data-old="<?php echo esc_attr( old_input_json() ); ?>">
<a class="sr-only gc-skip" href="#gc-main-content">Skip to content</a>
<aside class="gc-side" id="gc-side" aria-label="Gatecraft">
  <div class="gc-side-top">
    <?php echo wp_kses( gatecraft_lockup(true, '/admin/about'), allowed_html() ); ?>
    <?php echo wp_kses( version_pill('ver-side'), allowed_html() ); ?>
  </div>
  <nav class="gc-side-nav" aria-label="Gatecraft menu">
    <?php foreach (admin_nav() as $g => $grp): ?>
      <?php if ($grp['fold']): ?><details class="gc-side-fold" data-sec="<?php echo esc_attr( $grp['sec'] ); ?>"<?php echo $grp['open'] ? ' open' : ''; ?>><summary class="gc-side-group"><?php echo esc_html( $g ); ?><span class="gc-fold-arrow" aria-hidden="true"></span></summary>
      <?php else: ?><div class="gc-side-sec" data-sec="<?php echo esc_attr( $grp['sec'] ); ?>"><?php if ($g !== ''): ?><div class="gc-side-group"><?php echo esc_html( $g ); ?></div><?php endif; ?><?php endif; ?>
      <?php foreach ($grp['items'] as $s => [$label, $href, $ic, $n]): $on = $s === $gc_page; ?>
        <a class="gc-side-link<?php echo $on ? ' on' : ''; ?>" href="<?php echo esc_attr( $href ); ?>"<?php echo $on ? ' aria-current="page"' : ''; ?>><?php echo wp_kses( icon($ic), allowed_html() ); ?><span><?php echo esc_html( $label ); ?></span><?php if ($n): ?><span class="gc-side-count" title="<?php echo esc_attr( $n . ' waiting' ); ?>"><?php echo (int)$n; ?></span><?php endif; ?></a>
      <?php endforeach; ?>
      <?php if ($g === 'Gatecraft' && defined('GATECRAFT_SUPPORT_URL') && current_user_can('gatecraft_admin')): ?>
        <a class="gc-side-link" href="<?php echo esc_url( GATECRAFT_SUPPORT_URL ); ?>" target="_blank" rel="noopener"><?php echo wp_kses( icon('send'), allowed_html() ); ?><span>Support</span></a>
      <?php endif; ?>
      <?php if ($grp['fold']): ?></details><?php else: ?></div><?php endif; ?>
    <?php endforeach; ?>
  </nav>
  <a class="gc-side-link gc-side-site" href="/" target="_blank" rel="noopener"><?php echo wp_kses( icon('external'), allowed_html() ); ?><span>View ticket pages</span></a>
  <?php echo wp_kses( powered_by('reversed', '/admin/about'), allowed_html() ); ?>
</aside>
<div class="gc-main">
  <div class="admin-top gc-top">
    <button class="btn btn-sm gc-menu-btn" type="button" data-gc-menu aria-controls="gc-side" aria-expanded="false"><?php echo wp_kses( icon('menu'), allowed_html() ); ?><span class="sr-only">Menu</span></button>
    <?php echo wp_kses( admin_section_chip(), allowed_html() ); ?>
    <?php if (can('orders')): ?>
    <form method="get" action="/admin/orders" role="search" class="admin-search">
      <label class="sr-only" for="gatecraft-gs">Search bookings</label>
      <input id="gatecraft-gs" type="search" name="q" placeholder="Search bookings: reference, name or email" maxlength="100">
    </form>
    <?php endif; ?>
    <div class="row right">
      <?php include_template('admin/partials/quick_bar'); ?>
      <?php echo wp_kses( language_menu(true), allowed_html() ); ?>
      <a class="bell" href="/admin/notifications" aria-label="Notifications<?php echo esc_attr( $unread ? ", $unread unread" : '' ); ?>"><?php echo wp_kses( icon('bell'), allowed_html() ); ?><?php if ($unread): ?><span class="dot"><?php echo esc_html( $unread > 99 ? '99+' : $unread ); ?></span><?php endif; ?></a>
    </div>
  </div>
  <div class="gc-content" id="gc-main-content">
  <?php include_template('partials/flashes'); ?>
  <?php echo wp_kses( $content, allowed_html() ); ?>
  </div>
</div>
</div>
