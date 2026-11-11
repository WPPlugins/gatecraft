<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php include_template('admin/partials/event_head', ['ev' => $ev, 'tab' => 'backup']); ?>
<section class="card main stack">
  <h2>Export this event</h2>
  <p class="small muted">One file with the event, its ticket categories and prices, discounts, checkout questions, announcements, sponsors, page layout and design, and all images. Import it on another Gatecraft site or into the standalone version.</p>
  <form method="post" action="/admin/events/<?php echo (int)$ev['id']; ?>/export" class="stack">
    <?php echo wp_kses( csrf_field(), allowed_html() ); ?>
    <?php if ($canBookings): ?>
    <label class="field-check"><input type="checkbox" name="with_bookings" value="1" data-toggle-target="bk-pass"><span><strong>Include bookings</strong> (<?php echo (int)$orders; ?> orders, with buyers, tickets and check-in status)<small class="help">Needed to move a live event. The file then holds personal data, so it is encrypted and needs the password to import.</small></span></label>
    <div id="bk-pass" class="field" hidden>
      <label for="bk_password">Password for the file</label>
      <input id="bk_password" name="password" type="password" minlength="10" autocomplete="new-password">
      <span class="help">At least 10 characters. Keep it safe: without it the file cannot be opened, and nobody can recover it.</span>
    </div>
    <?php else: ?>
    <p class="small muted">Exporting bookings is limited to administrators.</p>
    <?php endif; ?>
    <div class="form-actions"><button class="btn btn-save" type="submit">Download event file</button></div>
  </form>
  <p class="small muted">Card payment records are not exported. Importing always creates a draft, so nothing goes live by surprise.</p>
</section>
