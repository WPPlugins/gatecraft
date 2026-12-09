<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
$cover = upload_url($ev['cover_image']) ?: upload_url(setting('default_cover'));
$threshold = setting_int('low_stock_threshold', 0, 100000);
$form = sess_get('checkout_form', []);
$onSale = array_filter($offer, fn($c) => $c['state'] === 'on_sale');
$payOpts = event_payment_options($ev);
$card = isset($payOpts['stripe']);
$phoneMode = setting('phone_mode');
$design = event_design($ev);
$ts = lstrtotime($ev['starts_at']);
?>
<?php
$daysTo = (int)floor(($ts - time()) / 86400);
$soon = $ev['status'] === 'cancelled' || $ts < time() || ($design['show_countdown'] ?? 'yes') === 'no' ? '' : ($daysTo <= 0 ? 'Today' : ($daysTo === 1 ? 'Tomorrow' : 'In ' . $daysTo . ' days'));
?>
<?php if ($preview): ?><div class="preview-bar">Preview: this event is <?php echo esc_html( status_label($ev['status']) ); ?> and not visible to the public.</div><?php endif; ?>
<?php $dzCss = design_css($design, '.ev-page-' . (int)$ev['id']) . layout_css(event_layout($design), '.gatecraft:not(#gatecraft-x) .ev-page-' . (int)$ev['id']); inline_css($dzCss); ?>
<section class="wrap page ev-page ev-page-<?php echo (int)$ev['id']; ?> <?php echo esc_attr( design_classes($design) ); ?>">
  <?php include_template('partials/flashes'); ?>
  <?php include_template('public/partials/announcements', ['announcements' => $announcements]); ?>
  <a class="back" href="/"><?php echo wp_kses( icon('arrow-left'), allowed_html() ); ?> All events</a>

<?php $B = []; ?>
<?php if ($ev['status'] === 'cancelled'): ?><div class="alert alert-error mt-16">This event has been cancelled.</div><?php endif; ?>
<?php ob_start(); ?>
  <section class="ev-stage mt-16<?php echo $cover ? ' has-cover' : ''; ?><?php echo $cover && empty($ev['hero_overlay']) ? ' no-overlay' : ''; ?>"<?php echo $cover ? ' data-bg="' . esc_attr($cover) . '" role="img" aria-label="' . esc_attr($ev['title']) . '"' : ''; ?>>
    <div class="ev-stage-grid no-cover">
      <div class="ev-stage-text">
        <div class="ev-chips">
          <?php if ($ev['category']): ?><span class="ev-chip" translate="no"><?php echo esc_html( $ev['category'] ); ?></span><?php endif; ?>
          <?php if ($soon !== ''): ?><span class="ev-chip ev-chip-hot"><?php echo esc_html( $soon ); ?></span><?php endif; ?>
        </div>
        <h1 translate="no"><?php echo esc_html( $ev['title'] ); ?></h1>
        <?php if ($ev['summary']): ?><p class="lead" translate="no"><?php echo esc_html( $ev['summary'] ); ?></p><?php endif; ?>
        <div class="ev-facts">
          <div class="ev-fact">
            <div class="ev-datetile" aria-hidden="true"><span class="m"><?php echo esc_html( ldate_h('M', $ts, event_tz($ev)) ); ?></span><span class="d"><?php echo esc_html( ldate_h('j', $ts, event_tz($ev)) ); ?></span></div>
            <div class="ev-fact-text">
              <div class="k">Date and time</div>
              <div class="v"><?php echo esc_html( fmt_date($ev['starts_at'], $ev) ); ?></div>
              <div class="s"><?php echo $ev['doors_at'] ? 'Doors ' . esc_html(fmt_time($ev['doors_at'], $ev)) . ' · ' : ''; ?>Starts <?php echo esc_html( fmt_time($ev['starts_at'], $ev) ); ?><?php echo $ev['ends_at'] ? ' · Ends ' . esc_html(fmt_time($ev['ends_at'], $ev)) : ''; ?></div>
              <div class="s ev-cal"><a href="<?php echo esc_url( url('/e/' . $ev['slug'] . '/calendar.ics') ); ?>">Add to calendar</a> · <a href="<?php echo esc_url( google_calendar_url($ev) ); ?>" target="_blank" rel="noopener nofollow">Google Calendar</a></div>
            </div>
          </div>
          <?php if ($ev['venue_name']): ?>
          <div class="ev-fact">
            <div class="ev-pin" aria-hidden="true"><?php echo wp_kses( icon('pin'), allowed_html() ); ?></div>
            <div class="ev-fact-text">
              <div class="k">Venue</div>
              <div class="v" translate="no"><?php echo esc_html( $ev['venue_name'] ); ?></div>
              <div class="s" translate="no"><?php echo esc_html( implode(', ', array_filter([$ev['venue_address'], $ev['venue_city']])) ); ?></div>
              <?php if ($ev['venue_map'] && preg_match('#^https://#', $ev['venue_map'])): ?><a class="ev-map" href="<?php echo esc_url( $ev['venue_map'] ); ?>" target="_blank" rel="noopener">Open map <?php echo wp_kses( icon('external'), allowed_html() ); ?></a><?php endif; ?>
            </div>
          </div>
          <?php endif; ?>
        </div>
        <?php if (!$closed && $onSale): ?>
        <div class="ev-cta"><a class="btn btn-lg ev-cta-btn" href="#tickets"><?php echo wp_kses( icon('ticket'), allowed_html() ); ?> Get tickets</a></div>
        <?php endif; ?>
        <?php if (!$preview && share_event_ok($ev) && share_any_on()): ?><div class="ev-share row"><?php echo wp_kses( share_buttons(url('/e/' . $ev['slug']), (string)$ev['title']), allowed_html() ); ?></div><?php endif; ?>
      </div>
    </div>
  </section>
