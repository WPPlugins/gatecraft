<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
$v = $sel ?? ['id' => 0, 'name' => '', 'address' => '', 'city' => '', 'region' => '', 'postal_code' => '', 'country' => '', 'map_url' => '', 'capacity' => 0,
  'description' => '', 'accessibility' => '', 'transport' => '', 'contact_name' => '', 'contact_email' => '', 'contact_phone' => '', 'checkin_opens_minutes' => 60, 'is_active' => 1];
$secRow = function (array $gc_s, int $i): string {
    $id = (int)($gc_s['id'] ?? 0); $k = $id ?: '__k__';
    return '<div class="sec-row" data-row>'
        . '<input type="hidden" name="sec_id[]" value="' . $id . '">'
        . '<i class="dot sc-' . ($i % 8) . '" data-sec-dot aria-hidden="true"></i>'
        . '<label class="sr-only" for="sn' . e((string)$k) . '">' . e(t('Section name')) . '</label><input id="sn' . e((string)$k) . '" type="text" name="sec_name[]" value="' . e($gc_s['name'] ?? '') . '" maxlength="120" placeholder="' . e(t('For example Floor')) . '">'
        . '<label class="sr-only" for="sc' . e((string)$k) . '">' . e(t('Seats')) . '</label><div class="input-affix sec-seats"><input id="sc' . e((string)$k) . '" type="number" name="sec_cap[]" value="' . e((string)($gc_s['capacity'] ?? '')) . '" min="0" inputmode="numeric" data-sec-cap placeholder="0"><span>' . e(t('seats')) . '</span></div>'
        . '<span class="sec-share small muted" data-sec-share></span>'
        . '<button class="icon-btn" type="button" data-remove-row aria-label="' . e(t('Remove section')) . '" title="' . e(t('Remove section')) . '">&times;</button>'
        . '</div>';
};
?>
<div class="page-head">
  <div>
    <a class="back" href="/admin/venues"><?php echo wp_kses( icon('arrow-left'), allowed_html() ); ?> Venues</a>
    <h1 class="mt-8"><?php echo esc_html( $v['id'] ? $v['name'] : 'New venue' ); ?></h1>
    <?php if ($v['id']): ?><div class="row small muted mt-8"><?php echo wp_kses( $v['is_active'] ? badge('ok', 'Active') : badge('void', 'Inactive'), allowed_html() ); ?> <?php echo esc_html( number_format((int)$v['capacity']) . ' seats · ' . plural(count($sections), 'section') ); ?></div><?php endif; ?>
  </div>
  <?php if ($v['id']): ?>
  <div class="row">
    <a class="btn" href="/admin/events?venue=<?php echo (int)$v['id']; ?>"><?php echo wp_kses( icon('calendar'), allowed_html() ); ?> Events here</a>
    <?php if ($v['is_active']): ?><a class="btn" href="/admin/events/new?venue=<?php echo (int)$v['id']; ?>"><?php echo wp_kses( icon('plus'), allowed_html() ); ?> New event here</a><?php endif; ?>
  </div>
  <?php endif; ?>
</div>

