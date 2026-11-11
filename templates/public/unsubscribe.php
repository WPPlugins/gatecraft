<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php /** @var ?array $row @var string $c @var string $done */ ?>
<section class="auth-wrap">
  <div class="auth-card stack">
    <?php if (!$row): ?>
      <h1>This link is not valid</h1>
      <p class="muted">Use the unsubscribe link from one of our recent emails, or reply to that email and we will take you off the list.</p>
    <?php elseif ($row['status'] === 'unsubscribed'): ?>
      <h1><?php echo esc_html( $done === 'out' ? 'You are unsubscribed' : 'You are not subscribed' ); ?></h1>
      <p class="muted">We will not send news to <span translate="no"><?php echo esc_html( $row['email'] ); ?></span>. You still get your tickets, and notices about events you book, such as a change of time.</p>
      <form method="post" action="/unsubscribe"><?php echo wp_kses( csrf_field(), allowed_html() ); ?><input type="hidden" name="c" value="<?php echo esc_attr( $c ); ?>"><input type="hidden" name="action" value="resubscribe"><button class="btn btn-block" type="submit">Subscribe again</button></form>
    <?php else: ?>
      <h1><?php echo esc_html( $done === 'in' ? 'You are subscribed again' : 'Stop news emails?' ); ?></h1>
      <p class="muted"><?php echo esc_html( $done === 'in' ? 'Thank you. We will keep you posted about future events.' : 'We send news about future events to this address:' ); ?> <span translate="no"><?php echo esc_html( $done === 'in' ? '' : $row['email'] ); ?></span></p>
      <?php if ($done !== 'in'): ?><form method="post" action="/unsubscribe"><?php echo wp_kses( csrf_field(), allowed_html() ); ?><input type="hidden" name="c" value="<?php echo esc_attr( $c ); ?>"><input type="hidden" name="action" value="unsubscribe"><button class="btn btn-primary btn-lg btn-block" type="submit">Unsubscribe</button></form><?php endif; ?>
    <?php endif; ?>
    <a class="small" href="/">Back to events</a>
  </div>
</section>
