<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
$vars = ['pay_deadline' => fmt_dt($o['expires_at']), 'booking_reference' => $o['reference'], 'amount' => money((int)$o['total'])];
$banner = match ($o['status']) {
    'paid' => ['sb-green', 'Tickets confirmed', setting('msg_paid')],
    'awaiting_approval' => ['sb-blue', 'Request received', setting('msg_awaiting_approval')],
    'pending_payment' => awaiting_email_confirm($o)
        ? ['sb-amber', 'Check your email to get your tickets', 'We sent a link to ' . $o['buyer_email'] . '. Open it by {pay_deadline} to confirm your booking. Until then the places are held for you.']
        : (($o['pay_option'] ?? '') === 'Konbini' && $o['payment_method'] === 'stripe'
        ? ['sb-amber', 'Pay at the convenience store', 'Pay {amount} at the store by {pay_deadline}, using the payment slip from the payment page. Your QR tickets arrive by email as soon as the store confirms the payment.']
        : (stripe_debit_pending($o)
        ? ['sb-amber', 'Your bank payment is on its way', $o['pay_option'] === 'ACH bank debit'
            ? 'Your bank is confirming the ACH bank debit of {amount}. This usually takes a few business days. Your QR tickets arrive by email as soon as it is confirmed, and your places are held until then.'
            : 'Your bank is confirming the SEPA Direct Debit of {amount}. This usually takes a few working days. Your QR tickets arrive by email as soon as it is confirmed, and your places are held until then.']
        : ['sb-amber', $o['decided_at'] ? 'Approved. Complete payment to confirm.' : 'Complete your payment', setting('msg_pending_payment')])),
    'refunded' => ['sb-red', 'This booking was refunded', setting('msg_closed')],
    'rejected' => ['sb-red', 'Request declined', setting('msg_closed')],
    'expired' => ['sb-red', 'This reservation expired', setting('msg_closed')],
    default => ['sb-red', 'This booking was cancelled', setting('msg_closed')],
};
$count = count($tickets);
?>
<section class="wrap page stack-lg">
  <?php include_template('partials/flashes'); ?>
  <?php include_template('public/partials/announcements', ['announcements' => $announcements]); ?>
  <?php if ($justPaid && $o['status'] === 'pending_payment' && !in_array($o['pay_option'] ?? '', ['Konbini', ...array_column(STRIPE_DEBITS, 1)], true)): ?><div class="alert alert-info">Thanks. We are confirming your payment with the bank. This page updates in a few seconds.</div><span data-refresh="5" hidden></span><?php endif; ?>

  <section class="status-banner <?php echo esc_attr( $banner[0] ); ?>">
    <h1><?php echo esc_html( $banner[1] ); ?></h1>
    <p><?php echo esc_html( fill_vars($banner[2], $vars) ); ?></p>
    <?php if ($o['decision_note'] && in_array($o['status'], ['pending_payment', 'rejected', 'cancelled', 'refunded'], true)): ?><p class="small">Note from the organiser: <?php echo esc_html( $o['decision_note'] ); ?></p><?php endif; ?>
    <?php if (awaiting_email_confirm($o)): ?>
      <form class="row mt-8" method="post" action="<?php echo esc_attr( order_path($o['public_token'], '/confirm/resend') ); ?>"><?php echo wp_kses( csrf_field(), allowed_html() ); ?><button class="btn" type="submit">Send the email again</button></form>
    <?php elseif ($o['status'] === 'pending_payment' && $o['payment_method'] === 'stripe' && ($o['pay_option'] ?? '') === 'Konbini'): ?>
      <form class="row mt-8" method="post" action="<?php echo esc_attr( order_path($o['public_token'], '/pay') ); ?>"><?php echo wp_kses( csrf_field(), allowed_html() ); ?><button class="btn btn-primary btn-lg" type="submit">Show the payment slip</button></form>
    <?php elseif ($o['status'] === 'pending_payment' && $o['payment_method'] === 'paypal'): ?>
      <form class="row mt-8" method="post" action="<?php echo esc_attr( order_path($o['public_token'], '/pay') ); ?>"><?php echo wp_kses( csrf_field(), allowed_html() ); ?><button class="btn btn-primary btn-lg" type="submit">Pay <?php echo esc_html( money((int)$o['total']) ); ?> with PayPal</button></form>
    <?php elseif ($o['status'] === 'pending_payment' && (($o['payment_method'] === 'stripe' && !stripe_debit_pending($o)) || $o['payment_method'] === 'razorpay')): ?>
      <form class="row mt-8" method="post" action="<?php echo esc_attr( order_path($o['public_token'], '/pay') ); ?>"><?php echo wp_kses( csrf_field(), allowed_html() ); ?><button class="btn btn-primary btn-lg" type="submit">Pay <?php echo esc_html( money((int)$o['total']) ); ?></button></form>
    <?php elseif ($o['status'] === 'pending_payment'): ?>
      <?php
        $left = $o['expires_at'] ? max(0, lstrtotime($o['expires_at']) - lstrtotime(now())) : 0;
        $days = intdiv($left, 86400); $hrs = intdiv($left % 86400, 3600); $mins = intdiv($left % 3600, 60);
        $leftText = $days > 0 ? $days . ($days === 1 ? ' day ' : ' days ') . $hrs . ($hrs === 1 ? ' hour' : ' hours') : ($hrs > 0 ? $hrs . ($hrs === 1 ? ' hour ' : ' hours ') . $mins . ' min' : $mins . ' min');
        $steps = array_values(array_filter(array_map('trim', preg_split('/\R+/', order_pay_instructions($o))), 'strlen'));
      ?>
      <div class="paybox mt-8">
        <div class="paybox-head">
          <span class="paybox-flag">Action needed</span>
          <h2>Pay <?php echo esc_html( money((int)$o['total']) ); ?> by <?php echo esc_html( payment_label($o) ); ?></h2>
          <?php if ($o['expires_at']): ?><p class="paybox-deadline"><?php echo wp_kses( icon('clock'), allowed_html() ); ?> Pay by <strong><?php echo esc_html( fmt_dt($o['expires_at']) ); ?></strong> <span>(<?php echo esc_html( $leftText ); ?> left). After that your tickets are released.</span></p><?php endif; ?>
        </div>
        <div class="paybox-keys">
          <div class="paybox-key">
            <span class="k">Amount to pay</span>
            <span class="big"><?php echo esc_html( money((int)$o['total']) ); ?></span>
            <button type="button" class="btn btn-sm" data-copy="<?php echo esc_attr( (string)(int)$o['total'] ); ?>" data-copied="Copied">Copy amount</button>
          </div>
          <div class="paybox-key">
            <span class="k">Your payment reference</span>
            <span class="big mono"><?php echo esc_html( $o['reference'] ); ?></span>
            <button type="button" class="btn btn-sm" data-copy="<?php echo esc_attr( $o['reference'] ); ?>" data-copied="Copied">Copy reference</button>
            <span class="hint">Include this reference in your payment message. It is how we find your payment.</span>
          </div>
        </div>
        <h3 class="paysteps-title">How to pay</h3>
        <ol class="paysteps">
          <?php foreach ($steps as $line): ?><li><?php echo esc_html( $line ); ?></li><?php endforeach; ?>
          <li>We check your payment and email your QR tickets. They also appear on this page.</li>
        </ol>
      </div>
    <?php elseif ($o['status'] === 'awaiting_approval' && $o['payment_method'] === 'offline'): ?>
      <p class="small">If approved, you will pay by <?php echo esc_html( payment_label($o) ); ?>. We will email the instructions.</p>
    <?php endif; ?>
  </section>

  <div class="event-layout">
    <div class="event-main">
      <?php if ($tickets): ?>
        <div class="row-between no-print">
          <h2><?php echo $count === 1 ? 'Your ticket' : 'Your tickets'; ?></h2>
          <div class="row">
            <a class="btn" href="<?php echo esc_attr( order_path($o['public_token'], '/calendar.ics') ); ?>"><?php echo wp_kses( icon('calendar'), allowed_html() ); ?> Add to calendar</a>
            <?php $gc_cal = event_with_venue((int)$o['event_id']); if ($gc_cal): ?><a class="btn" href="<?php echo esc_url( google_calendar_url($gc_cal) ); ?>" target="_blank" rel="noopener nofollow"><?php echo wp_kses( icon('calendar'), allowed_html() ); ?> Google Calendar</a><?php endif; ?>
            <a class="btn btn-save" href="<?php echo esc_attr( order_path($o['public_token'], '/tickets?print=1') ); ?>" target="_blank" rel="noopener"><?php echo wp_kses( icon('download'), allowed_html() ); ?> Download tickets (PDF)</a>
          </div>
        </div>
        <?php $tev = event_with_venue((int)$o['event_id']); $tc = ticket_card_ctx($o, $tev, $tickets); ?>
        <?php wp_enqueue_style('gatecraft-ticket-card', GATECRAFT_URL . 'assets/ticket-card.css', [], GATECRAFT_VERSION); foreach ($tc['styles'] as $gc_h) wp_enqueue_style($gc_h); inline_css($tc['css'] . '.tk-list{display:flex;flex-direction:column;gap:20px}.tk-list .tk{box-shadow:0 10px 30px rgba(15,23,42,.14)}', ['gatecraft-ticket-card']); ?>
        <div class="tk-list">
        <?php foreach ($tickets as $i => $t): ?>
          <?php include_template('public/partials/ticket_card', ['c' => $tc, 'o' => $o, 'ev' => $tev, 't' => $t, 'i' => $i, 'count' => $count]); ?>
          <?php if ($t['status'] === 'valid' && $t['checked_in_at'] === null) { echo '<div class="tk-wallet">'; slot('order_ticket', ['o' => $o, 't' => $t]); echo '</div>'; slot('order_ticket_transfer', ['o' => $o, 't' => $t]); } ?>
        <?php endforeach; ?>
        </div>
        <?php wp_enqueue_script('gatecraft-ticket-card', GATECRAFT_URL . 'assets/js/ticket-card.js', [], GATECRAFT_VERSION, ['in_footer' => true, 'strategy' => 'defer']); ?>
      <?php endif; ?>
      <?php if (!empty($transferred)): ?>
        <section class="card stack-sm tr-done" aria-label="Transferred tickets">
          <h2 class="h3"><?php echo count($transferred) === 1 ? 'Transferred ticket' : 'Transferred tickets'; ?></h2>
          <ul class="tr-done-list">
          <?php foreach ($transferred as $t): ?>
            <li><?php echo wp_kses( icon('check'), allowed_html() ); ?><span><?php echo esc_html( $t['category_name'] . ': transferred' . ($t['holder_name'] ? ' to ' . $t['holder_name'] : '') . ' on ' . fmt_dt($t['transferred_at']) . '. Its old QR code no longer works.' ); ?></span></li>
          <?php endforeach; ?>
          </ul>
        </section>
      <?php endif; ?>
      <?php if (!$tickets && empty($transferred) && $o['status'] !== 'paid'): ?>
        <div class="empty"><?php echo esc_html( in_array($o['status'], ['awaiting_approval', 'pending_payment'], true) ? 'Your QR tickets appear here, and in your inbox, as soon as the booking is confirmed.' : 'There are no valid tickets in this booking.' ); ?></div>
      <?php endif; ?>
    </div>

    <aside class="order-aside">
      <div class="row-between"><h2>Booking <span class="mono"><?php echo esc_html( $o['reference'] ); ?></span></h2><?php echo wp_kses( order_badge($o), allowed_html() ); ?></div>
      <a class="strong" href="/e/<?php echo esc_attr( $o['event_slug'] ); ?>"><?php echo esc_html( $o['event_title'] ); ?></a>
      <?php $gc_shareEv = line_share_on() ? q1('SELECT status, visibility FROM {events} WHERE id = ?', [$o['event_id']]) : null; ?>
      <?php if ($gc_shareEv && share_event_ok($gc_shareEv)): ?><?php echo wp_kses( line_share_button(url('/e/' . $o['event_slug']), 'Tell friends on LINE'), allowed_html() ); ?><?php endif; ?>
      <p class="small muted"><?php echo esc_html( fmt_dt($o['starts_at'], $o) ); ?><?php if ($o['venue_name']): ?><br><?php echo esc_html( implode(', ', array_filter([$o['venue_name'], $o['venue_address'], $o['venue_city']])) ); ?><?php endif; ?></p>
      <div class="summary">
        <?php foreach ($items as $it): ?>
          <div class="line small"><span><?php echo (int)$it['qty']; ?> × <?php echo esc_html( $it['category_name'] ); ?></span><span><?php echo (int)$it['unit_price'] > 0 ? esc_html(money($it['qty'] * $it['unit_price'])) : 'Free'; ?></span></div>
        <?php endforeach; ?>
        <?php if ((int)$o['discount_amount'] > 0): ?><div class="line small disc"><span>Discount</span><span>-<?php echo esc_html( money((int)$o['discount_amount']) ); ?></span></div><?php endif; ?>
        <?php if (order_tax_label($o) !== '' && (int)$o['tax_amount'] > 0): ?><div class="line small"><span><?php echo esc_html( order_tax_label($o) ); ?></span><span><?php echo esc_html( ($o['tax_mode'] === 'exclusive' ? '+' : '') . money((int)$o['tax_amount']) ); ?></span></div><?php endif; ?>
        <div class="line total"><span>Total</span><span><?php echo (int)$o['total'] > 0 ? esc_html(money((int)$o['total'])) : 'Free'; ?></span></div>
      </div>
      <?php if (!empty($o['invoice_number']) && feature('invoices')): ?><a class="btn btn-block" href="<?php echo esc_attr( order_path($o['public_token'], '/invoice') ); ?>" target="_blank" rel="noopener"><?php echo wp_kses( icon('download'), allowed_html() ); ?> Invoice <?php echo esc_html( $o['invoice_number'] ); ?></a><?php endif; ?>
      <p class="tiny muted">Keep this page private. Anyone with the link can open these tickets.<?php echo current_buyer() ? '' : ' Sign in with the same email to see them under My tickets.'; ?></p>
    </aside>
  </div>
</section>
