<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
/** @var array $o @var array $ev @var array $tickets */
$count = count($tickets);
$c = ticket_card_ctx($o, $ev, $tickets);
$brand = $c['brand']; $dark = $c['dark']; $on = $c['on'];
$good = array_filter([
    'Getting there' => (string)($ev['venue_transport'] ?? ''), 'Accessibility' => (string)($ev['venue_accessibility'] ?? ''), 'Event terms' => (string)($ev['terms'] ?? ''),
    'A note from the organiser' => (string)($ev['email_note'] ?? ''),
]);
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<title><?php echo esc_html( ($count === 1 ? 'Ticket' : 'Tickets') . ' ' . $o['reference'] . ' ' . $ev['title'] ); ?></title>
<meta name="robots" content="noindex">
<?php
wp_register_style('gatecraft-ticket', GATECRAFT_URL . 'assets/ticket.css', [], GATECRAFT_VERSION);
wp_register_style('gatecraft-ticket-card', GATECRAFT_URL . 'assets/ticket-card.css', ['gatecraft-ticket'], GATECRAFT_VERSION);
print_page_styles(['gatecraft-ticket-card', ...$c['styles'], inline_css(css_vars(':root', ['--brand' => css_hex($brand), '--dark' => css_hex($dark), '--on' => css_hex($on)]) . $c['css'], ['gatecraft-ticket-card'])]);
?>
</head><body>
<header class="bar no-print">
  <div class="bar-in">
    <div><strong><?php echo esc_html( $ev['title'] ); ?></strong><span><?php echo esc_html( $count === 1 ? '1 ticket' : $count . ' tickets' ); ?> · booking <?php echo esc_html( $o['reference'] ); ?></span></div>
    <div class="bar-actions">
      <a class="b-grey" href="/order/<?php echo esc_attr( $o['public_token'] ); ?>">Back to booking</a>
      <button class="b-green" type="button" data-print>Save as PDF</button>
    </div>
  </div>
  <p class="bar-hint">In the window that opens, choose <strong>Save as PDF</strong> as the printer and keep <strong>Background graphics</strong> switched on. Each QR code works once, so keep the file to yourself.</p>
</header>

<main class="sheet">
<?php foreach ($tickets as $i => $t): ?>
  <?php include_template('public/partials/ticket_card', ['c' => $c, 'o' => $o, 'ev' => $ev, 't' => $t, 'i' => $i, 'count' => $count]); ?>
<?php endforeach; ?>

<?php if ($good): ?>
  <section class="good">
    <h2>Good to know</h2>
    <div class="good-grid">
      <?php foreach ($good as $h => $txt): ?><div><h3><?php echo esc_html( $h ); ?></h3><p><?php echo nl2br( esc_html( $txt ) ); ?></p></div><?php endforeach; ?>
    </div>
  </section>
<?php endif; ?>
  <?php if (!powered_by_hidden()): ?><footer class="tk-pw"><?php echo wp_kses( powered_by(), allowed_html() ); ?></footer><?php endif; ?>
</main>
<?php wp_register_script('gatecraft-ticket', GATECRAFT_URL . 'assets/js/ticket.js', [], GATECRAFT_VERSION, ['strategy' => 'defer']); wp_register_script('gatecraft-ticket-card', GATECRAFT_URL . 'assets/js/ticket-card.js', [], GATECRAFT_VERSION, ['strategy' => 'defer']); wp_print_scripts(['gatecraft-ticket', 'gatecraft-ticket-card']); ?>
</body></html>
