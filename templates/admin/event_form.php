<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
$isNew = !$ev['id'];
$venueOpts = ['' => 'No venue (online or to be announced)'];
foreach ($venues as $v) $venueOpts[$v['id']] = $v['name'] . ($v['city'] ? ', ' . $v['city'] : '') . ($v['capacity'] ? ' (' . $v['capacity'] . ' seats)' : '') . ($v['is_active'] ? '' : ' [inactive]');
$cover = upload_url($ev['cover_image']);
?>
<?php if ($isNew): ?>
  <div class="page-head"><div><a class="back" href="/admin/events"><?php echo wp_kses( icon('arrow-left'), allowed_html() ); ?> Events</a><h1 class="mt-8">New event</h1><p>Start with the basics. You add tickets on the next step.</p></div></div>
<?php else: ?>
  <?php include_template('admin/partials/event_head', ['ev' => $ev, 'tab' => 'details']); ?>
<?php endif; ?>

<form method="post" action="/admin/events/save" enctype="multipart/form-data" class="event-form">
  <?php echo wp_kses( csrf_field(), allowed_html() ); ?>
  <input type="hidden" name="id" value="<?php echo (int)$ev['id']; ?>">
  <div class="card form-grid ef-main">
    <?php echo wp_kses( field('text', 'title', 'Event title', $ev['title'], ['required' => true, 'maxlength' => 190, 'class' => 'span-all']), allowed_html() ); ?>
    <?php echo wp_kses( field('text', 'slug', 'Page address', $ev['slug'], ['maxlength' => 120, 'help' => 'Leave empty to create one from the title. Shown as ' . url('/e/') . '…', 'pattern' => '[a-z0-9\-]*']), allowed_html() ); ?>
    <?php echo wp_kses( field('text', 'category', 'Category label', $ev['category'] ?? '', ['maxlength' => 60, 'help' => 'Used for the filter on the home page, e.g. Music or Talks.']), allowed_html() ); ?>
    <?php echo wp_kses( field('text', 'summary', 'Short summary', $ev['summary'] ?? '', ['maxlength' => 300, 'class' => 'span-all', 'help' => 'Shown on event cards and in link previews.']), allowed_html() ); ?>
    <div class="field span-all">
      <label for="gatecraft_description">Full description</label>
      <?php rich_editor('gatecraft_description', 'description', $ev['description'] ?? '', true, 380); ?>
      <small class="help">Format text, add images and video from the Media Library, or paste a YouTube or Vimeo link on its own line. Large video files play better from YouTube or Vimeo.<?php echo current_user_can('upload_files') ? '' : ' Your account cannot upload files, so ask an administrator to add media for you.'; ?></small>
    </div>
    <?php echo wp_kses( field('select', 'venue_id', 'Venue', $ev['venue_id'] ?? '', ['options' => $venueOpts, 'help' => 'Address, map, access notes and capacity come from the venue.']), allowed_html() ); ?>
    <?php echo wp_kses( field('number', 'capacity', 'Capacity limit (optional)', $ev['capacity'] ?? '', ['min' => 0, 'help' => 'Leave empty to use the venue capacity. Cannot exceed it.']), allowed_html() ); ?>
    <?php
      // The event's currency. Gatecraft Pro lets the organiser choose it; without Pro it is shown and kept as it is.
      $evCur = !empty($ev['id']) ? event_currency($ev) : site_currency();
      $curLocked = !empty($ev['id']) && qv('SELECT 1 FROM {orders} WHERE event_id = ? LIMIT 1', [(int)$ev['id']]);
    ?>
    <?php if (slot_used('event_form_currency')): slot('event_form_currency', ['ev' => $ev, 'currency' => $evCur, 'locked' => (bool)$curLocked]); else: ?>
      <?php echo wp_kses( field('text', 'currency_show', 'Currency', currency_options()[$evCur] ?? $evCur, ['readonly' => true, 'help' => 'Ticket prices, discounts and payments for this event use this currency.']), allowed_html() ); ?>
    <?php endif; ?>
    <?php echo wp_kses( field('datetime-local', 'starts_at', 'Starts', dt_val($ev['starts_at'] ?? null, $ev), ['required' => true]), allowed_html() ); ?>
    <?php echo wp_kses( field('datetime-local', 'ends_at', 'Ends', dt_val($ev['ends_at'] ?? null, $ev)), allowed_html() ); ?>
    <?php echo wp_kses( field('datetime-local', 'doors_at', 'Doors open', dt_val($ev['doors_at'] ?? null, $ev)), allowed_html() ); ?>
    <?php echo wp_kses( field('select', 'timezone', 'Time zone', (string)($ev['timezone'] ?? ''), ['options' => tz_options('Site time zone (' . wp_timezone_string() . ')'), 'help' => 'The times above are in this time zone, and buyers see them in it. Choose one for an event in another country or online.']), allowed_html() ); ?>
    <?php if (count(languages_enabled()) > 1): ?><?php echo wp_kses( field('select', 'language', 'Event language', (string)($ev['language'] ?? ''), ['options' => language_options('Site default (' . language_name(language_default()) . ')'), 'help' => 'The language of this event page, its booking pages and buyer emails, for visitors who have not chosen one.']), allowed_html() ); ?><?php endif; ?>
    <?php echo wp_kses( field('number', 'max_per_order', 'Max tickets per booking (optional)', $ev['max_per_order'] ?? '', ['min' => 1, 'max' => 100, 'help' => 'Leave empty for no limit across the whole booking. Each ticket category can also have its own maximum.']), allowed_html() ); ?>
    <?php echo wp_kses( field('textarea', 'terms', 'Event terms (shown on the event page)', $ev['terms'] ?? '', ['rows' => 3, 'maxlength' => 5000, 'class' => 'span-all']), allowed_html() ); ?>
    <input type="hidden" name="email_note" value="<?php echo esc_attr( $ev['email_note'] ?? '' ); ?>">
  </div>
  <div class="side stack ef-side">
    <div class="card stack">
      <?php echo wp_kses( field('select', 'status', 'Status', $ev['status'], ['options' => ['draft' => 'Draft (hidden)', 'published' => 'Published', 'archived' => 'Archived'] + ($ev['status'] === 'cancelled' ? ['cancelled' => 'Cancelled'] : [])]), allowed_html() ); ?>
      <?php echo wp_kses( field('select', 'visibility', 'Visibility', $ev['visibility'], ['options' => ['public' => 'Public, listed on the home page', 'unlisted' => 'Unlisted, link only'], 'help' => 'Unlisted events get a private code at the end of their address, so only people with the link can find them. Share the address shown after you save.']), allowed_html() ); ?>
      <?php slot('event_form_visibility', ['ev' => $ev]); ?>
    </div>
    <?php
      $payChoices = (card_enabled() ? ['card' => 'Card (Stripe)'] : []) + (paypal_enabled() ? ['paypal' => paypal_takes($evCur) ? 'PayPal' : 'PayPal (not in ' . $evCur . ')'] : []) + (razorpay_enabled() ? ['razorpay' => razorpay_takes($evCur) ? 'Razorpay' : 'Razorpay (INR only)'] : []) + array_map(fn($m) => $m['name'], offline_methods());
      $allowedPay = json_decode((string)($ev['payment_methods'] ?? ''), true);
    ?>
    <fieldset class="card stack-sm bare-fieldset">
      <legend class="small strong">Payment methods</legend>
      <input type="hidden" name="pay_methods_sent" value="1">
      <?php $ownPay = event_payment_details($ev); $allOffline = offline_methods_all(); ?>
      <?php foreach ($payChoices as $pk => $pl): ?>
        <label class="field-check"><input type="checkbox" name="pay_methods[]" value="<?php echo esc_attr( $pk ); ?>"<?php echo !is_array($allowedPay) || in_array($pk, $allowedPay, true) ? ' checked' : ''; ?>><span><?php echo esc_html( $pl ); ?></span></label>
        <?php if (isset($allOffline[$pk])): $own = $ownPay[$pk] ?? ''; ?>
          <details class="pay-own"<?php echo $own !== '' ? ' open' : ''; ?>>
            <summary class="small"><?php echo esc_html( $own !== '' ? 'Payment details for this event' : 'Use different payment details for this event' ); ?></summary>
            <?php echo wp_kses( field('textarea', 'pay_details[' . $pk . ']', 'Instructions for ' . $pl . ' (this event only)', $own !== '' ? $own : $allOffline[$pk]['instructions'], ['rows' => 4, 'id' => 'f_payd_' . $pk,
              'help' => 'For example another bank account or PayPay ID. Leave it as it is, or empty, to use the default from Settings. You can use {amount}, {booking_reference} and {pay_deadline}.']), allowed_html() ); ?>
          </details>
        <?php endif; ?>
      <?php endforeach; ?>
      <?php if (!$payChoices): ?><p class="small text-red">No payment method is on. Turn one on in Settings, Checkout and payments.</p><?php endif; ?>
      <span class="small muted">Buyers choose one of these at checkout. Free tickets skip payment. <a href="/admin/settings?tab=checkout">Edit methods</a></span>
    </fieldset>
    <div class="card stack-sm">
      <label for="cover" class="small strong">Cover image</label>
      <div class="drop">
        <?php if ($cover): ?><img src="<?php echo esc_url( $cover ); ?>" alt="Current cover image"><label class="field-check"><input type="checkbox" name="remove_cover" value="1"><span>Remove this image</span></label><?php endif; ?>
        <input id="cover" type="file" name="cover" accept="image/jpeg,image/png,image/webp">
        <span>JPG, PNG or WebP up to 6 MB. The banner is shown at a 4:3 ratio, so 1600 × 1200 works best.</span>
      </div>
      <?php echo wp_kses( field('checkbox', 'hero_overlay', 'Darken the banner so the text is easy to read', (int)($ev['hero_overlay'] ?? 1), ['help' => 'Switch off to show the image as it is. The text then sits on a translucent panel.']), allowed_html() ); ?>
    </div>
    <?php slot('event_form_side', ['ev' => $ev, 'isNew' => $isNew]); ?>
  </div>
  <div class="form-actions ef-actions">
    <a class="btn btn-cancel" href="<?php echo esc_url( $isNew ? '/admin/events' : '/admin/events/' . (int)$ev['id'] ); ?>">Cancel</a>
    <button class="btn btn-save" type="submit"><?php echo $isNew ? 'Create event' : 'Save changes'; ?></button>
  </div>
