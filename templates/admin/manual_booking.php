<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
$evOpts = ['' => 'Choose an event'];
foreach ($events as $x) $evOpts[$x['id']] = $x['title'] . ' (' . fmt_date($x['starts_at'], $x) . ')';
if ($ev && !isset($evOpts[$ev['id']])) $evOpts[$ev['id']] = $ev['title'] . ' (' . fmt_date($ev['starts_at'], $ev) . ')';
$help = [
    'comp' => 'Free tickets for guests, artists, press and sponsors. Counted as tickets, not as revenue.',
    'cash' => 'Someone paying in cash at the door or the box office. Counted as revenue at the normal price.',
    'door_card' => 'Someone paying by card on your own terminal at the door. Counted as revenue at the normal price.',
];
?>
<div class="page-head">
  <div>
    <a class="back" href="/admin/orders"><?php echo wp_kses( icon('arrow-left'), allowed_html() ); ?> Bookings</a>
    <h1 class="mt-8">New booking</h1>
    <p>Add guest-list names and door sales. The booking is confirmed straight away and the tickets work at check-in.</p>
  </div>
</div>

<form method="get" action="/admin/orders/new" class="card filters" data-autosubmit>
  <?php echo wp_kses( field('select', 'event', 'Event', $ev['id'] ?? '', ['options' => $evOpts]), allowed_html() ); ?>
  <input type="hidden" name="kind" value="<?php echo esc_attr( $kind ); ?>">
  <button class="btn" type="submit">Choose</button>
</form>

<?php if (!$ev): ?>
  <section class="card"><p class="muted">Choose the event first. Events that ended more than a day ago are not listed.</p></section>
<?php elseif (!$cats): ?>
  <section class="card"><p class="muted">This event has no ticket categories yet. <a href="/admin/events/<?php echo (int)$ev['id']; ?>/tickets">Add one on the Tickets and prices tab.</a></p></section>
<?php else: ?>
<form method="post" action="/admin/orders/new" class="stack">
  <?php echo wp_kses( csrf_field(), allowed_html() ); ?>
  <input type="hidden" name="event_id" value="<?php echo (int)$ev['id']; ?>">
  <section class="card stack">
    <h2>Type of booking</h2>
    <div class="stack-sm">
      <?php foreach (MANUAL_KINDS as $k => $label): ?>
        <label class="pay-option"><input type="radio" name="kind" value="<?php echo esc_attr( $k ); ?>"<?php echo $kind === $k ? ' checked' : ''; ?>> <span class="pay-option-text"><strong><?php echo esc_html( $label ); ?></strong><span class="help"><?php echo esc_html( $help[$k] ); ?></span></span></label>
      <?php endforeach; ?>
    </div>
  </section>

  <section class="card card-flush">
    <div class="card-body"><h2>Tickets</h2><?php if ($eventLeft !== null): ?><p class="sub"><?php echo esc_html( 'The event has ' . plural($eventLeft, 'place') . ' left.' ); ?></p><?php endif; ?></div>
    <div class="table-wrap"><table class="table">
      <thead><tr><th>Category</th><th class="num">Price</th><th class="num">Remaining</th><th class="num">Tickets</th></tr></thead>
      <tbody>
      <?php foreach ($cats as $c): ?>
        <tr>
          <td><label for="mq<?php echo (int)$c['id']; ?>" class="strong"><?php echo esc_html( $c['name'] ); ?></label><?php if (!$c['active']): ?> <span class="tiny muted">(not on sale)</span><?php endif; ?></td>
          <td class="num"><?php echo esc_html( $c['price'] > 0 ? money($c['price']) : t('Free') ); ?></td>
          <td class="num"><?php echo (int)$c['left']; ?></td>
          <td class="num"><input class="qty-input" id="mq<?php echo (int)$c['id']; ?>" type="number" inputmode="numeric" min="0" max="500" name="qty[<?php echo (int)$c['id']; ?>]" value="<?php echo count($cats) === 1 ? 1 : 0; ?>"></td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table></div>
    <div class="card-body"><p class="small muted">Guest-list tickets are free. Door sales are charged at the price shown, which is the price on sale now (or the last one, after sales closed).</p></div>
  </section>

  <section class="card form-grid">
    <div class="span-all"><h2>Guest</h2></div>
    <?php echo wp_kses( field('text', 'name', 'Name', '', ['required' => true, 'maxlength' => 120, 'autocomplete' => 'off']), allowed_html() ); ?>
    <?php echo wp_kses( field('email', 'email', 'Email (optional)', '', ['maxlength' => 190, 'autocomplete' => 'off', 'help' => 'Needed to email the tickets. Leave empty for someone at the door.']), allowed_html() ); ?>
    <?php echo wp_kses( field('tel', 'phone', 'Phone (optional)', '', ['maxlength' => 40, 'autocomplete' => 'off']), allowed_html() ); ?>
    <?php echo wp_kses( field('text', 'note', 'Note for staff (optional)', '', ['maxlength' => 500, 'help' => 'For example: DJ guest list, press, sponsor allocation.']), allowed_html() ); ?>
    <?php slot('manual_booking_guest', ['kind' => $kind]); ?>
    <div class="span-all stack-sm">
      <label class="check"><input type="checkbox" name="send_email" value="1" checked> Email the tickets (when an email address is given)</label>
      <label class="check"><input type="checkbox" name="checkin_now" value="1"> Check them in now (they are at the door)</label>
      <label class="check"><input type="checkbox" name="over_capacity" value="1"> Allow over capacity</label>
    </div>
  </section>

  <div class="form-actions">
    <a class="btn btn-cancel" href="/admin/orders">Cancel</a>
    <button class="btn" type="submit" name="another" value="1">Save and add another</button>
    <button class="btn btn-save" type="submit">Save booking</button>
  </div>
</form>
<?php endif; ?>
