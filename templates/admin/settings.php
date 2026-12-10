<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
$gc_s = fn(string $k) => setting($k);
$toggle = fn(string $k, string $label, string $help = '') => '<div class="toggle-row"><div><label class="strong small" for="f_' . e($k) . '">' . e($label) . '</label>'
    . ($help ? '<span class="help">' . e($help) . '</span>' : '') . '</div><input type="checkbox" class="sw" id="f_' . e($k) . '" name="' . e($k) . '" value="1"' . (setting_on($k) ? ' checked' : '') . '></div>';
$actions = '<div class="form-actions"><a class="btn btn-cancel" href="/admin/settings?tab=' . e($tab) . '">Cancel</a><button class="btn btn-save" type="submit">Save changes</button></div>';
$upload = function (string $k, string $label, string $help) {
    $cur = upload_url(setting($k));
    return '<div class="stack-sm"><label class="small strong" for="u_' . e($k) . '">' . e($label) . '</label><div class="drop">'
        . ($cur ? '<img src="' . e($cur) . '" alt=""><label class="field-check"><input type="checkbox" name="remove_' . e($k) . '" value="1"><span>Remove</span></label>' : '')
        . '<input id="u_' . e($k) . '" type="file" name="' . e($k) . '" accept="image/jpeg,image/png,image/webp"><span>' . e($help) . '</span></div></div>';
};
$hours = fn(array $list, string $unit) => array_combine(array_map('strval', $list), array_map(fn($h) => $h . ' ' . $unit, $list));
?>
<div class="page-head"><div><h1>Settings</h1><p>Admins only. Every change is recorded in the audit log.</p></div></div>
<div class="settings-layout">
  <nav class="settings-nav" aria-label="Settings sections">
    <?php $gc_tabs = setting_tabs(); $about = $gc_tabs['about'] ?? null; unset($gc_tabs['about']); ?>
    <?php $tabIcons = ['branding' => 'star', 'content' => 'list', 'emails' => 'mail', 'checkout' => 'cart', 'notifications' => 'bell', 'security' => 'shield', 'integrations' => 'external', 'legal' => 'info', 'regional' => 'pin', 'about' => 'info']; ?>
    <?php foreach ($gc_tabs as $k => $l): ?><a class="<?php echo $tab === $k ? 'on' : ''; ?>" href="/admin/settings?tab=<?php echo esc_attr( $k ); ?>"<?php echo $tab === $k ? ' aria-current="page"' : ''; ?>><span class="sn-ic sn-<?php echo esc_attr( $k ); ?>"><?php echo wp_kses( icon($tabIcons[$k] ?? 'settings'), allowed_html() ); ?></span><?php echo esc_html( $l ); ?></a><?php endforeach; ?>
    <a href="/admin/users"><span class="sn-ic sn-users"><?php echo wp_kses( icon('users'), allowed_html() ); ?></span>Staff and roles</a>
    <?php if ($about !== null): ?><a class="<?php echo $tab === 'about' ? 'on' : ''; ?>" href="/admin/settings?tab=about"<?php echo $tab === 'about' ? ' aria-current="page"' : ''; ?>><span class="sn-ic sn-about"><?php echo wp_kses( icon('info'), allowed_html() ); ?></span><?php echo esc_html( $about ); ?></a><?php endif; ?>
  </nav>
  <div class="settings-body">