<?php $B['hero'] = ob_get_clean(); ?>
<?php ob_start(); ?>
      <?php if ($ev['description']): ?>
      <section class="card card-accent"><h2 class="mb-10">About this event</h2><div class="rich" translate="no"><?php echo wp_kses( rich_render($ev['description']), rich_allowed_html() ); ?></div></section>
      <?php endif; ?>
<?php $B['about'] = ob_get_clean(); ?>
<?php ob_start(); ?>
      <?php if ($ev['venue_transport'] || $ev['venue_accessibility'] || $ev['terms']): ?>
      <section class="card card-accent form-grid">
        <?php if ($ev['venue_transport']): ?><div><h3>Getting there</h3><p class="prose"><?php echo esc_html( $ev['venue_transport'] ); ?></p></div><?php endif; ?>
        <?php if ($ev['venue_accessibility']): ?><div><h3>Accessibility</h3><p class="prose"><?php echo esc_html( $ev['venue_accessibility'] ); ?></p></div><?php endif; ?>
        <?php if ($ev['terms']): ?><div><h3>Event terms</h3><p class="prose"><?php echo esc_html( $ev['terms'] ); ?></p></div><?php endif; ?>
      </section>
      <?php endif; ?>
<?php $B['details'] = ob_get_clean(); ?>
<?php ob_start(); ?>
    <aside class="ticket-panel" id="tickets" aria-label="Tickets">
      <div class="tp-head"><h2>Tickets</h2></div>
      <?php slot('event_dates', ['ev' => $ev]); ?>
      <?php if ($closed): ?>
        <div class="alert alert-info"><?php echo esc_html( $ev['status'] === 'cancelled' ? 'Ticket sales are closed.' : 'This event has already started. Ticket sales are closed.' ); ?></div>
      <?php elseif (!$offer): ?>
        <div class="alert alert-info">Tickets are not on sale yet. Please check back soon.</div>
      <?php else: ?>
      <form id="checkout-form" method="post" action="/checkout" class="stack checkout-form" novalidate data-quote-url="/api/quote">
        <?php echo wp_kses( csrf_field(), allowed_html() ); ?>
        <input type="hidden" name="event_id" value="<?php echo (int)$ev['id']; ?>">
        <input type="hidden" name="event_slug" value="<?php echo esc_attr( $ev['slug'] ); ?>">
        <input type="hidden" name="_lang" value="<?php echo esc_attr( current_language() ); ?>">
        <?php if (!empty($embed_path)): ?><input type="hidden" name="_embed" value="<?php echo esc_attr( $embed_path ); ?>"><?php endif; ?>
        <?php echo wp_kses( spam_field(), allowed_html() ); ?>
        <?php
        // Category colours go through inline_css(): the strict content policy blocks inline style attributes.
        $tcCss = '';
        foreach ($offer as $c) {
            $tcHex = css_hex($c['color'] ?? '', '');
            if ($tcHex !== '') $tcCss .= css_vars('.gatecraft:not(#gatecraft-x) .tcat.tc-' . (int)$c['id'], ['--tc' => $tcHex]);
        }
        inline_css($tcCss); ?>
        <div class="tcats">
        <?php foreach ($offer as $c): $t = $c['tier']; $max = $c['state'] === 'on_sale' ? min($c['available'], $c['max_per_order'] === null ? PHP_INT_MAX : (int)$c['max_per_order'], $ev['max_per_order'] === null ? PHP_INT_MAX : (int)$ev['max_per_order']) : 0; ?>
          <div class="tcat<?php echo esc_attr( ($c['state'] === 'on_sale' ? '' : ' off') . (!empty($c['color']) && preg_match('/^#[0-9a-f]{6}$/i', $c['color']) ? ' has-tc tc-' . (int)$c['id'] : '') ); ?>">
            <div class="tcat-top">
              <div class="stack-sm tight">
                <strong class="tcat-name" translate="no"><?php echo esc_html( $c['name'] ); ?></strong>
                <?php if ($c['description']): ?><span class="small muted"><?php echo esc_html( $c['description'] ); ?></span><?php endif; ?>
              </div>
              <span class="tcat-price"><?php echo $t ? ((int)$t['price'] > 0 ? esc_html(money((int)$t['price'], event_currency($ev))) : 'Free') : ''; ?></span>
            </div>
            <div class="tcat-bottom">
              <span class="small">
                <?php if ($c['state'] === 'on_sale'): ?>
                  <?php if ($c['requires_approval']): ?><span class="badge badge-blue">Approval required</span><?php endif; ?>
                  <?php slot('category_note', ['c' => $c, 'ev' => $ev]); ?>
                  <?php if ($c['available'] < $threshold): ?><span class="badge badge-amber"><?php echo esc_html( fill_vars(setting('label_low_stock'), ['left' => $c['available']]) ); ?></span><?php endif; ?>
                <?php elseif ($c['state'] === 'sold_out'): ?><span class="badge badge-red"><?php echo esc_html( setting('label_sold_out') ); ?></span>
                <?php elseif ($c['state'] === 'upcoming'): ?><span class="badge badge-blue"><?php echo esc_html( fill_vars(setting('label_upcoming'), ['date' => fmt_dt($c['next_tier']['sale_start'] ?? null)]) ); ?></span>
                <?php else: ?><span class="badge badge-grey">Sales ended</span><?php endif; ?>
              </span>
              <?php if ($c['state'] === 'on_sale'): ?>
              <div class="stepper">
                <button type="button" data-dec aria-label="Remove one <?php echo esc_attr( $c['name'] ); ?> ticket">−</button>
                <label class="sr-only" for="qty<?php echo (int)$c['id']; ?>">Number of <?php echo esc_html( $c['name'] ); ?> tickets</label>
                <input id="qty<?php echo (int)$c['id']; ?>" type="number" inputmode="numeric" name="qty[<?php echo (int)$c['id']; ?>]" data-cat="<?php echo (int)$c['id']; ?>" min="0" max="<?php echo esc_attr( $max ); ?>" value="<?php echo esc_attr( count($onSale) === 1 && $max > 0 ? 1 : 0 ); ?>">
                <button type="button" data-inc aria-label="Add one <?php echo esc_attr( $c['name'] ); ?> ticket">+</button>
              </div>
              <?php endif; ?>
            </div>
          </div>
        <?php endforeach; ?>
        </div>

        <?php if ($onSale): ?>
        <div class="checkout-rest">
          <?php if ($has_codes): ?>
          <div class="code-row">
            <?php echo wp_kses( field('text', 'code', 'Discount code', '', ['autocomplete' => 'off', 'maxlength' => 40]), allowed_html() ); ?>
            <button type="button" class="btn" data-apply-code>Apply</button>
          </div>
          <p class="small" data-q="code_msg" role="status" hidden></p>
          <?php endif; ?>

          <div class="summary" aria-live="polite">
            <div class="line"><span class="muted" data-q="count">Tickets</span><span data-q="subtotal"></span></div>
            <div class="line disc" data-discount-line hidden><span data-q="discount_name">Discount</span><span data-q="discount"></span></div>
            <div class="line" data-tax-line hidden><span class="muted" data-q="tax_label"></span><span data-q="tax"></span></div>
            <div class="line total"><span>Total</span><span data-q="total"></span></div>
            <?php if (setting('tax_note')): ?><span class="tiny muted"><?php echo esc_html( setting('tax_note') ); ?></span><?php endif; ?>
          </div>
          <div class="alert alert-info" data-approval hidden><?php echo esc_html( setting('approval_notice') ); ?></div>

          <div class="stack divider-top">
            <h3>Your details</h3>
            <?php echo wp_kses( field('text', 'name', 'Full name', $form['name'] ?? ($user['name'] ?? ''), ['required' => true, 'autocomplete' => 'name', 'maxlength' => 120]), allowed_html() ); ?>
            <?php if ($user): ?>
              <?php echo wp_kses( field('email', 'email', 'Email', $user['email'], ['readonly' => true, 'help' => 'Signed in. Tickets go to this address.']), allowed_html() ); ?>
            <?php else: ?>
              <?php echo wp_kses( field('email', 'email', 'Email', $form['email'] ?? '', ['required' => true, 'autocomplete' => 'email', 'maxlength' => 190, 'help' => 'Your tickets are sent here.']), allowed_html() ); ?>
              <?php if (google_signin_on()): ?><p class="small muted">Or <a href="/auth/google?<?php echo esc_attr( http_build_query(['next' => '/e/' . $ev['slug']]) ); ?>">sign in with Google</a> to keep your tickets in one place.</p><?php endif; ?>
            <?php endif; ?>
            <?php if ($phoneMode !== 'hidden'): ?><?php echo wp_kses( field('tel', 'phone', 'Phone' . ($phoneMode === 'required' ? '' : ' (optional)'), $form['phone'] ?? '', ['required' => $phoneMode === 'required', 'autocomplete' => 'tel', 'maxlength' => 40]), allowed_html() ); ?><?php endif; ?>

            <?php slot('checkout_billing', ['form' => $form]); ?>

            <?php slot('checkout_fields', ['ev' => $ev, 'offer' => $offer]); ?>

            <?php if (count($payOpts) > 1): ?>
            <fieldset class="pay-options bare" data-pay-choice>
              <legend class="small strong mb-8">How do you want to pay?</legend>
              <?php $first = true; foreach ($payOpts as $po): ?>
                <label class="pay-option"><input type="radio" name="pay_with" value="<?php echo esc_attr( $po['key'] ); ?>"<?php echo $first ? ' checked' : ''; ?> required> <?php echo esc_html( $po['name'] ); ?></label>
              <?php $first = false; endforeach; ?>
              <?php if (array_filter(array_keys($payOpts), fn($k) => $k !== 'stripe')): ?><p class="small muted mt-8"><?php echo $card ? 'Card payments are confirmed straight away. For the other methods, you' : 'You'; ?> pay outside this site: we show you how after booking, and email your tickets once we confirm the payment.</p><?php endif; ?>
            </fieldset>
            <?php elseif ($payOpts): $po = reset($payOpts); ?>
            <div class="pay-note small" data-pay-choice>
              <input type="hidden" name="pay_with" value="<?php echo esc_attr( $po['key'] ); ?>">
              <strong>Payment: <?php echo esc_html( $po['name'] ); ?></strong><?php if ($po['key'] !== 'stripe'): ?><br><span class="muted">You pay outside this site. We show you how after booking, and email your tickets once we confirm the payment.</span><?php endif; ?>
            </div>
            <?php endif; ?>

            <?php if (setting('contact_consent') !== 'off'): $req = setting('contact_consent') === 'required'; ?>
              <label class="field-check consent-check"><input type="checkbox" name="contact_ok" value="1"<?php echo $req ? ' required' : ''; ?>><span><?php echo esc_html( contact_consent_text() ); ?>
                <small class="help"><?php echo esc_html( $req ? 'Needed to book. Every email from us has a link to unsubscribe, and we never share your details.' : 'Optional. Every email from us has a link to unsubscribe, and we never share your details.' ); ?></small></span></label>
            <?php endif; ?>
            <?php if (setting_on('require_terms')): ?>
              <label class="field-check"><input type="checkbox" name="agree" value="1" required><span><?php echo esc_html( setting('checkout_agreement') ); ?>
                <?php if (setting('terms_text') || setting('refund_text')): ?><small class="help"><?php if (setting('terms_text')): ?><a href="/terms" target="_blank">Terms</a><?php endif; ?><?php if (setting('refund_text')): ?> · <a href="/refunds" target="_blank">Refund policy</a><?php endif; ?></small><?php endif; ?></span></label>
            <?php endif; ?>

            <?php slot('checkout_before_submit', ['ev' => $ev]); ?>
            <button class="btn btn-primary btn-lg btn-block" type="submit" data-submit
              data-label-pay="<?php echo esc_attr( setting('btn_checkout') ); ?>" data-label-approval="<?php echo esc_attr( setting('btn_checkout_approval') ); ?>" data-label-free="Get tickets" data-label-offline="Reserve tickets"><?php echo esc_html( array_key_first($payOpts) !== 'stripe' && $payOpts ? 'Reserve tickets' : setting('btn_checkout') ); ?></button>
            <?php if ($card): ?><p class="tiny muted center">Card payments are handled by Stripe. We never see your card number.</p><?php endif; ?>
          </div>
        </div>
        <?php endif; ?>
      </form>
      <?php endif; ?>
      <?php if (!$closed && $offer) slot('event_sold_out', ['ev' => $ev, 'offer' => $offer, 'on_sale' => (bool)$onSale]); ?>
    </aside>
