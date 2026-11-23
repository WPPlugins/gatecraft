<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
/**
 * A ticket that was transferred, on its new holder's private page.
 * @var array $t @var array $o @var array $ev @var string $token @var array $announcements
 */
$tc = ticket_card_ctx($o, $ev, [$t]);
?>
<section class="wrap page stack-lg">
  <?php include_template('partials/flashes'); ?>
  <?php include_template('public/partials/announcements', ['announcements' => $announcements]); ?>
  <div class="row-between no-print">
    <h1>Your ticket</h1>
    <div class="row">
      <a class="btn" href="<?php echo esc_attr( private_view_path('t', $token, '/calendar.ics') ); ?>"><?php echo wp_kses( icon('calendar'), allowed_html() ); ?> Add to calendar</a>
      <?php if ($ev['status'] === 'published'): ?><a class="btn" href="<?php echo esc_attr( '/e/' . $ev['slug'] ); ?>">Event page</a><?php endif; ?>
    </div>
  </div>
  <?php if ($ev['status'] === 'cancelled'): ?><div class="alert alert-error">This event has been cancelled.</div><?php endif; ?>
  <?php wp_enqueue_style('gatecraft-ticket-card', GATECRAFT_URL . 'assets/ticket-card.css', [], GATECRAFT_VERSION); foreach ($tc['styles'] as $gc_h) wp_enqueue_style($gc_h); inline_css($tc['css'] . '.tk-list{display:flex;flex-direction:column;gap:20px}.tk-list .tk{box-shadow:0 10px 30px rgba(15,23,42,.14)}', ['gatecraft-ticket-card']); ?>
  <div class="tk-list">
    <?php include_template('public/partials/ticket_card', ['c' => $tc, 'o' => $o, 'ev' => $ev, 't' => $t, 'i' => 0, 'count' => 1]); ?>
  </div>
  <?php wp_enqueue_script('gatecraft-ticket-card', GATECRAFT_URL . 'assets/js/ticket-card.js', [], GATECRAFT_VERSION, ['in_footer' => true, 'strategy' => 'defer']); ?>
  <p class="tiny muted no-print"><?php echo esc_html( !empty($t['holder_email']) ? 'This page is your ticket. It stays open on this device: bookmark it. The link in the email we sent you opens it on any device; keep that link private, as anyone with it can use the ticket. To print it, use your browser\'s Print.' : 'This page is your ticket. It stays open on this device for 30 days after your last visit: bookmark it, and keep it private, as anyone with it can use the ticket. To print it, use your browser\'s Print.' ); ?></p>
</section>