<?php if ($tab === 'branding'): ?>
  <form method="post" action="/admin/settings" enctype="multipart/form-data" class="stack">
    <?php echo wp_kses( csrf_field(), allowed_html() ); ?><input type="hidden" name="tab" value="branding">
    <section class="card form-grid">
      <div class="span-all"><h2>Ticket pages</h2><p class="sub">Your theme's header and footer surround every ticket page. Use the shortcodes <code>[gatecraft_events]</code> <code>[gatecraft_button event="page-address"]</code> and <code>[gatecraft_event slug="page-address"]</code> (the whole event page with booking) on any page or post, including Elementor's Shortcode widget.</p></div>
      <?php echo wp_kses( field('text', 'base_slug', 'Address of the ticket pages', $gc_s('base_slug'), ['required' => true, 'maxlength' => 40, 'help' => 'Events are listed at ' . home_url('/') . $gc_s('base_slug') . '/. Changing it breaks links people already have.']), allowed_html() ); ?>
      <div class="stack-sm"><span class="small strong">Ticket bar</span><?php echo wp_kses( field('checkbox', 'show_ticket_bar', 'Show the bar with All events, My tickets and Sign in above ticket pages', setting_on('show_ticket_bar')), allowed_html() ); ?></div>
    </section>
    <section class="card form-grid">
      <div class="span-all"><h2>Identity</h2><p class="sub">Your brand on the ticket pages, emails, tickets and calendar invites. The admin always uses the Gatecraft design.</p></div>
      <?php echo wp_kses( field('text', 'brand_name', 'Brand name', $gc_s('brand_name'), ['required' => true, 'maxlength' => 80]), allowed_html() ); ?>
      <?php echo wp_kses( field('text', 'brand_tagline', 'Tagline', $gc_s('brand_tagline'), ['maxlength' => 200]), allowed_html() ); ?>
      <?php echo wp_kses( field('select', 'ui_style', 'How public ticket pages look', $gc_s('ui_style'), ['options' => ['theme' => 'Match my WordPress theme (recommended)', 'theme_brand' => 'Match my theme, but use my brand colour', 'brand' => 'Gatecraft style with my brand colour and font'], 'help' => 'Match my theme uses your theme\'s fonts, colours, button colour and page background, so event pages look like the rest of your site. The brand colour and font below apply to the other two styles.']), allowed_html() ); ?>
      <?php echo wp_kses( field('select', 'font', 'Font', $gc_s('font'), ['options' => ['inter' => 'Inter (default)', 'system' => 'System font of each device']]), allowed_html() ); ?>
    </section>
    <section class="card form-grid">
      <div class="span-all"><h2>Logos and images</h2><p class="sub">JPG, PNG or WebP. Every image is re-encoded on upload to strip hidden data.</p></div>
      <?php echo wp_kses( $upload('brand_logo', 'Header logo', 'Wide format, at least 320 × 80 px. PNG with transparency works best.'), allowed_html() ); ?>
      <?php echo wp_kses( $upload('brand_logo_dark', 'Logo for dark backgrounds', 'Used on dark page headers, the email header and the printable tickets.'), allowed_html() ); ?>
      <?php echo wp_kses( $upload('brand_favicon', 'Browser tab icon', 'Square PNG, at least 64 × 64 px.'), allowed_html() ); ?>
      <?php echo wp_kses( $upload('default_cover', 'Default event cover', 'Used when an event has no cover image.'), allowed_html() ); ?>
      <?php echo wp_kses( $upload('hero_image', 'Home page banner image', 'Used when the home page top section is "Banner with image".'), allowed_html() ); ?>
    </section>
    <section class="card split">
      <div class="main stack">
        <div><h2>Colours and style</h2><p class="sub">Text on buttons switches between black and white automatically to stay readable.</p></div>
        <div class="stack-sm">
          <label class="small strong" for="f_brand_color">Brand colour</label>
          <div class="swatches">
            <?php foreach (['#0b0b0c', '#d40000', '#1f4b5e', '#4f46e5', '#1d4ed8', '#c2410c', '#7c3aed', '#15803d'] as $c): ?><button type="button" class="swatch" data-color="<?php echo esc_attr( $c ); ?>" aria-label="Use colour <?php echo esc_attr( $c ); ?>" aria-pressed="<?php echo $c === brand_color() ? 'true' : 'false'; ?>"></button><?php endforeach; ?>
            <button type="button" class="swatch-custom" data-brand-custom aria-label="Custom colour" title="Custom colour"><span aria-hidden="true"></span></button>
            <input id="f_brand_color" name="brand_color" type="text" value="<?php echo esc_attr( brand_color() ); ?>" class="w-140 mono" pattern="#[0-9a-fA-F]{6}" maxlength="7" required>
          </div>
        </div>
        <fieldset class="bare stack-sm"><legend class="small strong mb-8">Button shape</legend>
          <div class="row"><?php foreach (['rounded' => 'Rounded', 'pill' => 'Pill', 'square' => 'Square'] as $k => $l): ?><label class="pay-option"><input type="radio" name="button_shape" value="<?php echo esc_attr( $k ); ?>"<?php echo esc_html( $gc_s('button_shape') === $k ? ' checked' : '' ); ?>> <?php echo esc_html( $l ); ?></label><?php endforeach; ?></div>
        </fieldset>
        <?php echo wp_kses( field('select', 'header_style', 'Header style', $gc_s('header_style'), ['options' => ['light' => 'Light header', 'brand' => 'Brand colour header', 'dark' => 'Dark header']]), allowed_html() ); ?>
        <?php echo wp_kses( field('select', 'hero_style', 'Home page top section', $gc_s('hero_style'), ['options' => ['next' => 'Next event spotlight', 'solid' => 'Banner with headline and search', 'image' => 'Banner with image', 'none' => 'Nothing, events first'], 'help' => 'The spotlight shows your next event with its ticket prices. The banner suits an organiser with many events.']), allowed_html() ); ?>
        <fieldset class="bare stack-sm"><legend class="small strong mb-8">Event list layout</legend>
          <div class="view-pick" role="radiogroup" aria-label="Event list layout">
            <?php foreach (event_list_views() as $k => $l): ?>
            <label class="view-opt"><input type="radio" name="event_list_view" value="<?php echo esc_attr( $k ); ?>"<?php echo event_list_view() === $k ? ' checked' : ''; ?>><span class="view-ico view-ico-<?php echo esc_attr( $k ); ?>" aria-hidden="true"><i></i><i></i><i></i><i></i><i></i><i></i></span><span class="view-lbl"><?php echo esc_html( $l ); ?></span></label>
            <?php endforeach; ?>
          </div>
          <small class="help">How events are shown on the home page and in the events shortcode.</small>
        </fieldset>
      </div>
      <div class="side stack-sm">
        <span class="small strong">Live preview</span>
        <div class="brand-preview" data-brand-preview data-shape="<?php echo esc_attr( $gc_s('button_shape') ); ?>">
          <div class="pv-head"><span class="brand-mark"><?php echo esc_html( brand_initials() ); ?></span><span data-pv-name><?php echo esc_html( $gc_s('brand_name') ); ?></span></div>
          <div class="pv-hero"><strong class="lead">Upcoming events</strong><div class="small">Book in a minute</div></div>
          <div class="pv-body"><div class="card small"><strong>Sample event</strong><div class="muted">Sat 14 Nov · Sample venue</div></div><span class="pv-btn">Get tickets</span></div>
        </div>
      </div>
    </section>
    <?php slot('settings_branding_after'); ?>
    <?php echo wp_kses( $actions, allowed_html() ); ?>
  </form>

<?php elseif ($tab === 'content'): ?>
  <form method="post" action="/admin/settings" class="stack">
    <?php echo wp_kses( csrf_field(), allowed_html() ); ?><input type="hidden" name="tab" value="content">
    <section class="card form-grid">
      <div class="span-all"><h2>Home page</h2><p class="sub">The headline, introduction and search placeholder appear when the home page top section is a banner (Branding tab).</p></div>
      <?php echo wp_kses( field('text', 'home_headline', 'Headline', $gc_s('home_headline'), ['maxlength' => 160, 'class' => 'span-all']), allowed_html() ); ?>
      <?php echo wp_kses( field('textarea', 'home_intro', 'Introduction', $gc_s('home_intro'), ['rows' => 2, 'maxlength' => 400, 'class' => 'span-all']), allowed_html() ); ?>
      <?php echo wp_kses( field('text', 'search_placeholder', 'Search placeholder', $gc_s('search_placeholder'), ['maxlength' => 80]), allowed_html() ); ?>
      <?php echo wp_kses( field('text', 'empty_message', 'Message when there are no events', $gc_s('empty_message'), ['maxlength' => 300]), allowed_html() ); ?>
      <?php echo wp_kses( field('text', 'meta_description', 'Search engine description', $gc_s('meta_description'), ['maxlength' => 300, 'class' => 'span-all', 'help' => 'Shown under your site name in Google results.']), allowed_html() ); ?>
    </section>
    <section class="card form-grid">
      <div class="span-all"><h2>Ticket labels and notices</h2><p class="sub">Use {left} for the number left and {date} for the sale start.</p></div>
      <?php echo wp_kses( field('text', 'label_sold_out', 'Sold out label', $gc_s('label_sold_out'), ['maxlength' => 40]), allowed_html() ); ?>
      <?php echo wp_kses( field('text', 'label_low_stock', 'Low stock label', $gc_s('label_low_stock'), ['maxlength' => 60]), allowed_html() ); ?>
      <?php echo wp_kses( field('number', 'low_stock_threshold', 'Show low stock when fewer than', $gc_s('low_stock_threshold'), ['min' => 0]), allowed_html() ); ?>
      <?php echo wp_kses( field('text', 'label_upcoming', 'Not on sale yet label', $gc_s('label_upcoming'), ['maxlength' => 60]), allowed_html() ); ?>
      <?php echo wp_kses( field('text', 'btn_checkout', 'Checkout button', $gc_s('btn_checkout'), ['maxlength' => 40]), allowed_html() ); ?>
      <?php slot('settings_content_labels', ['s' => $gc_s]); ?>
    </section>
    <section class="card form-grid">
      <div class="span-all"><h2>Booking page messages</h2><p class="sub">Shown at the top of the booking page. {pay_deadline}, {amount} and {booking_reference} are available.</p></div>
      <?php echo wp_kses( field('textarea', 'msg_paid', 'Confirmed', $gc_s('msg_paid'), ['rows' => 2, 'maxlength' => 500]), allowed_html() ); ?>
      <?php slot('settings_content_messages', ['s' => $gc_s]); ?>
      <?php echo wp_kses( field('textarea', 'msg_pending_payment', 'Awaiting payment', $gc_s('msg_pending_payment'), ['rows' => 2, 'maxlength' => 500]), allowed_html() ); ?>
      <?php echo wp_kses( field('textarea', 'msg_closed', 'Cancelled, declined, expired or refunded', $gc_s('msg_closed'), ['rows' => 2, 'maxlength' => 500]), allowed_html() ); ?>
    </section>
    <section class="card form-grid">
      <div class="span-all"><h2>Footer and contact</h2></div>
      <?php echo wp_kses( field('text', 'footer_text', 'Footer text', $gc_s('footer_text'), ['maxlength' => 200, 'placeholder' => setting('brand_name')]), allowed_html() ); ?>
      <?php echo wp_kses( field('email', 'support_email', 'Support email', $gc_s('support_email')), allowed_html() ); ?>
      <?php echo wp_kses( field('text', 'support_phone', 'Support phone', $gc_s('support_phone'), ['maxlength' => 40]), allowed_html() ); ?>
      <?php echo wp_kses( field('url', 'social_instagram', 'Instagram', $gc_s('social_instagram'), ['placeholder' => 'https://instagram.com/…']), allowed_html() ); ?>
      <?php echo wp_kses( field('url', 'social_x', 'X', $gc_s('social_x'), ['placeholder' => 'https://x.com/…']), allowed_html() ); ?>
      <?php echo wp_kses( field('url', 'social_facebook', 'Facebook page', $gc_s('social_facebook'), ['placeholder' => 'https://facebook.com/…']), allowed_html() ); ?>
      <?php echo wp_kses( field('url', 'social_linkedin', 'LinkedIn', $gc_s('social_linkedin'), ['placeholder' => 'https://linkedin.com/company/…']), allowed_html() ); ?>
      <?php echo wp_kses( field('url', 'social_website', 'Website', $gc_s('social_website'), ['placeholder' => 'https://…']), allowed_html() ); ?>
      <?php echo wp_kses( field('textarea', 'footer_links', 'Other links', $gc_s('footer_links'), ['rows' => 3, 'class' => 'span-all', 'placeholder' => "Press kit | https://example.com/press\nContact us | mailto:hello@example.com", 'help' => 'One link per line, as: Label | https://address. An address can also start with mailto:. Up to ' . FOOTER_LINKS_MAX . ' links. Instagram, Facebook, X and LinkedIn show their own icons; the website and other links show a general icon.']), allowed_html() ); ?>
      <?php slot('settings_footer', ['s' => $gc_s, 'toggle' => $toggle]); ?>
    </section>
    <?php echo wp_kses( $actions, allowed_html() ); ?>
  </form>

