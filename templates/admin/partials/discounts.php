<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
/** Shared by Discounts page and the event Discounts tab. $eventId null = all events. */
$return = $eventId ? "/admin/events/$eventId/discounts" : '/admin/discounts';
$d = $edit;
$evOpts = ['' => 'All events'];
foreach ($events as $x) $evOpts[$x['id']] = $x['title'] . ' (' . fmt_date($x['starts_at'], $x) . ')';
$catOpts = ['' => 'All categories'];
foreach ($cats as $c) $catOpts[$c['id']] = $c['name'];
$n = now();
// The currency of a fixed amount: the event's on an event's tab, else the discount's own (the site's for a new one).
$dEvent = $eventId ?: (int)($d['event_id'] ?? 0);
$dcur = $dEvent ? event_currency(q1('SELECT currency FROM {events} WHERE id = ?', [$dEvent])) : currency_code($d['currency'] ?? site_currency());
?>
<div class="split">
  <section class="card card-flush main">
    <div class="card-head"><h2>Discounts</h2><span class="small muted">One discount per booking. If a code and an automatic discount both apply, the bigger saving wins.</span></div>
    <?php if (!$discounts): ?><div class="card-body muted">No discounts yet.</div><?php else: ?>
    <div class="table-wrap"><table class="table">
      <thead><tr><th>Discount</th><th>Rule</th><th>Applies to</th><th>Used</th><th>Valid</th><th>Status</th><th></th></tr></thead>
      <tbody>
      <?php foreach ($discounts as $r):
        $ended = $r['ends_at'] && $r['ends_at'] < $n; $full = $r['max_uses'] !== null && $r['uses'] >= $r['max_uses'];
        [$sl, $tone] = !$r['is_active'] ? ['Off', 'grey'] : ($ended ? ['Ended', 'grey'] : ($full ? ['Used up', 'amber'] : (($r['starts_at'] && $r['starts_at'] > $n) ? ['Scheduled', 'blue'] : ['Active', 'green']))); ?>
        <tr>
          <td><strong class="mono"><?php echo esc_html( $r['code'] ?: $r['name'] ); ?></strong><div class="tiny muted"><?php echo esc_html( $r['auto_apply'] ? 'Automatic' : 'Code' ); ?><?php echo $r['code'] ? ' · ' . esc_html($r['name']) : ''; ?></div></td>
          <td class="small"><?php echo esc_html( discount_describe($r) ); ?></td>
          <td class="small"><?php echo esc_html( $r['event_title'] ?: 'All events' ); ?><?php echo $r['cat_name'] ? ' · ' . esc_html($r['cat_name']) : ''; ?></td>
          <td class="small"><?php echo (int)$r['uses']; ?><?php echo esc_html( $r['max_uses'] !== null ? ' / ' . (int)$r['max_uses'] : '' ); ?><?php echo esc_html( $r['max_per_email'] ? ', ' . (int)$r['max_per_email'] . ' per email' : '' ); ?></td>
          <td class="small"><?php echo $r['starts_at'] || $r['ends_at'] ? esc_html(trim(($r['starts_at'] ? fmt_date($r['starts_at'], wp_timezone()) : '') . ' to ' . ($r['ends_at'] ? fmt_date($r['ends_at'], wp_timezone()) : 'open'))) : 'Always'; ?></td>
          <td><span class="badge badge-<?php echo esc_attr( $tone ); ?>"><?php echo esc_html( $sl ); ?></span></td>
          <td class="num"><a class="btn btn-sm" href="?edit=<?php echo (int)$r['id']; ?>">Edit</a></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <?php endif; ?>
  </section>

  <form class="card side stack" method="post" action="/admin/discounts/save">
    <?php echo wp_kses( csrf_field(), allowed_html() ); ?>
    <input type="hidden" name="id" value="<?php echo esc_attr( (int)($d['id'] ?? 0) ); ?>">
    <input type="hidden" name="_return" value="<?php echo esc_attr( $return ); ?>">
    <h2><?php echo $d ? 'Edit discount' : 'New discount'; ?></h2>
    <?php echo wp_kses( field('text', 'name', 'Name', $d['name'] ?? '', ['required' => true, 'maxlength' => 120, 'placeholder' => 'Members']), allowed_html() ); ?>
    <?php slot('discount_fields', ['d' => $d]); ?>
    <?php echo wp_kses( field('text', 'code', 'Code', $d['code'] ?? '', ['maxlength' => 40, 'placeholder' => 'MEMBERS15', 'help' => 'Letters, numbers, dash and underscore. Not case sensitive.', 'autocomplete' => 'off']), allowed_html() ); ?>
    <div class="form-grid">
      <?php echo wp_kses( field('select', 'type', 'Type', $d['type'] ?? 'percent', ['options' => ['percent' => 'Percent off', 'fixed' => 'Fixed amount off']]), allowed_html() ); ?>
      <?php echo wp_kses( field('text', 'value', 'Value', $d ? ($d['type'] === 'fixed' ? from_minor((int)$d['value'], $dcur) : (string)$d['value']) : '', ['required' => true, 'inputmode' => 'decimal', 'help' => 'Percent: 1 to 100. Fixed: amount in ' . $dcur . '.']), allowed_html() ); ?>
      <?php if (!$eventId && count($currencies ?? []) > 1): ?><?php echo wp_kses( field('select', 'currency', 'Currency of a fixed amount', $dcur, ['options' => currency_options($currencies), 'help' => 'A fixed amount only applies to events in this currency. A discount for one event uses the event\'s currency.']), allowed_html() ); ?><?php endif; ?>
      <?php echo wp_kses( field('select', 'applies_per', 'Fixed amount per', $d['applies_per'] ?? 'order', ['options' => ['order' => 'Booking', 'ticket' => 'Ticket']]), allowed_html() ); ?>
      <?php echo wp_kses( field('number', 'min_qty', 'Minimum tickets in the booking', $d['min_qty'] ?? 1, ['min' => 1, 'help' => 'The code only works when the booking has at least this many tickets.']), allowed_html() ); ?>
      <?php echo wp_kses( field('number', 'max_uses', 'Total uses', $d['max_uses'] ?? '', ['min' => 1, 'placeholder' => 'Unlimited']), allowed_html() ); ?>
      <?php echo wp_kses( field('number', 'max_per_email', 'Uses per email', $d['max_per_email'] ?? '', ['min' => 1, 'placeholder' => 'Unlimited']), allowed_html() ); ?>
    </div>
    <?php if ($eventId): ?>
      <input type="hidden" name="event_id" value="<?php echo esc_attr( (int)($d ? (int)$d['event_id'] : $eventId) ); ?>">
      <?php echo wp_kses( field('select', 'category_id', 'Ticket category', $d['category_id'] ?? '', ['options' => $catOpts]), allowed_html() ); ?>
    <?php else: ?>
      <?php echo wp_kses( field('select', 'event_id', 'Event', $d['event_id'] ?? '', ['options' => $evOpts, 'help' => 'To limit a discount to one ticket category, create it from the event\'s Discounts tab.']), allowed_html() ); ?>
    <?php endif; ?>
    <div class="form-grid">
      <?php echo wp_kses( field('datetime-local', 'starts_at', 'Starts', dt_val($d['starts_at'] ?? null)), allowed_html() ); ?>
      <?php echo wp_kses( field('datetime-local', 'ends_at', 'Ends', dt_val($d['ends_at'] ?? null)), allowed_html() ); ?>
    </div>
    <input type="hidden" name="is_active" value="0"><?php echo wp_kses( field('checkbox', 'is_active', 'Active', $d ? $d['is_active'] : true), allowed_html() ); ?>
    <div class="form-actions">
      <a class="btn btn-cancel" href="<?php echo esc_url( $return ); ?>">Cancel</a>
      <button class="btn btn-save" type="submit">Save discount</button>
    </div>
  </form>
</div>
<?php if ($d): ?>
<form method="post" action="/admin/discounts/<?php echo (int)$d['id']; ?>/delete" data-confirm="Delete this discount?"><?php echo wp_kses( csrf_field(), allowed_html() ); ?><input type="hidden" name="_return" value="<?php echo esc_attr( $return ); ?>"><button class="btn btn-danger btn-sm" type="submit">Delete discount</button></form>
<?php endif; ?>