<?php $B['tickets'] = ob_get_clean(); ?>
<?php $gate = $ev['status'] === 'cancelled' ? null : event_gate($ev); if ($gate): ob_start(); ?>
    <section class="ev-gate<?php echo $gate['doors'] ? ' is-open' : ''; ?>">
      <?php echo wp_kses( gate_svg($gate['level'], $gate['doors'], null, 'color', $gate['doors'] ? 'The gate, with the doors open' : 'The gate, filling in as tickets sell', 'ev-gate-svg'), allowed_html() ); ?>
      <div class="ev-gate-text">
        <strong><?php echo esc_html( $gate['doors'] ? 'The doors are open' : ($gate['full'] ? 'Every place is taken' : 'Filling up') ); ?></strong>
        <p><?php echo esc_html( $gate['doors'] ? 'The red guest is stepping through. See you inside.' : ($gate['full'] ? 'The gate stands complete.' : 'The gate fills in from the ground up as tickets sell, until it stands complete.') ); ?></p>
      </div>
    </section>
<?php $B['gate'] = ob_get_clean(); endif; ?>
<?php $B['sponsors'] = render_partial('public/partials/sponsors', ['sponsors' => $sponsors ?? []]); ?>
<?php
$layout = event_layout($design);
$zoneHtml = [];
foreach ($layout['zones'] as $zone => $ids) {
    $zoneHtml[$zone] = '';
    foreach ($ids as $bid) {
        $html = in_array($bid, $layout['hidden'], true) ? '' : trim((string)($B[$bid] ?? ''));
        if ($html !== '') $zoneHtml[$zone] .= '<div class="' . esc_attr(layout_block_classes($bid, $layout)) . '">' . $html . '</div>';
    }
}
$cols = $layout['cols'] ?? 'normal';
$hasSideSponsors = in_array('sponsors', $layout['zones']['side'], true) && !empty($sponsors);
$layoutClass = 'event-layout cols-' . $cols . (!empty($layout['flip']) ? ' is-flipped' : '') . ($zoneHtml['main'] === '' ? ' no-main' : '') . ($zoneHtml['side'] === '' ? ' no-side is-below' : '');
?>
  <?php if ($zoneHtml['top'] !== ''): ?><div class="ev-zone ev-zone-top"><?php echo wp_kses( $zoneHtml['top'], allowed_html() ); ?></div><?php endif; ?>
  <?php if ($zoneHtml['main'] !== '' || $zoneHtml['side'] !== ''): ?>
  <div class="<?php echo esc_attr($layoutClass); ?>">
    <?php if ($zoneHtml['main'] !== ''): ?><div class="event-main"><?php echo wp_kses( $zoneHtml['main'], allowed_html() ); ?></div><?php endif; ?>
    <?php if ($zoneHtml['side'] !== ''): ?><div class="event-side<?php echo $hasSideSponsors ? ' has-sponsors' : ''; ?>"><?php echo wp_kses( $zoneHtml['side'], allowed_html() ); ?></div><?php endif; ?>
  </div>
  <?php endif; ?>
  <?php if ($zoneHtml['bottom'] !== ''): ?><div class="ev-zone ev-zone-bottom"><?php echo wp_kses( $zoneHtml['bottom'], allowed_html() ); ?></div><?php endif; ?>
</section>
<?php if (!empty($designerPreview)) slot('designer_preview_frame'); ?>
