<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
$u = current_user();
$unread = unread_notifications((int)$u['id']);
?>
<div class="wrap gatecraft gatecraft-admin shape-rounded" data-sec="<?php echo esc_attr( admin_section() ); ?>" data-csrf="<?php echo esc_attr( csrf_token() ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce('gatecraft') ); ?>" data-old="<?php echo esc_attr( old_input_json() ); ?>">
  <div class="admin-top">
    <?php echo wp_kses( gatecraft_lockup(false, '/admin/about'), allowed_html() ); ?>
    <?php echo wp_kses( version_pill() . admin_section_chip(), allowed_html() ); ?>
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
      <a class="btn btn-sm" href="/" target="_blank"><?php echo wp_kses( icon('external'), allowed_html() ); ?> View ticket pages</a>
    </div>
  </div>
  <?php include_template('partials/flashes'); ?>
  <?php echo wp_kses( $content, allowed_html() ); ?>
  <footer class="gc-admin-foot"><?php echo wp_kses( powered_by('color', '/admin/about'), allowed_html() ); ?></footer>
</div>
