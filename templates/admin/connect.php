<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
/**
 * Set up one integration: status, a waiting change, the steps to get the keys, the form, and Disconnect (connect.php).
 * @var string $svc @var array $def @var string $source @var bool $locked @var ?array $pending @var array $status @var bool $public @var array $notes
 * @var bool $waits @var bool $canStore @var int $openDelayed
 */
[$ok, $lines, $warn] = $status;
$name = $def['name'];
$why = [
    'stripe' => 'Card payments, Apple Pay and Google Pay, konbini, PayPay and the European bank methods all go through Stripe.',
    'paypal' => 'Buyers pay on PayPal\'s own page, with their PayPal account or a card.',
    'razorpay' => 'Buyers in India pay with UPI, cards, netbanking or wallets on Razorpay\'s page.',
    'turnstile' => 'Stops bots from buying up tickets when demand is high, without puzzles for real people.',
][$svc] ?? (string)($def['about'] ?? '');
$copy = fn(string $v, string $label) => '<div class="copy-row"><input type="text" readonly value="' . esc_attr($v) . '" aria-label="' . esc_attr($label) . '" class="mono small"><button class="btn btn-sm" type="button" data-copy="' . esc_attr($v) . '">Copy</button></div>';
$canEdit = !$locked && $source !== 'file';
$by = $pending ? get_userdata((int)($pending['by'] ?? 0)) : null;
// Changing Stripe or Razorpay keys to another account: payments still on their way, and refunds of earlier payments.
$accountNote = in_array($svc, ['stripe', 'razorpay'], true) && ($pending || $source === 'admin');
?>
<div class="page-head"><div><p class="small"><a href="/admin/settings?tab=integrations"><?php echo wp_kses( icon('arrow-left'), allowed_html() ); ?> Integrations</a></p><h1><?php echo esc_html( $name ); ?></h1><p><?php echo esc_html( $why ); ?></p></div></div>

<section class="card stack-sm conn-status">
  <div class="row-between"><h2>Status</h2><?php echo wp_kses( $ok ? badge('ok', 'Connected') : ($source === 'none' ? badge('draft', 'Not set up') : badge('invalid', 'Needs attention')), allowed_html() ); ?></div>
  <?php if ($source === 'file'): ?><p class="small muted">The keys for this service are in wp-config.php on the server. Change them there, or remove them from wp-config.php to set them up here.</p><?php endif; ?>
  <?php if ($lines): ?><dl class="conn-lines"><?php foreach ($lines as $k => $v): ?><div><dt><?php echo esc_html( $k ); ?></dt><dd><?php echo esc_html( $v ); ?></dd></div><?php endforeach; ?></dl><?php endif; ?>
  <?php foreach ($warn as $w): ?><div class="alert alert-warn"><?php echo esc_html( $w ); ?></div><?php endforeach; ?>
  <?php foreach ($notes as [$text, $value]): ?><div class="alert alert-info"><span><?php echo esc_html( (string)$text ); ?></span><?php if ((string)$value !== ''): ?><?php echo wp_kses( $copy((string)$value, (string)$text), allowed_html() ); ?><?php endif; ?></div><?php endforeach; ?>
  <?php if ($source !== 'none'): ?><div class="row"><a class="btn btn-sm" href="/admin/connect/<?php echo esc_attr( $svc ); ?>"><?php echo wp_kses( icon('check'), allowed_html() ); ?> Check again</a></div><?php endif; ?>
</section>

<?php if ($pending): ?>
<section class="card stack-sm conn-pending" role="status">
  <h2>New keys are waiting</h2>
  <p><span><?php echo esc_html( 'New keys were saved on ' . fmt_dt(ldate('Y-m-d H:i:s', (int)$pending['at'])) . ($by ? ' by ' . ($by->display_name ?: $by->user_email) : '') . '.' ); ?></span>
    <strong><?php echo esc_html( 'They take effect on ' . fmt_dt(ldate('Y-m-d H:i:s', (int)$pending['due'])) . '.' ); ?></strong> <span>Until then the current keys stay in use.</span></p>
  <p class="small muted">This waiting time means someone who gets into an admin account cannot quietly send buyers' money somewhere else. If nobody on your team made this change, cancel it and change your admin passwords.</p>
  <?php if ($accountNote): ?><?php include_template('admin/connect_account_note', ['openDelayed' => $openDelayed]); ?><?php endif; ?>
  <form method="post" action="/admin/connect/<?php echo esc_attr( $svc ); ?>/cancel"><?php echo wp_kses( csrf_field(), allowed_html() ); ?><button class="btn btn-danger" type="submit">Cancel this change</button></form>
