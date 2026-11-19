<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
$wd = [1 => 'Mon', 2 => 'Tue', 3 => 'Wed', 4 => 'Thu', 5 => 'Fri', 6 => 'Sat', 7 => 'Sun'];
$wdLong = [1 => 'Monday', 2 => 'Tuesday', 3 => 'Wednesday', 4 => 'Thursday', 5 => 'Friday', 6 => 'Saturday', 7 => 'Sunday'];
$inSeries = !empty($ev['series_id']);
$future = array_filter($dates, fn($d) => $d['starts_at'] > now());
$drafts = count(array_filter($future, fn($d) => $d['status'] === 'draft'));
?>
<?php include_template('admin/partials/event_head', ['ev' => $ev, 'tab' => 'repeat']); ?>

<?php if ($inSeries): ?>
<section class="card card-flush">
  <div class="card-head">
    <div><h2>Dates in this series</h2><p class="sub"><?php echo esc_html( plural(count($dates), 'date') . ', ' . count($future) . ' still to come. Each date is its own event with its own bookings, check-in and report.' ); ?></p></div>
    <div class="row">
      <?php if ($drafts): ?>
      <form method="post" action="/admin/events/<?php echo (int)$ev['id']; ?>/series-publish" class="inline-form" data-confirm="<?php echo esc_attr( 'Every future draft date that has ticket categories goes live and goes on sale.' ); ?>" data-confirm-title="Publish the draft dates?" data-confirm-ok="Publish" data-confirm-tone="ok"><?php echo wp_kses( csrf_field(), allowed_html() ); ?><button class="btn btn-save btn-sm" type="submit"><?php echo esc_html( 'Publish ' . plural($drafts, 'draft') ); ?></button></form>
      <?php endif; ?>
    </div>
  </div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Date</th><th>Title</th><th>Status</th><th class="num">Tickets sold</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($dates as $d): ?>
      <tr<?php echo (int)$d['id'] === (int)$ev['id'] ? ' class="row-on"' : ''; ?>>
        <td class="strong"><?php echo esc_html( fmt_dt($d['starts_at'], $d) ); ?><?php if ((int)$d['id'] === (int)$ev['id']): ?> <span class="tiny muted">(this event)</span><?php endif; ?></td>
        <td translate="no"><?php echo esc_html( $d['title'] ); ?></td>
        <td><?php echo wp_kses( badge($d['status']), allowed_html() ); ?></td>
        <td class="num"><?php echo (int)$d['sold']; ?></td>
        <td class="num"><a class="btn btn-sm" href="/admin/events/<?php echo (int)$d['id']; ?>">Open</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>

<form method="post" action="/admin/events/<?php echo (int)$ev['id']; ?>/series-apply" class="card stack" data-confirm="<?php echo esc_attr( 'The chosen parts of this event are copied to the other dates. Bookings are not touched.' ); ?>" data-confirm-title="Apply to other dates?" data-confirm-ok="Apply" data-confirm-tone="ok">
  <?php echo wp_kses( csrf_field(), allowed_html() ); ?>
  <div><h2>Apply changes from this date to others</h2><p class="sub">Change one date first (for example the description or a price), then copy the change to the rest of the series. Tickets already sold keep the price they were sold at.</p></div>
  <div class="stack-sm">
    <?php foreach (SERIES_APPLY as $k => $label): ?><label class="check"><input type="checkbox" name="apply_<?php echo esc_attr( $k ); ?>" value="1"> <?php echo esc_html( $label ); ?></label><?php endforeach; ?>
  </div>
  <div class="row">
    <label class="pay-option"><input type="radio" name="scope" value="later" checked> Later dates only</label>
    <label class="pay-option"><input type="radio" name="scope" value="all"> All other dates</label>
  </div>
  <div class="form-actions"><button class="btn btn-save" type="submit">Apply</button></div>
</form>
<?php endif; ?>