<?php elseif ($tab === 'emails'):
    $t = email_template($tpl);
    $sample = sample_email_vars(); ?>
  <form method="post" action="/admin/settings" class="card form-grid">
    <?php echo wp_kses( csrf_field(), allowed_html() ); ?><input type="hidden" name="tab" value="emails">
    <div class="span-all"><h2>Sender</h2></div>
    <?php echo wp_kses( field('text', 'mail_from_name', 'From name', $gc_s('mail_from_name'), ['maxlength' => 80, 'placeholder' => setting('brand_name')]), allowed_html() ); ?>
    <?php echo wp_kses( field('email', 'mail_from_address', 'From address', $gc_s('mail_from_address'), ['placeholder' => 'WordPress default', 'help' => 'Leave empty to use WordPress or your SMTP plugin\'s sender. It must be allowed by your mail service.']), allowed_html() ); ?>
    <?php echo wp_kses( field('email', 'reply_to', 'Reply-to address', $gc_s('reply_to'), ['placeholder' => setting('support_email') ?: 'support@…']), allowed_html() ); ?>
    <?php echo wp_kses( field('text', 'email_footer', 'Email footer', $gc_s('email_footer'), ['maxlength' => 300]), allowed_html() ); ?>
    <div class="span-all"><?php echo wp_kses( $actions, allowed_html() ); ?></div>
  </form>
  <div class="split">
    <div class="card main stack">
      <div><h2>Templates</h2><p class="sub">Pick an email to edit its wording. Changes apply to emails sent from now on.</p></div>
      <nav class="tpl-list" aria-label="Email templates">
        <?php foreach (email_templates() as $gc_id => $d): $on = email_template($gc_id)['enabled']; ?>
          <a class="<?php echo $gc_id === $tpl ? 'on' : ''; ?>" href="/admin/settings?tab=emails&amp;tpl=<?php echo esc_attr( $gc_id ); ?>"><?php echo esc_html( $d['label'] ); ?><?php echo $on ? '' : ' <span class="badge badge-grey">Off</span>'; ?></a>
        <?php endforeach; ?>
      </nav>
      <form method="post" action="/admin/settings/emails" class="stack" data-tpl-editor data-sample="<?php echo esc_attr( wp_json_encode($sample) ); ?>">
        <?php echo wp_kses( csrf_field(), allowed_html() ); ?><input type="hidden" name="tpl" value="<?php echo esc_attr( $tpl ); ?>">
        <p class="small muted"><?php echo esc_html( $t['when'] ); ?></p>
        <?php if (!in_array($tpl, ['tickets', 'staff_alert'], true)): ?>
          <label class="field-check"><input type="checkbox" name="enabled" value="1"<?php echo esc_html( $t['enabled'] ? ' checked' : '' ); ?>><span>Send this email</span></label>
        <?php else: ?><input type="hidden" name="enabled" value="1"><?php endif; ?>
        <?php echo wp_kses( field('text', 'subject', 'Subject', $t['subject'], ['required' => true, 'maxlength' => 200]), allowed_html() ); ?>
        <?php echo wp_kses( field('text', 'heading', 'Heading', $t['heading'], ['required' => true, 'maxlength' => 200]), allowed_html() ); ?>
        <?php echo wp_kses( field('textarea', 'body', 'Message', $t['body'], ['required' => true, 'rows' => 7, 'maxlength' => 5000, 'help' => 'Each line becomes a paragraph. Empty variables are removed.']), allowed_html() ); ?>
        <?php echo wp_kses( field('text', 'button', 'Button label', $t['button'], ['maxlength' => 60, 'help' => 'Leave empty for no button.']), allowed_html() ); ?>
        <div class="stack-sm"><span class="small strong">Insert a variable</span><div class="row"><?php foreach (EMAIL_VARIABLES as $v): ?><button type="button" class="var-chip" data-var="<?php echo esc_attr( $v ); ?>">{<?php echo esc_html( $v ); ?>}</button><?php endforeach; ?></div></div>
        <div class="form-actions">
          <button class="btn" type="submit" name="reset" value="1" formnovalidate>Reset to default</button>
          <a class="btn btn-cancel" href="/admin/settings?tab=emails&amp;tpl=<?php echo esc_attr( $tpl ); ?>">Cancel</a>
          <button class="btn btn-save" type="submit">Save template</button>
        </div>
      </form>
      <form method="post" action="/admin/settings/emails/test"><?php echo wp_kses( csrf_field(), allowed_html() ); ?><input type="hidden" name="tpl" value="<?php echo esc_attr( $tpl ); ?>"><button class="btn btn-sm" type="submit"><?php echo wp_kses( icon('mail'), allowed_html() ); ?> Send a test to <?php echo esc_html( current_user()['email'] ); ?></button></form>
    </div>
    <div class="side stack-sm">
      <span class="small strong">Preview with sample data</span>
      <div class="email-preview">
        <p class="tiny"><strong>Subject:</strong> <span data-pv="subject"><?php echo esc_html( fill_vars($t['subject'], $sample) ); ?></span></p>
        <div class="mail mt-8">
          <div class="mail-head"><?php echo esc_html( setting('brand_name') ); ?></div>
          <div class="mail-body">
            <h4 data-pv="heading"><?php echo esc_html( fill_vars($t['heading'], $sample) ); ?></h4>
            <div class="prose" data-pv="body"><?php echo esc_html( fill_vars($t['body'], $sample) ); ?></div>
            <div class="card small"><strong>Sample event</strong><br><?php echo esc_html( $sample['event_date'] ); ?> · Sample venue<br>Reference SAMPLE01</div>
            <span class="btn btn-primary btn-sm w-auto" data-pv="button"<?php echo esc_html( $t['button'] === '' ? ' hidden' : '' ); ?>><?php echo esc_html( fill_vars($t['button'], $sample) ); ?></span>
            <?php if (!empty($t['qr'])): ?><div class="drop small">QR code tickets and a calendar invite are added here automatically.</div><?php endif; ?>
          </div>
        </div>
      </div>
    </div>
  </div>