</section>
<?php endif; ?>

<?php if ($locked && $source !== 'file'): ?>
<section class="card"><p>Setting up services in the admin is switched off in wp-config.php (GATECRAFT_INTEGRATIONS_IN_CONFIG_ONLY). Add the keys to wp-config.php instead.</p></section>
<?php elseif ($canEdit && !$pending && !$canStore): ?>
<section class="card"><div class="alert alert-warn">Keys cannot be saved safely on this site yet, because its secret keys in wp-config.php are missing or still the sample ones. Add GATECRAFT_APP_KEY or set proper salts in wp-config.php, then come back here.</div></section>
<?php elseif ($canEdit && !$pending): ?>
<form method="post" action="/admin/connect/<?php echo esc_attr( $svc ); ?>" class="stack" enctype="multipart/form-data" autocomplete="off">
  <?php echo wp_kses( csrf_field(), allowed_html() ); ?>
  <section class="card stack">
    <h2><?php echo esc_html( $source === 'admin' ? 'Change the keys' : 'Set up ' . $name ); ?></h2>
    <?php if ($source === 'admin'): ?><p class="small muted">New keys take effect a day after you save them, and every admin is told. The current keys work until then.</p><?php endif; ?>
    <?php if ($source === 'none' && $waits): ?><div class="alert alert-info"><span><?php echo esc_html( 'This site already takes payments another way, or a service was disconnected in the last week. So ' . $name . ' takes effect a day after you save, and every admin is told.' ); ?></span> <span>This stops someone who gets into an admin account from quietly adding their own account.</span></div><?php endif; ?>
    <?php if ($accountNote): ?><?php include_template('admin/connect_account_note', ['openDelayed' => $openDelayed]); ?><?php endif; ?>
    <?php if (!empty($def['template'])): // an add-on's service prints its own steps and fields ?>
      <?php include_template((string)$def['template'], ['copy' => $copy]); ?>
    <?php else: ?>
    <ol class="conn-steps">
    <?php if ($svc === 'stripe'): ?>
      <li><span>Sign in to your Stripe account. To try Gatecraft first, use the account picker at the top left to switch to a sandbox (test mode). No real money moves there.</span> <a class="btn btn-sm conn-open" href="https://dashboard.stripe.com/apikeys" target="_blank" rel="noopener">Open Stripe <?php echo wp_kses( icon('external'), allowed_html() ); ?></a></li>
      <li>Open Developers, API keys. Under Standard keys, click Reveal next to Secret key and copy it. It starts with sk_test_ or sk_live_.</li>
      <li>Paste it below and save. Gatecraft checks the key with Stripe and makes its own webhook, so you do not need to copy anything else.</li>
      <li>For iDEAL, SEPA Direct Debit, konbini and the other methods, also switch them on in Stripe, under Settings, Payment methods. The status above shows which ones Stripe has on.</li>
    <?php elseif ($svc === 'paypal'): ?>
      <li><span>Sign in to the PayPal developer site with your PayPal business account and open Apps and Credentials.</span> <a class="btn btn-sm conn-open" href="https://developer.paypal.com/dashboard/applications" target="_blank" rel="noopener">Open PayPal <?php echo wp_kses( icon('external'), allowed_html() ); ?></a></li>
      <li>Choose Sandbox at the top to test with PayPal's test accounts, or Live for real payments. Choose the same below.</li>
      <li>Open the Default Application, or click Create App and name it Gatecraft. Copy the Client ID, then click Show next to Secret and copy it.</li>
      <li>Paste both below and save. Gatecraft checks them with PayPal and makes its own webhook.</li>
    <?php elseif ($svc === 'razorpay'): ?>
      <li><span>Sign in to the Razorpay Dashboard. To try Gatecraft first, switch to Test Mode at the top. No real money moves there.</span> <a class="btn btn-sm conn-open" href="https://dashboard.razorpay.com/app/website-app-settings/api-keys" target="_blank" rel="noopener">Open Razorpay <?php echo wp_kses( icon('external'), allowed_html() ); ?></a></li>
      <li>Open Accounts and Settings, API Keys, and generate a key. Copy the Key ID (it starts with rzp_test_ or rzp_live_) and the Key Secret.</li>
      <li>Paste both below and save. Gatecraft checks them with Razorpay and makes a webhook secret for you.</li>
      <li>After saving, this page shows the webhook address, the secret and the events once. Add them in Razorpay, under Accounts and Settings, Webhooks.</li>
    <?php elseif ($svc === 'turnstile'): ?>
      <li><span>Sign in to Cloudflare and open Turnstile. A free account is enough; your site does not need to use Cloudflare.</span></li>
      <li><span>Click Add widget, add this site's domain and choose Managed.</span> <?php echo wp_kses( $copy((string)wp_parse_url(home_url('/'), PHP_URL_HOST), 'Domain'), allowed_html() ); ?></li>
      <li>Copy the Site key and the Secret key, paste them below and save. Then switch the check on for each event that needs it.</li>
    <?php endif; ?>
    </ol>
    <?php if (in_array($svc, ['stripe', 'paypal'], true) && !$public): ?>
      <div class="alert alert-info">This site is not on a public https address, so Stripe and PayPal cannot send it messages. You can still connect and take payments; the webhook is made when the site moves to its public address and you save again.</div>
    <?php endif; ?>
    <div class="form-grid">
    <?php if ($svc === 'stripe'): ?>
      <?php echo wp_kses( field('password', 'stripe_secret', 'Secret key', '', ['autocomplete' => 'new-password', 'maxlength' => 255, 'required' => true, 'placeholder' => 'sk_test_… or sk_live_…', 'class' => 'span-all']), allowed_html() ); ?>
    <?php elseif ($svc === 'paypal'): ?>
      <?php echo wp_kses( field('select', 'paypal_mode', 'PayPal environment', cfg('paypal_sandbox') ? 'sandbox' : 'live', ['options' => ['sandbox' => 'Sandbox, for testing', 'live' => 'Live payments']]), allowed_html() ); ?>
      <?php echo wp_kses( field('text', 'paypal_client_id', 'Client ID', '', ['autocomplete' => 'off', 'maxlength' => 128, 'required' => true]), allowed_html() ); ?>
      <?php echo wp_kses( field('password', 'paypal_secret', 'Secret', '', ['autocomplete' => 'new-password', 'maxlength' => 128, 'required' => true]), allowed_html() ); ?>
    <?php elseif ($svc === 'razorpay'): ?>
      <?php echo wp_kses( field('text', 'razorpay_key_id', 'Key ID', '', ['autocomplete' => 'off', 'maxlength' => 60, 'required' => true, 'placeholder' => 'rzp_test_… or rzp_live_…']), allowed_html() ); ?>
      <?php echo wp_kses( field('password', 'razorpay_key_secret', 'Key Secret', '', ['autocomplete' => 'new-password', 'maxlength' => 80, 'required' => true]), allowed_html() ); ?>
    <?php elseif ($svc === 'turnstile'): ?>
      <?php echo wp_kses( field('text', 'turnstile_site_key', 'Site key', '', ['autocomplete' => 'off', 'maxlength' => 80, 'required' => true, 'placeholder' => '0x…']), allowed_html() ); ?>
      <?php echo wp_kses( field('password', 'turnstile_secret', 'Secret key', '', ['autocomplete' => 'new-password', 'maxlength' => 140, 'required' => true, 'placeholder' => '0x…']), allowed_html() ); ?>
    <?php endif; ?>
    </div>
    <?php endif; ?>
    <p class="small muted">Keys are checked with the service before they are saved, stored encrypted, and never shown again. You will be asked to confirm it's you.</p>
  </section>
  <div class="form-actions"><a class="btn btn-cancel" href="/admin/settings?tab=integrations">Cancel</a><button class="btn btn-save" type="submit"><?php echo esc_html( $source === 'admin' ? 'Save new keys' : 'Check and connect' ); ?></button></div>
</form>
<?php endif; ?>

<?php if ($source === 'admin' && !$locked): ?>
<section class="card stack-sm">
  <h2>Disconnect</h2>
  <p class="small muted"><span><?php echo esc_html( $svc === 'stripe' ? 'Removes the saved keys at once and deletes Gatecraft\'s webhook in Stripe.' : 'Removes the saved keys at once.' ); ?></span> <?php if (in_array($svc, ['stripe', 'paypal', 'razorpay'], true)): ?><span>Buyers can no longer pay this way until it is set up again.</span> <?php endif; ?><span>Setting it up again within a week waits a day, like any change.</span></p>
  <form method="post" action="/admin/connect/<?php echo esc_attr( $svc ); ?>/remove"><?php echo wp_kses( csrf_field(), allowed_html() ); ?><button class="btn btn-danger" type="submit">Disconnect</button></form>
</section>
<?php endif; ?>
