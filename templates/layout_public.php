<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
$u = current_user();
$gc_path = gatecraft_current_path();
$links = footer_links();
$policies = array_filter(['/terms' => setting('terms_text') || setting('business_details') ? 'Terms' : '', '/refunds' => setting('refund_text') ? 'Refund policy' : '', '/privacy' => setting('privacy_text') ? 'Privacy' : '']);
?>
<div class="gatecraft gatecraft-front<?php echo esc_attr( ui_class() ); ?> shape-<?php echo esc_attr( setting('button_shape') ); ?><?php echo esc_attr( setting('font') === 'system' ? ' font-system' : '' ); ?>" data-csrf="<?php echo esc_attr( csrf_token() ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce('gatecraft') ); ?>" data-old="<?php echo esc_attr( old_input_json() ); ?>">
  <?php if (setting_on('show_ticket_bar')): ?>
  <nav class="ticket-bar" aria-label="Tickets">
    <div class="wrap">
      <a href="/" class="<?php echo esc_attr( $gc_path === '/' ? 'on' : '' ); ?>">All events</a>
      <?php if ($u): ?><a href="/account" class="<?php echo esc_attr( $gc_path === '/account' ? 'on' : '' ); ?>">My tickets</a><?php endif; ?>
      <?php if ($u && is_staff($u)): ?><a href="/admin">Manage tickets</a><?php endif; ?>
      <span class="right">
        <?php echo wp_kses( language_menu(), allowed_html() ); ?>
        <?php if ($u): ?>
          <form method="post" action="/logout" class="inline-form"><?php echo wp_kses( csrf_field(), allowed_html() ); ?><button class="btn btn-sm" type="submit">Sign out</button></form>
        <?php elseif (google_signin_on()): ?>
          <a class="btn btn-google btn-sm" href="<?php echo esc_url( '/auth/google?' . http_build_query(['next' => $gc_path]) ); ?>"><?php include_template('partials/google_g'); ?>Sign in with Google</a>
        <?php else: ?>
          <a class="btn btn-sm" href="/login?<?php echo esc_attr( http_build_query(['next' => $gc_path]) ); ?>">Sign in</a>
        <?php endif; ?>
      </span>
    </div>
  </nav>
  <?php endif; ?>
  <?php echo wp_kses( $content, allowed_html() ); ?>
  <?php if ($links || $policies || setting('support_email')): ?>
  <footer class="ticket-foot">
    <div class="wrap">
      <span><?php if (setting('support_email')): ?>Questions about tickets? <a href="mailto:<?php echo esc_attr( setting('support_email') ); ?>"><?php echo esc_html( setting('support_email') ); ?></a><?php endif; ?></span>
      <?php if ($links): ?>
      <nav class="foot-links" aria-label="Links">
        <?php foreach ($links as $l): $named = in_array($l['kind'], ['link', 'mail'], true); ?>
          <a class="foot-link foot-<?php echo esc_attr( $l['kind'] ); ?>" href="<?php echo esc_url( $l['url'] ); ?>"<?php echo $l['kind'] === 'mail' ? '' : ' target="_blank" rel="noopener"'; ?><?php echo $named ? '' : ' title="' . esc_attr( $l['label'] ) . '" aria-label="' . esc_attr( $l['label'] ) . '"'; ?>>
            <?php echo wp_kses( footer_icon($l['kind']), allowed_html() ); ?><?php if ($named): ?><span><?php echo esc_html( $l['label'] ); ?></span><?php endif; ?>
          </a>
        <?php endforeach; ?>
      </nav>
      <?php endif; ?>
      <nav aria-label="Ticket policies">
        <?php foreach ($policies as $h => $l): ?><a href="<?php echo esc_url( $h ); ?>"><?php echo esc_html( $l ); ?></a><?php endforeach; ?>
      </nav>
    </div>
  </footer>
  <?php endif; ?>
  <?php if (!powered_by_hidden()): ?><footer class="gc-front-pw"><?php echo wp_kses( powered_by(), allowed_html() ); ?></footer><?php endif; ?>
</div>