<?php elseif ($tab === 'checkout'): ?>
  <form method="post" action="/admin/settings" class="stack">
    <?php echo wp_kses( csrf_field(), allowed_html() ); ?><input type="hidden" name="tab" value="checkout">
    <section class="card stack">
      <div><h2>Payment methods</h2><p class="sub">Buyers choose one of the methods you allow for each event. You can limit them per event on the event's Details tab.</p></div>
      <?php echo wp_kses( $toggle('pay_card', 'Card payment with Stripe', cfg('stripe_secret') ? 'Cards, Apple Pay and Google Pay on Stripe\'s secure page. Confirmed automatically.' : 'Set up Stripe first, under Settings, Integrations.'), allowed_html() ); ?>
      <?php echo wp_kses( $toggle('pay_paypal', 'PayPal', paypal_ready() ? 'Buyers pay on PayPal\'s page, with their PayPal account or a card, and the booking is confirmed once PayPal takes the payment. Refunds go back through PayPal from the booking page.' : 'Set up PayPal first, under Settings, Integrations.'), allowed_html() ); ?>
      <?php echo wp_kses( $toggle('pay_razorpay', 'Razorpay (India)', razorpay_ready() ? 'Buyers pay on Razorpay\'s page with UPI, cards, netbanking or wallets. Offered for events priced in Indian rupees. Refunds go back through Razorpay from the booking page.' : 'Set up Razorpay first, under Settings, Integrations.'), allowed_html() ); ?>
      <?php // Methods tied to a currency are described for every currency the site or its events sell in.
        $gc_curs = array_map('strtolower', array_merge([site_currency()], array_map('strval', q('SELECT DISTINCT currency FROM {events} WHERE currency IS NOT NULL')->fetchAll(Result::COLUMN))));
        $jpy = in_array('jpy', $gc_curs, true); ?>
      <div class="stack-sm pay-sub">
        <?php echo wp_kses( $toggle('pay_paypay_stripe', 'PayPay through Stripe', $jpy ? 'Shown on Stripe\'s payment page next to cards and confirmed automatically, like a card. Switch PayPay on in your Stripe Dashboard first (Settings, Payment methods). For ¥50 to ¥1,000,000.' : 'Available when the currency is Japanese yen.'), allowed_html() ); ?>
        <?php echo wp_kses( $toggle('pay_konbini', 'Convenience store payment (konbini) through Stripe', $jpy ? 'The buyer gets a payment slip and pays in cash at FamilyMart, Lawson, Ministop or Seicomart. Seats stay reserved until the slip expires, then go back on sale if it was not paid. Tickets are emailed once the store payment is confirmed. For ¥120 to ¥300,000. Switch konbini on in your Stripe Dashboard first.' : 'Available when the currency is Japanese yen.'), allowed_html() ); ?>
        <?php $gc_eu = (bool)array_intersect($gc_curs, ['eur', 'pln', 'chf']); ?>
        <?php echo wp_kses( $toggle('pay_local_eu', 'Local payment methods in Europe through Stripe', $gc_eu ? 'iDEAL, Bancontact and EPS (euro), Przelewy24 (euro and złoty), BLIK (złoty) and TWINT (Swiss franc), shown on Stripe\'s payment page when they suit the currency, and confirmed automatically like a card. Switch each one on in your Stripe Dashboard first (Settings, Payment methods).' : 'Available when the currency is the euro, the Polish złoty or the Swiss franc.'), allowed_html() ); ?>
        <?php echo wp_kses( $toggle('pay_sepa', 'SEPA Direct Debit through Stripe', in_array('eur', $gc_curs, true) ? 'The buyer pays from their bank account. The bank takes up to 14 days to confirm, so it is offered only for events at least 14 days away. Seats stay reserved until then, and tickets are emailed once the bank confirms. Switch SEPA Direct Debit on in your Stripe Dashboard first.' : 'Available when the currency is the euro.'), allowed_html() ); ?>
        <?php $gc_usd = in_array('usd', $gc_curs, true); $gc_usd_no = 'Available when the currency is the US dollar.'; ?>
        <?php echo wp_kses( $toggle('pay_cashapp', 'Cash App Pay through Stripe', $gc_usd ? 'Buyers pay from their Cash App on Stripe\'s payment page, and the booking is confirmed automatically like a card. From $0.50. Switch Cash App Pay on in your Stripe Dashboard first (Settings, Payment methods).' : $gc_usd_no), allowed_html() ); ?>
        <?php echo wp_kses( $toggle('pay_amazon', 'Amazon Pay through Stripe', $gc_usd ? 'Buyers pay with the card saved in their Amazon account, on Stripe\'s payment page, and the booking is confirmed automatically like a card. From $0.50. Switch Amazon Pay on in your Stripe Dashboard first.' : $gc_usd_no), allowed_html() ); ?>
        <?php echo wp_kses( $toggle('pay_later_us', 'Pay later through Stripe: Affirm, Klarna and Afterpay', $gc_usd ? 'Buyers spread the cost over several payments while you are paid in full at once, and the booking is confirmed automatically like a card. Each is offered only for totals it accepts: Affirm $35 to $30,000, Klarna $1 to $10,000, Afterpay $1 to $4,000. Switch each one on in your Stripe Dashboard first.' : $gc_usd_no), allowed_html() ); ?>
        <?php echo wp_kses( $toggle('pay_ach', 'ACH bank debit through Stripe', $gc_usd ? 'The buyer links their US bank account and pays from it. The bank takes up to 4 business days to confirm, so it is offered only for events at least 7 days away. Seats stay reserved until then, and tickets are emailed once the bank confirms. Switch ACH Direct Debit on in your Stripe Dashboard first.' : $gc_usd_no), allowed_html() ); ?>
        <div class="form-grid"><?php echo wp_kses( field('select', 'konbini_days', 'Days to pay at the store', $gc_s('konbini_days'), ['options' => ['1' => '1 day', '2' => '2 days', '3' => '3 days', '5' => '5 days', '7' => '7 days', '14' => '14 days'], 'help' => 'Never later than the day before the event. Close to the event, konbini is not offered.']), allowed_html() ); ?></div>
      </div>
      <div class="stack-sm">
        <strong>Offline payments</strong>
        <p class="small muted">The buyer pays outside the system, for example by PayPay, cash or bank transfer, following your instructions. The booking shows as "Payment to confirm" until you confirm it on the booking page. The buyer then gets their QR tickets by email. In instructions you can use {amount} and {booking_reference}.</p>
      </div>
      <div class="stack" data-rows="om">
        <?php foreach (offline_methods_all() as $i => $gc_m): ?>
          <?php include_template('admin/partials/offline_method', ['k' => 'r' . $i, 'm' => $gc_m]); ?>
        <?php endforeach; ?>
      </div>
      <template id="om-row"><?php include_template('admin/partials/offline_method', ['k' => '__k__', 'm' => ['id' => '', 'name' => '', 'on' => true, 'instructions' => '']]); ?></template>
      <div><button class="btn btn-sm" type="button" data-add-row="om-row" data-target="om"><?php echo wp_kses( icon('plus'), allowed_html() ); ?> Add payment method</button></div>
    </section>
    <section class="card">
      <h2>Checkout rules</h2>
      <?php echo wp_kses( $toggle('guest_checkout', 'Allow guest checkout', 'Off: buyers must sign in with Google before buying.'), allowed_html() ); ?>
      <?php echo wp_kses( $toggle('require_terms', 'Require agreement to terms', 'Adds a checkbox at checkout. The text is set under Legal and policies.'), allowed_html() ); ?>
      <div class="form-grid mt-16">
        <?php echo wp_kses( field('select', 'phone_mode', 'Phone number at checkout', $gc_s('phone_mode'), ['options' => ['optional' => 'Optional', 'required' => 'Required', 'hidden' => 'Do not ask']]), allowed_html() ); ?>
        <?php echo wp_kses( field('select', 'hold_minutes', 'Card checkout hold', $gc_s('hold_minutes'), ['options' => $hours([10, 15, 20, 30, 45, 60], 'minutes'), 'help' => 'Seats held while the buyer is on the payment page.']), allowed_html() ); ?>
        <?php echo wp_kses( field('select', 'offline_hold_hours', 'Time to pay offline', $gc_s('offline_hold_hours'), ['options' => $hours([12, 24, 48, 72, 120, 168, 336], 'hours'), 'help' => 'Seats stay reserved this long. Unconfirmed bookings then expire and the seats go back on sale.']), allowed_html() ); ?>
        <?php slot('settings_checkout_rules', ['s' => $gc_s, 'hours' => $hours]); ?>
      </div>
    </section>
    <section class="card form-grid">
      <div class="span-all"><h2>Prices and tax</h2></div>
      <?php echo wp_kses( field('text', 'currency_show', 'Currency', site_currency(), ['readonly' => true, 'help' => 'Change it under Regional. Locked once the first booking exists. Events made earlier keep their currency.']), allowed_html() ); ?>
      <?php echo wp_kses( field('text', 'tax_note', 'Tax note under totals', $gc_s('tax_note'), ['maxlength' => 200]), allowed_html() ); ?>
      <?php echo wp_kses( field('select', 'tax_mode', 'Tax on bookings', $gc_s('tax_mode'), ['options' => ['none' => 'No tax line', 'inclusive' => 'Ticket prices include tax', 'exclusive' => 'Add tax on top of ticket prices'], 'help' => 'Applies to new bookings. Past bookings keep the tax they were made with.']), allowed_html() ); ?>
      <?php echo wp_kses( field('text', 'tax_rate', 'Tax rate (%)', $gc_s('tax_rate'), ['inputmode' => 'decimal', 'maxlength' => 6, 'help' => 'For example 10 for Japanese consumption tax, or 20 for UK VAT.']), allowed_html() ); ?>
      <?php echo wp_kses( field('text', 'tax_label', 'Tax name', $gc_s('tax_label'), ['maxlength' => 60, 'placeholder' => 'Consumption tax, VAT']), allowed_html() ); ?>
      <?php echo wp_kses( field('text', 'tax_reg_number', 'Tax registration number', $gc_s('tax_reg_number'), ['maxlength' => 40, 'placeholder' => 'T1234567890123 or GB123456789', 'help' => 'Printed on invoices. In Japan this is the qualified invoice issuer number (T and 13 digits).']), allowed_html() ); ?>
    </section>
    <section class="card form-grid">
      <div class="span-all"><h2>Staying in touch</h2><p class="small muted">Buyers who agree join your Audience list, where you can send them news about future events. The wording they agreed to is kept with each person.</p></div>
      <?php echo wp_kses( field('select', 'contact_consent', 'Agreement at checkout', $gc_s('contact_consent'), ['options' => ['required' => 'Required to book', 'optional' => 'Optional checkbox', 'off' => 'Do not ask'], 'help' => 'Required: nobody can book without agreeing. Before selling in the EU or UK, ask your adviser: there, agreement to marketing must be optional. Important notices about an event someone booked can be sent either way.']), allowed_html() ); ?>
      <?php echo wp_kses( field('textarea', 'contact_consent_text', 'Wording shown to buyers', $gc_s('contact_consent_text'), ['rows' => 3, 'maxlength' => 500, 'class' => 'span-all', 'help' => '{brand_name} is replaced with your brand name.']), allowed_html() ); ?>
    </section>
    <?php slot('settings_checkout_invoices', ['s' => $gc_s, 'toggle' => $toggle]); ?>
    <?php echo wp_kses( $actions, allowed_html() ); ?>
  </form>