<form class="venue-form" method="post" action="/admin/venues/save">
  <?php echo wp_kses( csrf_field(), allowed_html() ); ?>
  <input type="hidden" name="id" value="<?php echo (int)$v['id']; ?>">
  <div class="vf-main stack">
    <section class="card stack">
      <div class="card-title"><span class="ct-ic ic-teal"><?php echo wp_kses( icon('pin'), allowed_html() ); ?></span><h2>Name and location</h2></div>
      <div class="form-grid fg-4">
        <?php echo wp_kses( field('text', 'name', 'Venue name', $v['name'], ['required' => true, 'maxlength' => 190, 'class' => 'span-2']), allowed_html() ); ?>
        <?php echo wp_kses( field('text', 'address', 'Street address', $v['address'], ['maxlength' => 255, 'class' => 'span-2']), allowed_html() ); ?>
        <?php echo wp_kses( field('text', 'city', 'City', $v['city'], ['maxlength' => 120]), allowed_html() ); ?>
        <?php echo wp_kses( field('text', 'region', 'Prefecture or region', $v['region'], ['maxlength' => 120]), allowed_html() ); ?>
        <?php echo wp_kses( field('text', 'postal_code', 'Postal code', $v['postal_code'], ['maxlength' => 20]), allowed_html() ); ?>
        <?php echo wp_kses( field('text', 'country', 'Country', $v['country'], ['maxlength' => 80]), allowed_html() ); ?>
        <div class="field span-all">
          <label for="f_map_url">Map link</label>
          <div class="row nowrap"><input type="url" id="f_map_url" name="map_url" value="<?php echo esc_attr( (string)$v['map_url'] ); ?>" maxlength="500" placeholder="https://maps.google.com/…" class="grow"><?php if ($v['map_url']): ?><a class="btn" href="<?php echo esc_url( $v['map_url'] ); ?>" target="_blank" rel="noopener"><?php echo wp_kses( icon('external'), allowed_html() ); ?> Open</a><?php endif; ?></div>
          <small class="help">Event pages link to it, so visitors can find the venue. Must start with https://</small>
        </div>
      </div>
    </section>

    <section class="card stack" data-seat-editor>
      <div class="card-title"><span class="ct-ic ic-blue"><?php echo wp_kses( icon('users'), allowed_html() ); ?></span><h2>Seats and sections</h2></div>
      <p class="sub">Sections are zones with their own seat count, such as Floor and Balcony. An event can turn them into ticket categories in one click. No sections needed for a single standing room.</p>
      <div class="seatbar seatbar-lg" data-seat-bar aria-hidden="true"></div>
      <p class="small" data-seat-summary role="status"></p>
      <div class="sec-list" data-sections>
        <?php foreach ($sections as $i => $gc_s) echo wp_kses( $secRow($gc_s, $i), allowed_html() ); ?>
      </div>
      <template id="section-row"><?php echo wp_kses( $secRow([], 0), allowed_html() ); ?></template>
      <div><button class="btn btn-sm" type="button" data-add-section><?php echo wp_kses( icon('plus'), allowed_html() ); ?> Add section</button></div>
      <noscript><p class="small muted">Turn on JavaScript to add sections, or save and add one at a time.</p></noscript>
    </section>

    <section class="card stack">
      <div class="card-title"><span class="ct-ic ic-violet"><?php echo wp_kses( icon('info'), allowed_html() ); ?></span><h2>For attendees</h2></div>
      <div class="form-grid">
        <?php echo wp_kses( field('textarea', 'accessibility', 'Accessibility', $v['accessibility'], ['rows' => 3, 'maxlength' => 3000, 'placeholder' => 'Step-free entrance, lift, accessible toilets…', 'help' => 'Shown on event pages and printed tickets.']), allowed_html() ); ?>
        <?php echo wp_kses( field('textarea', 'transport', 'Getting there', $v['transport'], ['rows' => 3, 'maxlength' => 3000, 'placeholder' => 'Nearest station, exit, parking…', 'help' => 'Shown on event pages and printed tickets.']), allowed_html() ); ?>
        <?php echo wp_kses( field('textarea', 'description', 'About the venue', $v['description'], ['rows' => 3, 'maxlength' => 5000, 'class' => 'span-all']), allowed_html() ); ?>
      </div>
    </section>

    <section class="card stack">
      <div class="card-title"><span class="ct-ic ic-amber"><?php echo wp_kses( icon('users'), allowed_html() ); ?></span><h2>Venue contact</h2><span class="small muted">For your team only</span></div>
      <div class="form-grid fg-3">
        <?php echo wp_kses( field('text', 'contact_name', 'Name', $v['contact_name'], ['maxlength' => 120]), allowed_html() ); ?>
        <?php echo wp_kses( field('email', 'contact_email', 'Email', $v['contact_email'], ['maxlength' => 190]), allowed_html() ); ?>
        <?php echo wp_kses( field('tel', 'contact_phone', 'Phone', $v['contact_phone'], ['maxlength' => 40]), allowed_html() ); ?>
      </div>
    </section>
  </div>

  <aside class="vf-side stack">
    <section class="card stack-sm">
      <h2>Capacity</h2>
      <?php echo wp_kses( field('number', 'capacity', 'Total seats', $v['capacity'], ['min' => 0, 'inputmode' => 'numeric', 'data' => ['seat-total' => '1'], 'help' => 'The limit for every event here. Leave 0 to use the sum of the sections.']), allowed_html() ); ?>
      <div class="field">
        <label for="f_checkin_opens_minutes">Door check-in opens</label>
        <div class="input-affix"><input type="number" id="f_checkin_opens_minutes" name="checkin_opens_minutes" value="<?php echo (int)$v['checkin_opens_minutes']; ?>" min="0" max="1440" inputmode="numeric"><span>min</span></div>
        <small class="help">Minutes before the event starts.</small>
      </div>
    </section>
    <section class="card">
      <div class="toggle-row tr-flush">
        <div><label class="strong small" for="f_is_active">Active</label><span class="help">Inactive venues stay on past events but are not offered for new ones.</span></div>
        <input type="hidden" name="is_active" value="0"><input type="checkbox" class="sw" id="f_is_active" name="is_active" value="1"<?php echo $v['is_active'] ? ' checked' : ''; ?>>
      </div>
    </section>
    <?php if ($v['id']): ?>
    <section class="card stack-sm">
      <div class="row-between"><h2>Upcoming here</h2><a class="small strong" href="/admin/events?venue=<?php echo (int)$v['id']; ?>"><?php echo esc_html( (int)$stats['upcoming'] . ' upcoming, ' . (int)$stats['past'] . ' past' ); ?></a></div>
      <?php if (!$next): ?><p class="small muted">No upcoming events.</p><?php endif; ?>
      <?php foreach ($next as $n): ?>
        <a class="mini-event" href="/admin/events/<?php echo (int)$n['id']; ?>"><?php $nts = lstrtotime($n['starts_at']); ?><span class="me-date"><b><?php echo esc_html( ldate('j', $nts) ); ?></b><?php echo esc_html( current_language() === 'ja' ? ldate('n', $nts) . '月' : ldate('M', $nts) ); ?></span><span class="me-t"><span translate="no"><?php echo esc_html( $n['title'] ); ?></span><span class="tiny muted"><?php echo esc_html( fmt_dt($n['starts_at'], $n) ); ?></span></span><?php echo wp_kses( badge($n['status']), allowed_html() ); ?></a>
      <?php endforeach; ?>
    </section>
    <?php endif; ?>
  </aside>

  <div class="ef-actions vf-actions">
    <div class="form-actions">
      <a class="btn btn-cancel" href="/admin/venues">Cancel</a>
      <button class="btn btn-save" type="submit">Save venue</button>
    </div>
  </div>
</form>

<?php if ($v['id']): ?>
<section class="card danger-zone row-between">
  <div><strong>Delete this venue</strong><p class="small muted">Only possible when no event uses it. Otherwise switch it to inactive.</p></div>
  <form method="post" action="/admin/venues/<?php echo (int)$v['id']; ?>/delete" data-confirm="The venue and its sections are deleted." data-confirm-title="Delete this venue?" data-confirm-ok="Delete"><?php echo wp_kses( csrf_field(), allowed_html() ); ?><button class="btn btn-danger btn-sm" type="submit">Delete venue</button></form>
</section>
<?php endif; ?>
