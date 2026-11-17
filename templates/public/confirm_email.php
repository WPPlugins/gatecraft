<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php /** @var array $o @var string $c @var bool $valid */ ?>
<section class="auth-wrap">
  <div class="auth-card stack">
    <?php if ($valid): ?>
      <h1>Confirm your booking</h1>
      <p class="muted">Booking <span translate="no"><?php echo esc_html( $o['reference'] ); ?></span> for <?php echo esc_html( $o['event_title'] ); ?>. Confirm to get your tickets.</p>
      <form method="post" action="<?php echo esc_attr( order_path($o['public_token'], '/confirm') ); ?>"><?php echo wp_kses( csrf_field(), allowed_html() ); ?><input type="hidden" name="c" value="<?php echo esc_attr( $c ); ?>"><button class="btn btn-primary btn-lg btn-block" type="submit">Confirm and get my tickets</button></form>
    <?php else: ?>
      <h1>This link cannot be used</h1>
      <p class="muted">It is not valid, or the booking is no longer waiting for confirmation. Use the newest email we sent, or open your booking.</p>
    <?php endif; ?>
    <a class="small" href="<?php echo esc_attr( order_path($o['public_token']) ); ?>">Open the booking</a>
  </div>
</section>