<?php elseif ($tab === 'notifications'): ?>
  <form method="post" action="/admin/settings" class="stack">
    <?php echo wp_kses( csrf_field(), allowed_html() ); ?><input type="hidden" name="tab" value="notifications">
    <section class="card card-flush">
      <div class="card-head"><div><h2>Staff alerts</h2><p class="small muted">In-app alerts appear in the bell menu for managers and admins.</p></div></div>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>When</th><th>In app</th><th>Email</th></tr></thead>
        <tbody>
        <?php foreach (alert_types() as $k => $l): ?>
          <tr><td><?php echo esc_html( $l ); ?></td>
            <td><input type="checkbox" class="sw" name="alert_<?php echo esc_attr( $k ); ?>_app" value="1"<?php echo setting_on("alert_{$k}_app") ? ' checked' : ''; ?> aria-label="<?php echo esc_attr( $l ); ?> in app"></td>
            <td><?php if ($k === 'mailfail'): ?><input type="hidden" name="alert_mailfail_email" value="0"><span class="tiny muted">In app only</span><?php else: ?><input type="checkbox" class="sw" name="alert_<?php echo esc_attr( $k ); ?>_email" value="1"<?php echo setting_on("alert_{$k}_email") ? ' checked' : ''; ?> aria-label="<?php echo esc_attr( $l ); ?> by email"><?php endif; ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
      <div class="card-body form-grid">
        <?php echo wp_kses( field('select', 'capacity_threshold', 'Capacity alert at', $gc_s('capacity_threshold'), ['options' => ['50' => '50% sold', '75' => '75% sold', '90' => '90% sold', '100' => '100% sold']]), allowed_html() ); ?>
        <?php echo wp_kses( field('select', 'alert_recipients', 'Who gets alert emails', $gc_s('alert_recipients'), ['options' => ['staff' => 'All managers and admins, plus the addresses below', 'list' => 'Only the addresses below']]), allowed_html() ); ?>
        <?php echo wp_kses( field('text', 'alert_emails', 'Extra alert addresses', $gc_s('alert_emails'), ['class' => 'span-all', 'placeholder' => 'ops@company.com, box-office@company.com']), allowed_html() ); ?>
      </div>
    </section>
    <section class="card">
      <h2>Automatic emails</h2>
      <?php slot('settings_automatic_emails', ['s' => $gc_s, 'toggle' => $toggle]); ?>
      <?php echo wp_kses( $toggle('expired_email', 'Tell buyers when an unpaid reservation expires'), allowed_html() ); ?>
      <?php echo wp_kses( $toggle('daily_summary_enabled', 'Daily sales summary to alert recipients'), allowed_html() ); ?>
      <?php echo wp_kses( field('time', 'daily_summary_time', 'Send the summary after', $gc_s('daily_summary_time')), allowed_html() ); ?>
      <p class="small muted mt-8">Automatic emails need the background job (cron) described in the README.</p>
    </section>
    <?php echo wp_kses( $actions, allowed_html() ); ?>
  </form>