<form method="get" action="/admin/events/<?php echo (int)$ev['id']; ?>/repeat#preview" class="card stack" id="schedule">
  <input type="hidden" name="preview" value="1">
  <div>
    <h2><?php echo esc_html( $inSeries ? 'Add more dates' : 'Repeat this event' ); ?></h2>
    <p class="sub">Each new date is a copy of this event: same venue, ticket categories and prices, and the parts you choose below. Ticket sale windows move with each date. Change any date on its own afterwards.</p>
  </div>
  <div class="form-grid">
    <?php echo wp_kses( field('select', 'freq', 'Repeats', $rule['freq'], ['options' => SERIES_FREQ, 'data' => ['reveal' => 'rf']]), allowed_html() ); ?>
    <?php echo wp_kses( field('select', 'interval', 'How often', (string)$rule['interval'], ['options' => ['1' => 'Each time', '2' => 'Every second one', '3' => 'Every third one', '4' => 'Every fourth one', '6' => 'Every sixth one', '12' => 'Every twelfth one'], 'help' => 'Every second one means every other day, week or month.', 'class' => 'rf rf-daily rf-weekly rf-monthly_date rf-monthly_weekday']), allowed_html() ); ?>
    <div class="field span-all rf rf-weekly">
      <span class="label">On these days</span>
      <div class="row"><?php foreach ($wd as $n => $l): ?><label class="check"><input type="checkbox" name="weekdays[]" value="<?php echo (int)$n; ?>"<?php echo in_array($n, $rule['weekdays'], true) ? ' checked' : ''; ?>> <?php echo esc_html( $l ); ?></label><?php endforeach; ?></div>
    </div>
    <?php echo wp_kses( field('select', 'nth', 'Which one in the month', (string)$rule['nth'], ['options' => ['1' => 'First', '2' => 'Second', '3' => 'Third', '4' => 'Fourth', '-1' => 'Last'], 'class' => 'rf rf-monthly_weekday']), allowed_html() ); ?>
    <?php echo wp_kses( field('select', 'weekday', 'Weekday', (string)$rule['weekday'], ['options' => $wdLong, 'class' => 'rf rf-monthly_weekday']), allowed_html() ); ?>
    <?php echo wp_kses( field('date', 'from', 'First possible date', $rule['from'], ['help' => 'Monthly on the same date uses the day of this date.', 'class' => 'rf rf-daily rf-weekly rf-monthly_date rf-monthly_weekday']), allowed_html() ); ?>
    <?php echo wp_kses( field('time', 'time', 'Start time', $rule['time'], ['help' => 'End and doors keep the same distance to the start as in this event.']), allowed_html() ); ?>
    <?php echo wp_kses( field('select', 'end', 'Ends', $rule['end'], ['options' => ['count' => 'After a number of dates', 'until' => 'On a date'], 'class' => 'rf rf-daily rf-weekly rf-monthly_date rf-monthly_weekday', 'data' => ['reveal' => 're']]), allowed_html() ); ?>
    <?php echo wp_kses( field('number', 'count', 'Number of dates', (string)$rule['count'], ['min' => 1, 'max' => SERIES_MAX, 'help' => 'Up to ' . SERIES_MAX . ' at a time.', 'class' => 're re-count']), allowed_html() ); ?>
    <?php echo wp_kses( field('date', 'until', 'Last possible date', $rule['until'], ['class' => 're re-until']), allowed_html() ); ?>
    <?php echo wp_kses( field('textarea', 'skip', 'Skip these dates (optional)', implode("\n", $rule['skip']), ['rows' => 3, 'placeholder' => '2026-12-31', 'help' => 'One date per line, as YYYY-MM-DD. For holidays or a closed venue.', 'class' => 'rf rf-daily rf-weekly rf-monthly_date rf-monthly_weekday']), allowed_html() ); ?>
    <?php echo wp_kses( field('textarea', 'extra', 'Add these dates (optional)', implode("\n", $rule['extra']), ['rows' => 3, 'placeholder' => '2027-01-02', 'help' => 'One date per line. For "Only on the dates I list", put every date here.']), allowed_html() ); ?>
    <?php echo wp_kses( field('select', 'title_mode', 'Titles', $rule['title'], ['options' => ['same' => 'Same title for every date', 'date' => 'Add the date to each title']]), allowed_html() ); ?>
    <?php echo wp_kses( field('select', 'status', 'New dates are', $rule['status'], ['options' => ['draft' => 'Drafts (publish them when ready)', 'published' => 'Published and on sale']]), allowed_html() ); ?>
    <div class="span-all stack-sm">
      <strong class="small">Also copy</strong>
      <?php foreach (EVENT_COPY_PARTS as $k => $label): ?>
        <label class="check"><input type="checkbox" name="copy_<?php echo esc_attr( $k ); ?>" value="1"<?php echo !empty($rule['copy'][$k]) ? ' checked' : ''; ?>> <?php echo esc_html( $label ); ?></label>
      <?php endforeach; ?>
    </div>
  </div>
  <div class="form-actions"><button class="btn" type="submit">Preview dates</button></div>
</form>

<?php if ($error): ?><div class="alert alert-error"><?php echo esc_html( $error ); ?></div><?php endif; ?>
<?php if ($preview): ?>
<form method="post" action="/admin/events/<?php echo (int)$ev['id']; ?>/repeat" class="card stack" id="preview">
  <?php echo wp_kses( csrf_field(), allowed_html() ); ?>
  <input type="hidden" name="rule" value="<?php echo esc_attr( (string)wp_json_encode($rule) ); ?>">
  <div><h2><?php echo esc_html( plural(count($preview), 'new date') ); ?></h2><p class="sub">Check the list, then create them. Nothing is created until you press the button.</p></div>
  <ol class="date-list">
    <?php foreach ($preview as $d): ?><li><?php echo esc_html( fmt_dt($d) ); ?></li><?php endforeach; ?>
  </ol>
  <div class="form-actions">
    <a class="btn btn-cancel" href="/admin/events/<?php echo (int)$ev['id']; ?>/repeat">Cancel</a>
    <button class="btn btn-save" type="submit"><?php echo esc_html( 'Create ' . plural(count($preview), 'date') ); ?></button>
  </div>
</form>
<?php endif; ?>

<?php if ($inSeries): ?>
<section class="card stack-sm">
  <h2>Tidy up</h2>
  <div class="row">
    <form method="post" action="/admin/events/<?php echo (int)$ev['id']; ?>/series-clean" class="inline-form" data-confirm="<?php echo esc_attr( 'Draft dates without bookings are deleted. Published dates and this event stay.' ); ?>" data-confirm-title="Delete draft dates?" data-confirm-ok="Delete"><?php echo wp_kses( csrf_field(), allowed_html() ); ?><button class="btn btn-sm" type="submit">Delete unbooked draft dates</button></form>
    <form method="post" action="/admin/events/<?php echo (int)$ev['id']; ?>/series-leave" class="inline-form" data-confirm="<?php echo esc_attr( 'This event stays as it is, but no longer shows the other dates, and changes to the series no longer reach it.' ); ?>" data-confirm-title="Take this event out of the series?" data-confirm-ok="Take it out"><?php echo wp_kses( csrf_field(), allowed_html() ); ?><button class="btn btn-sm" type="submit">Take this event out of the series</button></form>
  </div>
</section>
<?php endif; ?>
