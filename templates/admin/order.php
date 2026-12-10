<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
$answers = answers_list($o['answers']);
$st = $o['status'];
$pay = $o['payment_method'] === 'stripe' ? 'Card (Stripe)' : (payment_label($o) ?: 'Not chosen');
// Tickets passed on to someone else: voiding the booking voids them too, so staff see who holds them and confirm it.
$gc_moved = array_values(array_filter($tickets, fn($t) => !empty($t['holder_token']) && $t['status'] === 'valid'));
?>
<div class="page-head">
  <div>
    <a class="back" href="/admin/orders"><?php echo wp_kses( icon('arrow-left'), allowed_html() ); ?> Bookings</a>
    <h1 class="mt-8">Booking <span class="mono"><?php echo esc_html( $o['reference'] ); ?></span></h1>
    <div class="row small muted mt-8"><?php echo wp_kses( order_badge($o), allowed_html() ); ?> Created <?php echo esc_html( fmt_dt($o['created_at']) ); ?><?php echo $o['paid_at'] ? ' · Paid ' . esc_html(fmt_dt($o['paid_at'])) : ''; ?></div>
  </div>
  <a class="btn" href="/order/<?php echo esc_attr( $o['public_token'] ); ?>" target="_blank"><?php echo wp_kses( icon('external'), allowed_html() ); ?> Buyer's view</a>
</div>