<?php elseif ($tab === 'security'): ?>
  <form method="post" action="/admin/settings" class="stack">
    <?php echo wp_kses( csrf_field(), allowed_html() ); ?><input type="hidden" name="tab" value="security">
    <section class="card">
      <h2>Sign-in methods</h2>
      <?php echo wp_kses( $toggle('staff_2fa', 'Require an authenticator code for staff and administrators', 'After a correct WordPress password, staff confirm with a 6-digit code. Turn off only if another 2FA plugin already protects these accounts. Application passwords and XML-RPC sign-in are blocked for these accounts.'), allowed_html() ); ?>
      <?php echo wp_kses( $toggle('security_check_wporg', 'Compare program files with WordPress.org', 'The hourly Security check compares Gatecraft\'s files with the checksums WordPress.org publishes for this version (downloads.wordpress.org), instead of only the file list that came with them. Only the version number is sent.'), allowed_html() ); ?>
      <?php echo wp_kses( $toggle('password_breach_check', 'Refuse passwords found in data breaches', 'New passwords set on this site are checked against known data breaches with the Pwned Passwords service (api.pwnedpasswords.com). Only the first 5 characters of a hash of the password are sent, never the password. If the service cannot be reached, the password is accepted.'), allowed_html() ); ?>
      <div class="form-grid mb-16"><?php echo wp_kses( field('select', 'twofa_remember_days', 'Remember a browser after the code', $gc_s('twofa_remember_days'), ['options' => ['0' => 'Never: ask every time', '7' => 'For 7 days', '14' => 'For 14 days', '30' => 'For 30 days'], 'help' => 'Staff can tick "Remember this browser" when they enter their code, and are not asked again on that browser until then. Their password is still needed. Changing the password or resetting the authenticator forgets every remembered browser.']), allowed_html() ); ?></div>
      <?php slot('settings_signin_methods', ['s' => $gc_s, 'toggle' => $toggle]); ?>
    </section>
    <section class="card">
      <h2>Protection from bots</h2>
      <?php echo wp_kses( $toggle('free_email_confirm', 'Free bookings: confirm the email address first', 'Free tickets are issued after the buyer opens a link in an email. A bot cannot claim every free place with made-up addresses. Signed-in buyers booking with their own address skip this step.'), allowed_html() ); ?>
      <div class="form-grid mt-16"><?php echo wp_kses( field('select', 'unpaid_hold_percent', 'Most of an event that unpaid bookings can hold', $gc_s('unpaid_hold_percent'), ['options' => ['25' => '25% of its places', '50' => '50% of its places', '75' => '75% of its places', '100' => 'No limit'], 'help' => 'Bookings waiting for payment hold places until they expire. This stops many connections from holding a paid event without paying. Free bookings and approval requests do not count. It applies while high-demand protection is off for the event.']), allowed_html() ); ?></div>
      <?php slot('settings_security_bots'); ?>
    </section>
    <section class="card form-grid">
      <div class="span-all"><h2>Sessions and limits</h2></div>
      <?php echo wp_kses( field('select', 'session_idle_minutes', 'Forget unfinished checkouts and sign buyers out after', $gc_s('session_idle_minutes'), ['options' => ['30' => '30 minutes', '60' => '1 hour', '120' => '2 hours', '480' => '8 hours', '1440' => '24 hours']]), allowed_html() ); ?>
      <?php echo wp_kses( field('select', 'staff_session_hours', 'Staff must sign in again after', $gc_s('staff_session_hours'), ['options' => ['2' => '2 hours', '4' => '4 hours', '8' => '8 hours', '12' => '12 hours', '24' => '24 hours']]), allowed_html() ); ?>
      <?php echo wp_kses( field('number', 'login_max_attempts', 'Failed sign-ins before lock (applies to the WordPress login)', $gc_s('login_max_attempts'), ['min' => 3, 'max' => 20]), allowed_html() ); ?>
      <?php echo wp_kses( field('number', 'login_lock_minutes', 'Lock time (minutes)', $gc_s('login_lock_minutes'), ['min' => 1, 'max' => 1440]), allowed_html() ); ?>
      <?php echo wp_kses( field('number', 'code_tries', 'Discount code tries per visitor per 10 minutes', $gc_s('code_tries'), ['min' => 5, 'max' => 200]), allowed_html() ); ?>
      <?php echo wp_kses( field('textarea', 'admin_ip_allowlist', 'Only allow the admin area from these IP addresses', $gc_s('admin_ip_allowlist'), ['rows' => 3, 'class' => 'span-all', 'placeholder' => "203.0.113.10\n198.51.100.0/24", 'help' => 'Limits the Tickets pages in wp-admin. One per line. Empty means no restriction. Your current address is ' . client_ip() . '.']), allowed_html() ); ?>
    </section>
    <section class="card">
      <h2>Always-on protection</h2><p class="sub">Built in. Listed so you can confirm it.</p>
      <div class="checks">
        <?php foreach (['Lockout on the WordPress login after repeated failures', 'Strict content security policy on the door scanner', 'CSRF tokens and origin checks on every form', 'Passwords stored with WordPress password hashing', 'Two-step secrets encrypted at rest', ...(feature('google_login') ? ['Google sign-in with PKCE, state, nonce and signature checks'] : []), 'Rate limits on sign-in, checkout, codes and scanning', 'Uploaded images re-encoded, uploads never executed', 'Exports safe from spreadsheet formula injection', 'Every admin action written to the audit log', 'Session cookies locked to this site (HttpOnly, SameSite)', 'Payment keys kept in wp-config.php or stored encrypted, never shown again', 'Ticket pages never cached by the browser'] as $c): ?><div><?php echo esc_html( $c ); ?></div><?php endforeach; ?>
      </div>
    </section>
    <?php echo wp_kses( $actions, allowed_html() ); ?>
  </form>