</form>

<?php if (!$isNew && $ev['visibility'] === 'unlisted'): ?>
<section class="card stack">
  <h2>Private address</h2>
  <?php if (event_address_guessable($ev)): ?>
  <div class="alert alert-warn">This address can be guessed from the title, because it was made before unlisted events got a private code. Anyone who guesses it can open the page and book. Give the event a new private address.</div>
  <?php else: ?>
  <p class="small muted">Only people with the link can find this event. If the link was shared more widely than you wanted, give the event a new private address.</p>
  <?php endif; ?>
  <form method="post" action="/admin/events/<?php echo (int)$ev['id']; ?>/renew-address" data-confirm="Give this event a new private address? The old address stops working at once, also in emails and posts already shared, and pages that show this event with a widget, block or shortcode need the event picked again. Tickets and bookings keep working.">
    <?php echo wp_kses( csrf_field(), allowed_html() ); ?>
    <button class="btn btn-sm" type="submit">Give this event a new private address</button>
  </form>
</section>
<?php endif; ?>

<?php if (!$isNew): ?>
<section class="card stack">
  <h2>Danger zone</h2>
  <?php if ($ev['status'] !== 'cancelled'): ?>
  <form method="post" action="/admin/events/<?php echo (int)$ev['id']; ?>/cancel" class="stack" data-confirm="Cancel this event? This cannot be undone.">
    <?php echo wp_kses( csrf_field(), allowed_html() ); ?>
    <p class="small muted">Cancelling stops sales, closes unpaid bookings and, if you choose, emails every confirmed buyer. Refund paid bookings from the Bookings page afterwards.</p>
    <div class="form-grid">
      <?php echo wp_kses( field('text', 'confirm_title', 'Type the event title to confirm', '', ['autocomplete' => 'off']), allowed_html() ); ?>
      <?php echo wp_kses( field('text', 'note', 'Message to buyers (optional)', '', ['maxlength' => 1000]), allowed_html() ); ?>
    </div>
    <?php echo wp_kses( field('checkbox', 'notify', 'Email all confirmed buyers', true), allowed_html() ); ?>
    <div><button class="btn btn-danger" type="submit">Cancel event</button></div>
  </form>
  <?php endif; ?>
  <form method="post" action="/admin/events/<?php echo (int)$ev['id']; ?>/delete" data-confirm="Delete this event permanently?">
    <?php echo wp_kses( csrf_field(), allowed_html() ); ?>
    <p class="small muted">Delete is only possible while the event has no bookings.</p>
    <button class="btn btn-danger btn-sm mt-8" type="submit">Delete event</button>
  </form>
</section>
<?php endif; ?>