<div class="split">
  <div class="main stack">
    <section class="card stack-sm">
      <h2>Buyer</h2>
      <p><strong><?php echo esc_html( $o['buyer_name'] ); ?></strong><br><?php if ($o['buyer_email'] !== ''): ?><a href="mailto:<?php echo esc_attr( $o['buyer_email'] ); ?>"><?php echo esc_html( $o['buyer_email'] ); ?></a><?php else: ?><span class="muted">No email</span><?php endif; ?><?php echo $o['buyer_phone'] ? '<br>' . esc_html($o['buyer_phone']) : ''; ?></p>
      <?php if (!empty($o['created_by'])): $by = q1('SELECT u.display_name, u.user_email FROM {wpusers} u WHERE u.ID = ?', [$o['created_by']]); ?>
      <p class="small muted"><?php echo esc_html( 'Added by ' . ($by ? ($by['display_name'] ?: $by['user_email']) : 'staff') . ' · ' . payment_label($o) ); ?></p>
      <?php if (!empty($o['decision_note'])): ?><p class="small"><?php echo esc_html( $o['decision_note'] ); ?></p><?php endif; ?>
      <?php else: ?>
      <p class="small muted"><?php echo esc_html( $o['user_id'] || $o['customer_id'] ? 'Signed in with an account' : 'Guest checkout' ); ?></p>
      <?php endif; ?>
    </section>

    <section class="card card-flush">
      <div class="card-head"><h2>Items</h2><a class="small strong" href="/admin/events/<?php echo (int)$o['event_id']; ?>"><?php echo esc_html( $o['event_title'] ); ?>, <?php echo esc_html( fmt_date($o['starts_at'], $o) ); ?></a></div>
      <div class="card-body summary">
        <?php foreach ($items as $it): ?><div class="line"><span><?php echo (int)$it['qty']; ?> × <?php echo esc_html( $it['category_name'] ); ?></span><span><?php echo esc_html( money($it['qty'] * $it['unit_price']) ); ?></span></div><?php endforeach; ?>
        <?php if ((int)$o['discount_amount'] > 0): ?><div class="line disc"><span>Discount<?php echo $discount ? ': ' . esc_html($discount['code'] ?: $discount['name']) : ''; ?></span><span>-<?php echo esc_html( money((int)$o['discount_amount']) ); ?></span></div><?php endif; ?>
        <?php if (order_tax_label($o) !== '' && (int)$o['tax_amount'] > 0): ?><div class="line"><span><?php echo esc_html( order_tax_label($o) ); ?></span><span><?php echo esc_html( ($o['tax_mode'] === 'exclusive' ? '+' : '') . money((int)$o['tax_amount']) ); ?></span></div><?php endif; ?>
        <div class="line total"><span>Total</span><span><?php echo esc_html( money((int)$o['total']) ); ?></span></div>
        <?php if (!empty($o['invoice_number']) && feature('invoices')): ?><span class="small">Invoice <a class="strong" href="/order/<?php echo esc_attr( $o['public_token'] ); ?>/invoice" target="_blank" rel="noopener"><?php echo esc_html( $o['invoice_number'] ); ?></a><?php echo $o['buyer_company'] ? ' · ' . esc_html($o['buyer_company']) : ''; ?><?php echo $o['buyer_tax_id'] ? ' · ' . esc_html($o['buyer_tax_id']) : ''; ?></span><?php endif; ?>
        <span class="small muted">Payment: <?php echo esc_html( $pay ); ?><?php echo $o['expires_at'] && in_array($st, ['pending_payment', 'awaiting_approval'], true) ? ' · Hold until ' . esc_html(fmt_dt($o['expires_at'])) : ''; ?></span>
      </div>
    </section>

    <?php if ($tickets): ?>
    <section class="card card-flush">
      <div class="card-head"><h2>Tickets</h2></div>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Code</th><th>Category</th><th>Status</th><th>Check-in</th><th></th></tr></thead>
        <tbody>
        <?php foreach ($tickets as $t): ?>
          <tr>
            <td class="mono small"><?php echo esc_html( format_code($t['code']) ); ?><?php if (!empty($t['holder_token'])): ?><div class="tiny muted tk-moved" translate="no"><?php echo esc_html( t('Transferred to') . ' ' . ((string)$t['holder_name'] !== '' ? $t['holder_name'] : t('No name given')) . ((string)$t['holder_email'] !== '' ? ' (' . $t['holder_email'] . ')' : '') . ', ' . fmt_dt($t['transferred_at']) ); ?></div><?php endif; ?></td><td class="small"><?php echo esc_html( $t['category_name'] ); ?></td>
            <td><?php echo wp_kses( badge($t['status'], $t['status'] === 'valid' ? 'Valid' : 'Void'), allowed_html() ); ?></td>
            <td class="small"><?php echo $t['checked_in_at'] ? esc_html(fmt_dt($t['checked_in_at'])) : 'Not yet'; ?></td>
            <td class="num"><?php if ($t['checked_in_at']): ?><form method="post" action="/admin/tickets/<?php echo (int)$t['id']; ?>/undo" class="inline-form" data-confirm="Undo this check-in?"><?php echo wp_kses( csrf_field(), allowed_html() ); ?><button class="btn btn-sm" type="submit">Undo check-in</button></form><?php endif; ?></td>
          </tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    </section>
    <?php endif; ?>

    <?php if ($answers): ?>
    <section class="card"><h2 class="mb-10">Answers</h2><?php foreach ($answers as $a): ?><div class="qa"><div class="q"><?php echo esc_html( $a['q'] ); ?></div><div><?php echo esc_html( $a['a'] !== '' ? $a['a'] : 'No answer' ); ?></div></div><?php endforeach; ?></section>
    <?php endif; ?>

    <section class="card card-flush">
      <div class="card-head"><h2>History</h2></div>
      <div class="table-wrap"><table class="table">
        <tbody>
        <tr><td class="small"><?php echo esc_html( fmt_dt($o['created_at']) ); ?></td><td>Booking placed</td><td class="small muted"><?php echo esc_html( $o['buyer_email'] ); ?></td></tr>
        <?php foreach (array_reverse($log) as $l): $d = json_decode((string)$l['details'], true) ?: []; ?>
          <tr><td class="small"><?php echo esc_html( fmt_dt($l['created_at']) ); ?></td><td><?php echo esc_html( ucfirst(str_replace(['order.', '_'], ['', ' '], $l['action'])) ); ?><?php echo !empty($d['note']) || !empty($d['reason']) ? ': ' . esc_html($d['note'] ?? $d['reason']) : ''; ?></td><td class="small muted"><?php echo esc_html( $l['who'] ?? 'System' ); ?></td></tr>
        <?php endforeach; ?>
        <?php foreach ($emails as $gc_m): ?>
          <tr><td class="small"><?php echo esc_html( fmt_dt($gc_m['created_at']) ); ?></td><td>Email: <?php echo esc_html( $gc_m['subject'] ); ?></td><td><?php echo wp_kses( badge($gc_m['status'] === 'sent' ? 'ok' : ($gc_m['status'] === 'failed' ? 'invalid' : 'draft'), ucfirst($gc_m['status'])), allowed_html() ); ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    </section>
  </div>

  <aside class="side stack">
    <?php slot('order_side', ['o' => $o]); ?>

    <?php if (in_array($st, ['pending_payment', 'expired'], true) && $o['payment_method'] !== 'free'): ?>
    <form class="card stack-sm act act-pay" method="post" action="/admin/orders/<?php echo (int)$o['id']; ?>/paid" data-confirm="Only continue if the money has reached you. The tickets are issued and the buyer is emailed straight away." data-confirm-title="Confirm payment received" data-confirm-ok="Yes, issue tickets" data-confirm-tone="ok" data-confirm-facts="<?php echo esc_attr( 'Amount::' . money((int)$o['total']) . '||Booking::' . $o['reference'] . '||Paid by::' . payment_label($o) ); ?>">
      <?php echo wp_kses( csrf_field(), allowed_html() ); ?>
      <h2>Confirm payment</h2>
      <p class="small muted"><?php echo $o['payment_method'] === 'offline' ? 'The buyer chose <strong>' . esc_html(payment_label($o)) . '</strong>. When you have received ' . esc_html(money((int)$o['total'])) . ', confirm it here.' : 'Use this if the payment reached you another way.'; ?> The booking is completed and the buyer gets their QR tickets by email straight away.<?php echo esc_html( $st === 'expired' ? ' The hold expired, so we check there is still capacity.' : '' ); ?></p>
      <button class="btn btn-save" type="submit">Payment received: issue tickets</button>
    </form>
    <?php endif; ?>

    <?php if (in_array($st, ['paid', 'pending_payment', 'awaiting_approval'], true)): ?>
    <form class="card stack-sm act act-mail" method="post" action="/admin/orders/<?php echo (int)$o['id']; ?>/resend">
      <?php echo wp_kses( csrf_field(), allowed_html() ); ?>
      <h2>Resend email</h2>
      <?php echo wp_kses( field('email', 'email', 'Send to', $o['buyer_email'], ['help' => 'Change it to correct a typo. The booking is updated.']), allowed_html() ); ?>
      <button class="btn" type="submit"><?php echo wp_kses( icon('mail'), allowed_html() ); ?> Resend <?php echo esc_html( $st === 'paid' ? 'tickets' : 'booking email' ); ?></button>
    </form>
    <?php endif; ?>

    <?php if (in_array($st, ['paid', 'pending_payment', 'awaiting_approval'], true)): ?>
    <details class="act-more">
      <summary class="card"><span><strong><?php echo esc_html( $st === 'paid' ? 'Refund or cancel' : 'Cancel this booking' ); ?></strong><span class="small muted"><?php echo esc_html( $st === 'paid' ? 'Void the tickets, with or without a refund' : 'Void the booking and release the seats' ); ?></span></span><span class="act-more-arrow" aria-hidden="true"></span></summary>
      <div class="stack">
    <?php endif; ?>
    <?php if ($st === 'paid'): ?>
    <form class="card stack-sm act act-refund" method="post" action="/admin/orders/<?php echo (int)$o['id']; ?>/refund" data-confirm="The tickets are voided and the booking is marked refunded. This cannot be undone." data-confirm-title="Refund this booking?" data-confirm-ok="Yes, refund" data-confirm-facts="<?php echo esc_attr( 'Amount::' . money((int)$o['total']) . '||Booking::' . $o['reference'] ); ?>">
      <?php echo wp_kses( csrf_field(), allowed_html() ); ?>
      <h2>Refund</h2>
      <p class="small muted"><?php echo esc_html( $o['payment_method'] === 'stripe' ? 'Refunds the card payment in full through Stripe, then voids the tickets.' : ($o['payment_method'] === 'razorpay' ? 'Refunds the payment in full through Razorpay, then voids the tickets.' : 'Voids the tickets and marks the booking refunded. Return the money to the buyer yourself.') ); ?></p>
      <?php echo wp_kses( field('text', 'reason', 'Reason (shown to the buyer)', '', ['maxlength' => 500]), allowed_html() ); ?>
      <?php if ($gc_moved): ?><?php echo wp_kses( field('checkbox', 'void_transferred', 'Also void the tickets transferred to someone else (see Tickets). Their holders are emailed if they gave an address.', false, ['required' => true, 'id' => 'refund_void_transferred']), allowed_html() ); ?><?php endif; ?>
      <button class="btn btn-danger" type="submit">Refund booking</button>
    </form>
    <?php endif; ?>

    <?php if (in_array($st, ['paid', 'pending_payment', 'awaiting_approval'], true)): ?>
    <form class="card stack-sm act act-cancel" method="post" action="/admin/orders/<?php echo (int)$o['id']; ?>/cancel" data-confirm="The tickets are voided and the seats are released. Money is not moved." data-confirm-title="Cancel this booking?" data-confirm-ok="Yes, cancel booking" data-confirm-facts="<?php echo esc_attr( 'Booking::' . $o['reference'] ); ?>">
      <?php echo wp_kses( csrf_field(), allowed_html() ); ?>
      <h2>Cancel booking</h2>
      <p class="small muted">Voids tickets and releases seats. Does not move any money<?php echo esc_html( $st === 'paid' ? '; use Refund for that' : '' ); ?>.</p>
      <?php echo wp_kses( field('text', 'reason', 'Reason (shown to the buyer)', '', ['maxlength' => 500, 'id' => 'cancel_reason']), allowed_html() ); ?>
      <?php echo wp_kses( field('checkbox', 'notify', 'Email the buyer', true), allowed_html() ); ?>
      <?php if ($gc_moved): ?><?php echo wp_kses( field('checkbox', 'void_transferred', 'Also void the tickets transferred to someone else (see Tickets). Their holders are emailed if they gave an address.', false, ['required' => true, 'id' => 'cancel_void_transferred']), allowed_html() ); ?><?php endif; ?>
      <button class="btn btn-danger" type="submit">Cancel booking</button>
    </form>
      </div>
    </details>
    <?php endif; ?>
  </aside>
</div>