<?php elseif ($tab === 'integrations'): ?>
  <?php $connMeta = connect_meta(); $connLocked = connect_locked(); ?>
  <section class="card stack-sm"><p class="small">Set up each service here: follow the steps, paste the keys, and Gatecraft checks them and makes the webhooks for you. Keys are stored encrypted and never shown again. Changing a key that is in use waits a day and every admin is told.</p>
    <?php if ($connLocked): ?><p class="small strong">Setting up services in the admin is switched off in wp-config.php. Keys go in wp-config.php.</p><?php endif; ?></section>
  <div class="conn-grid">
  <?php foreach (connect_services() as $svcId => $d): $src = connect_source($svcId); $ready = ($d['ready'])(); ?>
    <a class="card conn-card" href="/admin/connect/<?php echo esc_attr( $svcId ); ?>">
      <div class="row-between"><h2><?php echo esc_html( $d['name'] ); ?></h2><?php echo wp_kses( isset($connMeta['pending'][$svcId]) && !$connLocked ? badge('draft', 'Change waiting') : ($ready ? badge('ok', 'Connected') : badge('none', 'Not set up')), allowed_html() ); ?></div>
      <p class="small muted"><?php echo esc_html( (string)$d['about'] ); ?></p>
      <p class="small conn-src"><?php echo esc_html( $src === 'file' ? 'Keys in wp-config.php' : ($src === 'admin' ? 'Set up here' : '') ); ?></p>
      <span class="btn btn-sm"><?php echo esc_html( $ready ? 'Manage' : 'Set up' ); ?></span>
    </a>
  <?php endforeach; ?>
  </div>
  <?php
    $blocks = [
      ['Email sending', true, ['Delivery' => 'WordPress mail (wp_mail). Install an SMTP plugin for reliable delivery.', 'From address' => setting('mail_from_address') ?: 'WordPress default',
        'Queue' => (int)($queue['queued'] ?? 0) . ' waiting, ' . (int)($queue['failed'] ?? 0) . ' failed, ' . (int)($queue['sent'] ?? 0) . ' sent']],
    ];
    $blocks = (array)apply_filters('gatecraft_integration_blocks', $blocks); // add-ons add services that have no setup page ?>
  <?php foreach ($blocks as [$name, $ok, $rows]): ?>
    <section class="card stack">
      <div class="row-between"><h2><?php echo esc_html( $name ); ?></h2><?php echo wp_kses( $ok ? badge('ok', 'Connected') : badge('draft', 'Needs setup'), allowed_html() ); ?></div>
      <div class="form-grid"><?php foreach ($rows as $k => $v): ?><div class="stack-sm"><span class="small strong"><?php echo esc_html( $k ); ?></span><div class="secret"><?php echo esc_html( $v ); ?></div></div><?php endforeach; ?></div>
    </section>
  <?php endforeach; ?>
  <details class="card"><summary>For developers: keys in wp-config.php</summary>
    <p class="small">Keys can also go in wp-config.php, above the line that says to stop editing. A service with keys there uses them, and cannot be changed in the admin.</p>
    <pre class="secret" translate="no">define('GATECRAFT_STRIPE_SECRET', 'sk_live_…');
define('GATECRAFT_STRIPE_WEBHOOK_SECRET', 'whsec_…');
define('GATECRAFT_PAYPAL_CLIENT_ID', '…');
define('GATECRAFT_PAYPAL_SECRET', '…');
define('GATECRAFT_PAYPAL_WEBHOOK_ID', '…');
define('GATECRAFT_PAYPAL_SANDBOX', false);
define('GATECRAFT_RAZORPAY_KEY_ID', 'rzp_live_…');
define('GATECRAFT_RAZORPAY_KEY_SECRET', '…');
define('GATECRAFT_RAZORPAY_WEBHOOK_SECRET', '…');
define('GATECRAFT_TURNSTILE_SITE_KEY', '0x…');
define('GATECRAFT_TURNSTILE_SECRET', '0x…');<?php if (isset(connect_services()['google'])): ?>

define('GATECRAFT_GOOGLE_CLIENT_ID', '…');
define('GATECRAFT_GOOGLE_CLIENT_SECRET', '…');
define('GATECRAFT_GOOGLE_SHEETS_KEY', '/path/outside/web/root/sheets-key.json');<?php endif; ?></pre>
    <p class="small">To switch setting up in the admin off for every service, add this line:</p>
    <pre class="secret" translate="no">define('GATECRAFT_INTEGRATIONS_IN_CONFIG_ONLY', true);</pre>
    <p class="small">Addresses to register by hand when the keys are in wp-config.php:</p>
    <ul class="small" translate="no"><li><code><?php echo esc_html( url('/webhooks/stripe') ); ?></code></li><li><code><?php echo esc_html( url('/webhooks/paypal') ); ?></code></li><li><code><?php echo esc_html( url('/webhooks/razorpay') ); ?></code></li><?php if (isset(connect_services()['google'])): ?><li><code><?php echo esc_html( url('/auth/google/callback') ); ?></code></li><?php endif; ?></ul>
  </details>
  <?php slot('settings_integrations', ['toggle' => $toggle]); ?>
  <div class="row"><a class="btn" href="/admin/emails"><?php echo wp_kses( icon('mail'), allowed_html() ); ?> Open email log</a><a class="btn" href="/admin/settings?tab=emails"><?php echo wp_kses( icon('mail'), allowed_html() ); ?> Send a test email</a></div>

