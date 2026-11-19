<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
/** @var ?array $pay @var ?array $info @var string $heading @var array $paras @var ?array $button @var ?array $order @var array $items @var array $tickets */
// Colours for inline CSS: strict hex only (css_hex()), with a fixed fallback.
$brand = css_hex(brand_color(), '#0b0b0c');
$on = css_hex(brand_on_color(), '#ffffff');
$logo = upload_url(setting('brand_logo_dark') ?: setting('brand_logo'));
$when = $order ? fmt_dt($order['starts_at'], $order) : '';
$where = $order ? implode(', ', array_filter([$order['venue_name'], $order['venue_city']])) : '';
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><title><?php echo esc_html( $heading ); ?></title></head>
<body style="margin:0;padding:0;background:#f4f5f7;font-family:Inter,-apple-system,Segoe UI,Roboto,Helvetica,Arial,sans-serif;color:#111827">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f4f5f7;padding:24px 12px">
<tr><td align="center">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:600px;background:#ffffff;border-radius:14px;overflow:hidden;border:1px solid #e5e7eb">
  <tr><td style="background:<?php echo esc_attr( css_hex($brand, '#0b0b0c') ); ?>;padding:22px 28px;color:<?php echo esc_attr( css_hex($on, '#ffffff') ); ?>;font-size:18px;font-weight:700">
    <?php if ($logo): ?><img src="<?php echo esc_url( url($logo) ); ?>" alt="<?php echo esc_attr( setting('brand_name') ); ?>" height="32" style="height:32px;vertical-align:middle;border:0"><?php else: ?><?php echo esc_html( setting('brand_name') ); ?><?php endif; ?>
  </td></tr>
  <tr><td style="padding:28px">
    <h1 style="margin:0 0 14px;font-size:22px;line-height:1.3;color:#111827"><?php echo esc_html( $heading ); ?></h1>
    <?php if (!empty($rich)): ?><div style="font-size:15px;line-height:1.65;color:#374151"><?php echo wp_kses( $rich, rich_allowed_html() ); ?></div><?php endif; ?>
    <?php foreach ($paras as $p): ?><p style="margin:0 0 12px;font-size:15px;line-height:1.6;color:#374151"><?php echo esc_html( $p ); ?></p><?php endforeach; ?>

    <?php if ($order): ?>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:18px 0;background:#f9fafb;border:1px solid #eef0f3;border-radius:10px">
      <tr><td style="padding:16px 18px;font-size:14px;line-height:1.6;color:#374151">
        <strong style="font-size:15px;color:#111827"><?php echo esc_html( $order['event_title'] ); ?></strong><br>
        <?php echo esc_html( $when ); ?><?php if ($where): ?><br><?php echo esc_html( $where ); ?><?php endif; ?>
        <br><span style="color:#6b7280">Reference <?php echo esc_html( $order['reference'] ); ?></span>
        <?php $gc_cal = !empty($order['event_id']) ? event_with_venue((int)$order['event_id']) : null; if ($gc_cal): ?><br><a href="<?php echo esc_url( google_calendar_url($gc_cal) ); ?>" style="color:#2563eb">Add to Google Calendar</a><?php endif; ?>
      </td></tr>
      <?php if ($items): ?><tr><td style="padding:0 18px 14px">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;color:#374151">
          <?php foreach ($items as $it): ?>
          <tr><td style="padding:4px 0"><?php echo (int)$it['qty']; ?> x <?php echo esc_html( $it['category_name'] ); ?></td>
              <td align="right" style="padding:4px 0"><?php echo esc_html( $it['unit_price'] > 0 ? money($it['qty'] * $it['unit_price']) : 'Free' ); ?></td></tr>
          <?php endforeach; ?>
          <?php if ((int)$order['discount_amount'] > 0): ?><tr><td style="padding:4px 0;color:#059669">Discount</td><td align="right" style="padding:4px 0;color:#059669">-<?php echo esc_html( money((int)$order['discount_amount']) ); ?></td></tr><?php endif; ?>
          <?php if (order_tax_label($order) !== '' && (int)($order['tax_amount'] ?? 0) > 0): ?><tr><td style="padding:4px 0;color:#6b7280"><?php echo esc_html( order_tax_label($order) ); ?></td><td align="right" style="padding:4px 0;color:#6b7280"><?php echo esc_html( ($order['tax_mode'] === 'exclusive' ? '+' : '') . money((int)$order['tax_amount']) ); ?></td></tr><?php endif; ?>
          <tr><td style="padding:8px 0 0;border-top:1px solid #e5e7eb;font-weight:700">Total</td><td align="right" style="padding:8px 0 0;border-top:1px solid #e5e7eb;font-weight:700"><?php echo esc_html( (int)$order['total'] > 0 ? money((int)$order['total']) : 'Free' ); ?></td></tr>
        </table>
      </td></tr><?php endif; ?>
      <?php if (!empty($order['invoice_number']) && $order['status'] === 'paid' && feature('invoices')): ?><tr><td style="padding:0 18px 14px;font-size:13px"><a href="<?php echo esc_url( url('/order/' . $order['public_token'] . '/invoice') ); ?>" style="color:#374151;font-weight:600">Invoice <?php echo esc_html( $order['invoice_number'] ); ?></a></td></tr><?php endif; ?>
    </table>
    <?php endif; ?>

    <?php if (!empty($pay)): ?>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:18px 0;background:#fffbeb;border:2px solid #f59e0b;border-radius:14px">
      <tr><td style="padding:18px 20px 6px">
        <span style="display:inline-block;background:#f59e0b;color:#fff;font-size:11px;font-weight:800;letter-spacing:.08em;text-transform:uppercase;padding:4px 10px;border-radius:999px">Action needed</span>
        <div style="margin:10px 0 0;font-size:20px;line-height:1.3;font-weight:800;color:#78350f">Pay <?php echo esc_html( $pay['amount'] ); ?> by <?php echo esc_html( $pay['method'] ); ?></div>
        <?php if ($pay['deadline'] !== ''): ?><div style="margin:6px 0 0;font-size:14px;color:#92400e">Please pay before <strong><?php echo esc_html( $pay['deadline'] ); ?></strong>. After that the tickets are released.</div><?php endif; ?>
      </td></tr>
      <tr><td style="padding:8px 20px 6px">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr>
          <td width="50%" style="padding:6px 6px 6px 0"><div style="background:#fff;border:1px solid #fde68a;border-radius:10px;padding:12px 14px"><div style="font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#92400e">Amount</div><div style="font-size:22px;font-weight:800;color:#111827"><?php echo esc_html( $pay['amount'] ); ?></div></div></td>
          <td width="50%" style="padding:6px 0 6px 6px"><div style="background:#fff;border:1px solid #fde68a;border-radius:10px;padding:12px 14px"><div style="font-size:11px;font-weight:700;letter-spacing:.06em;text-transform:uppercase;color:#92400e">Booking reference</div><div style="font-size:20px;font-weight:800;color:#111827;font-family:Menlo,Consolas,monospace;letter-spacing:.06em"><?php echo esc_html( $pay['reference'] ); ?></div></div></td>
        </tr></table>
      </td></tr>
      <tr><td style="padding:6px 20px 18px">
        <div style="font-size:13px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;color:#78350f;margin:8px 0 6px">How to pay</div>
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0">
          <?php foreach ($pay['steps'] as $i => $st): ?>
          <tr><td width="34" valign="top" style="padding:5px 0"><div style="width:24px;height:24px;line-height:24px;border-radius:50%;background:#f59e0b;color:#fff;text-align:center;font-size:13px;font-weight:800"><?php echo esc_html( $i + 1 ); ?></div></td>
              <td valign="top" style="padding:5px 0;font-size:15px;line-height:1.5;color:#451a03"><?php echo esc_html( $st ); ?></td></tr>
          <?php endforeach; ?>
        </table>
      </td></tr>
    </table>
    <?php endif; ?>

    <?php if (!empty($info)): ?>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:18px 0;background:#eff6ff;border:1px solid #bfdbfe;border-radius:14px">
      <tr><td style="padding:16px 20px 6px;font-size:13px;font-weight:800;letter-spacing:.06em;text-transform:uppercase;color:#1e3a8a">Event details</td></tr>
      <tr><td style="padding:0 20px 14px">
        <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="font-size:14px;line-height:1.5">
          <?php foreach ($info['rows'] as $r): $gc_link = preg_match('#^https?://#i', $r[1]); ?>
          <tr><td width="96" valign="top" style="padding:6px 10px 6px 0;color:#475569;font-weight:700"><?php echo esc_html( $r[0] ); ?></td>
              <td valign="top" style="padding:6px 0;color:#0f172a"><?php if ($gc_link): ?><a href="<?php echo esc_url( $r[1] ); ?>" style="color:#1d4ed8;word-break:break-all"><?php echo esc_html( $r[1] ); ?></a><?php else: ?><?php echo esc_html( $r[1] ); ?><?php endif; ?></td></tr>
          <?php endforeach; ?>
        </table>
        <?php if ($info['note'] !== ''): ?><div style="margin-top:10px;padding-top:10px;border-top:1px solid #bfdbfe;font-size:14px;line-height:1.6;color:#1e293b"><?php echo nl2br(esc_html( $info['note'] )); ?></div><?php endif; ?>
      </td></tr>
    </table>
    <?php endif; ?>

    <?php if ($button): ?>
    <table role="presentation" cellpadding="0" cellspacing="0" style="margin:8px 0 20px"><tr><td style="border-radius:10px;background:<?php echo esc_attr( css_hex($brand, '#0b0b0c') ); ?>">
      <a href="<?php echo esc_url( $button[1] ); ?>" style="display:inline-block;padding:13px 22px;font-size:15px;font-weight:600;color:<?php echo esc_attr( css_hex($on, '#ffffff') ); ?>;text-decoration:none;border-radius:10px"><?php echo esc_html( $button[0] ); ?></a>
    </td></tr></table>
    <?php endif; ?>

    <?php foreach ($tickets as $i => $t): ?>
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin:0 0 12px;border:1px dashed #cbd5e1;border-radius:12px">
      <tr><td width="150" style="padding:14px"><img src="cid:qr-<?php echo esc_attr( $t['code'] ); ?>" width="130" height="130" alt="QR code for ticket <?php echo esc_attr( format_code($t['code']) ); ?>" style="display:block;border:0"></td>
          <td style="padding:14px 14px 14px 0;font-size:14px;line-height:1.6;color:#374151">
            <span style="color:#6b7280;font-size:12px;text-transform:uppercase;letter-spacing:.06em">Ticket <?php echo esc_html( $i + 1 ); ?> of <?php echo esc_html( count($tickets) ); ?></span><br>
            <strong style="color:#111827;font-size:16px"><?php echo esc_html( $t['category_name'] ); ?></strong><br>
            <?php echo esc_html( $order['buyer_name'] ); ?><br>
            <span style="font-family:Menlo,Consolas,monospace;font-size:14px;letter-spacing:.08em"><?php echo esc_html( format_code($t['code']) ); ?></span>
          </td></tr>
    </table>
    <?php endforeach; ?>

    <?php if ($tickets && $order): ?><p style="margin:0 0 12px;font-size:14px;line-height:1.6"><a href="<?php echo esc_url( url('/order/' . $order['public_token'] . '/tickets?print=1') ); ?>" style="color:<?php echo esc_attr( css_hex($brand, '#0b0b0c') ); ?>;font-weight:700">Download printable tickets (PDF)</a></p><?php endif; ?>

    <?php if ($button): ?><p style="margin:18px 0 0;font-size:13px;color:#6b7280;line-height:1.6">If the button does not work, copy this link into your browser:<br><span style="word-break:break-all"><?php echo esc_html( $button[1] ); ?></span></p><?php endif; ?>
  </td></tr>
  <tr><td style="padding:18px 28px;background:#f9fafb;border-top:1px solid #eef0f3;font-size:12px;color:#6b7280;line-height:1.6">
    <?php echo esc_html( setting('footer_text') ?: setting('brand_name') ); ?>
    <?php if (setting('email_footer')): ?><br><?php echo esc_html( setting('email_footer') ); ?><?php endif; ?>
    <?php if (setting('support_email')): ?><br>Questions? Reply to this email or write to <?php echo esc_html( setting('support_email') ); ?>.<?php endif; ?>
    <?php if (!empty($audience_foot)): ?><br><br><?php echo esc_html( $audience_foot['text'] ); ?><?php if ($audience_foot['link'] !== ''): ?> <a href="<?php echo esc_url( $audience_foot['link'] ); ?>" style="color:#6b7280;text-decoration:underline"><?php echo esc_html( $audience_foot['label'] ); ?></a><?php endif; ?><?php endif; ?>
  </td></tr>
</table>
<?php if (!powered_by_hidden()): ?><p style="margin:14px 0 0;font-size:11px;line-height:1.5;text-align:center;color:#9ca3af"><?php echo wp_kses( powered_by_email(), allowed_html() ); ?></p><?php endif; ?>
</td></tr></table>
</body></html>