<?php elseif ($tab === 'about'): ?>
  <?php
  $db = $GLOBALS['wpdb'];
  $info = [
      'Gatecraft' => version_label(true),
      'Edition' => edition_label(),
      'WordPress' => get_bloginfo('version'),
      'PHP' => PHP_VERSION,
      'Database' => $db->db_server_info(),
      'Database schema' => (string)get_option('gatecraft_db_version', ''),
      'Site time zone' => wp_timezone_string(),
  ];
  $parts = [
      ['php-qrcode, by chillerlan', 'MIT or Apache 2.0', 'QR codes on tickets', 'https://github.com/chillerlan/php-qrcode'],
      ['php-settings-container, by chillerlan', 'MIT', 'Used by php-qrcode', 'https://github.com/chillerlan/php-settings-container'],
      ['jsQR, by Cosmo Wolfe', 'Apache 2.0', 'Door scanner', 'https://github.com/cozmo/jsQR'],
      ['Inter, by Rasmus Andersson', 'SIL Open Font License 1.1', 'Typeface', 'https://github.com/rsms/inter'],
  ];
  ?>
  <div class="stack">
    <section class="card stack-sm">
      <h2>Gatecraft</h2>
      <p>Sell tickets for your own events: priced categories, card and offline payments, QR tickets by email and a phone camera door scanner.</p>
      <p class="strong"><?php echo esc_html( COPYRIGHT_LINE ); ?></p>
      <p class="small muted">Gatecraft is released under the GNU General Public License, version 2 or later, as WordPress requires. The bundled components below keep their own licenses.</p>
    </section>
    <section class="card stack-sm">
      <h2>Version and environment</h2>
      <p class="small muted">Include this when you ask for support.</p>
      <dl class="kv">
        <?php foreach ($info as $k => $v): ?><div class="row-between"><dt class="muted"><?php echo esc_html( $k ); ?></dt><dd class="strong"><?php echo esc_html( (string)$v ); ?></dd></div><?php endforeach; ?>
      </dl>
    </section>
    <section class="card card-flush">
      <div class="card-head"><h2>Bundled components</h2></div>
      <div class="table-wrap"><table class="table">
        <thead><tr><th>Component</th><th>License</th><th>Used for</th></tr></thead>
        <tbody>
        <?php foreach ($parts as [$name, $licence, $use, $url]): ?>
          <tr><td><a href="<?php echo esc_url( $url ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html( $name ); ?></a></td><td><?php echo esc_html( $licence ); ?></td><td><?php echo esc_html( $use ); ?></td></tr>
        <?php endforeach; ?>
        </tbody>
      </table></div>
    </section>
  </div>

<?php elseif ($tab === 'legal'): ?>
  <form method="post" action="/admin/settings" class="card stack">
    <?php echo wp_kses( csrf_field(), allowed_html() ); ?><input type="hidden" name="tab" value="legal">
    <div><h2>Policies</h2><p class="sub">Each one becomes a page linked from the footer and checkout once it has text.</p></div>
    <?php echo wp_kses( field('textarea', 'terms_text', 'Terms of sale', $gc_s('terms_text'), ['rows' => 8]), allowed_html() ); ?>
    <?php echo wp_kses( field('textarea', 'refund_text', 'Refund policy', $gc_s('refund_text'), ['rows' => 5]), allowed_html() ); ?>
    <?php echo wp_kses( field('textarea', 'privacy_text', 'Privacy policy', $gc_s('privacy_text'), ['rows' => 8]), allowed_html() ); ?>
    <?php echo wp_kses( field('text', 'checkout_agreement', 'Checkout agreement text', $gc_s('checkout_agreement'), ['maxlength' => 300]), allowed_html() ); ?>
    <?php echo wp_kses( field('textarea', 'business_details', 'Business details (shown on the terms page)', $gc_s('business_details'), ['rows' => 4, 'help' => 'For sales in Japan the Specified Commercial Transactions Act notice usually goes here. Check the wording with your adviser.']), allowed_html() ); ?>
    <?php echo wp_kses( $actions, allowed_html() ); ?>
  </form>

<?php elseif ($tab === 'regional'): ?>
  <form method="post" action="/admin/settings" class="card stack">
    <?php echo wp_kses( csrf_field(), allowed_html() ); ?><input type="hidden" name="tab" value="regional">
    <div><h2>Time and formats</h2><p class="sub">Applies to the site, emails and exports.</p></div>
    <div class="form-grid">
      <?php echo wp_kses( field('text', 'tz_show', 'Time zone', wp_timezone_string(), ['readonly' => true, 'help' => 'Uses Settings, General in WordPress. Set it before you create events.']), allowed_html() ); ?>
      <?php echo wp_kses( field('select', 'date_format', 'Date format', $gc_s('date_format'), ['options' => ['en' => ldate('D j M Y'), 'ymd' => ldate('Y/m/d (D)'), 'us' => ldate('D, M j, Y')]]), allowed_html() ); ?>
      <?php echo wp_kses( field('select', 'time_format', 'Time format', $gc_s('time_format'), ['options' => ['24' => '24-hour (19:00)', '12' => '12-hour (7:00 pm)']]), allowed_html() ); ?>
      <?php echo wp_kses( field('select', 'currency', 'Currency', $gc_s('currency'), ['options' => ['JPY' => 'JPY, Japanese yen', 'USD' => 'USD, US dollar', 'EUR' => 'EUR, euro', 'GBP' => 'GBP, pound sterling', 'AUD' => 'AUD', 'CAD' => 'CAD', 'SGD' => 'SGD', 'INR' => 'INR', 'PLN' => 'PLN, Polish złoty', 'CHF' => 'CHF, Swiss franc', 'SEK' => 'SEK, Swedish krona', 'DKK' => 'DKK, Danish krone'], 'help' => 'Locked once the first booking exists.']), allowed_html() ); ?>
    </div>
    <div class="divider-top stack-sm">
      <h3>Languages</h3>
      <p class="small muted">English is always on. With another language on, each person can choose their language: visitors with the switcher in the page header, signed-in people on their account page, and staff in the admin menu. Each event can also have its own default language.</p>
      <?php $gc_on = array_keys(languages_enabled()); foreach (languages_installed() as $gc_code => $gc_name): if ($gc_code === 'en') continue; ?>
        <label class="field field-check"><input type="checkbox" name="languages_on[]" value="<?php echo esc_attr( $gc_code ); ?>"<?php echo in_array($gc_code, $gc_on, true) ? ' checked' : ''; ?>><span><span translate="no"><?php echo esc_html( $gc_code === 'ja' ? 'Japanese (日本語)' : $gc_name ); ?></span><small class="help">Ticket pages, emails, tickets and the admin in this language.</small></span></label>
      <?php endforeach; ?>
      <p class="small muted">More languages: Gatecraft is translated on translate.wordpress.org, and you can add or change a translation with a plugin such as Loco Translate. Every installed translation appears here.</p>
      <?php echo wp_kses( $toggle('language_switcher', 'Show the language switcher to visitors', 'Off: visitors see the default language of the site or the event, and signed-in people still choose on their account page.'), allowed_html() ); ?>
      <?php slot('settings_languages', ['toggle' => $toggle]); ?>
      <div class="form-grid">
        <?php echo wp_kses( field('select', 'language_default', 'Default language', $gc_s('language_default'), ['options' => ['' => 'Same as the WordPress site language'] + languages_installed(), 'help' => 'For visitors who have not chosen one, and for emails to people without a preference. A language must be switched on above to be used.']), allowed_html() ); ?>
      </div>
    </div>
    <div class="divider-top stack-sm">
      <h3>Data</h3>
      <?php echo wp_kses( field('checkbox', 'delete_data_on_uninstall', 'Delete all ticketing data (events, bookings, tickets, settings) when the plugin is deleted', setting_on('delete_data_on_uninstall'), ['help' => 'Off by default, so removing the plugin by mistake does not lose bookings.']), allowed_html() ); ?>
    </div>
    <?php echo wp_kses( $actions, allowed_html() ); ?>
  </form>
<?php endif; ?>

  </div>
</div>
