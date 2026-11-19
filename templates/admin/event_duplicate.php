<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php $defaults = event_copy_defaults(); ?>
<?php include_template('admin/partials/event_head', ['ev' => $ev, 'tab' => 'duplicate']); ?>
<form method="post" action="/admin/events/<?php echo (int)$ev['id']; ?>/duplicate" class="stack">
  <?php echo wp_kses( csrf_field(), allowed_html() ); ?>
  <section class="card form-grid">
    <div class="span-all"><h2>Duplicate this event</h2><p class="sub">The copy is a draft with the same venue, ticket categories and prices. Bookings are not copied. End time, doors, ticket sale windows and discount dates move with the new start.</p></div>
    <?php echo wp_kses( field('text', 'title', 'Title of the copy', $ev['title'], ['required' => true, 'maxlength' => 190]), allowed_html() ); ?>
    <?php echo wp_kses( field('datetime-local', 'starts_at', 'Starts', dt_val($ev['starts_at'], $ev), ['required' => true]), allowed_html() ); ?>
    <div class="span-all stack-sm">
      <strong class="small">Also copy</strong>
      <?php foreach (EVENT_COPY_PARTS as $k => $label): ?>
        <label class="check"><input type="checkbox" name="copy_<?php echo esc_attr( $k ); ?>" value="1"<?php echo !empty($defaults[$k]) ? ' checked' : ''; ?>> <?php echo esc_html( $label ); ?></label>
      <?php endforeach; ?>
    </div>
    <?php if (feature('series')): ?><p class="span-all small muted">Running this event on a regular schedule? <a href="/admin/events/<?php echo (int)$ev['id']; ?>/repeat">Make it repeat</a> to create many dates at once.</p><?php endif; ?>
  </section>
  <div class="form-actions">
    <a class="btn btn-cancel" href="/admin/events/<?php echo (int)$ev['id']; ?>">Cancel</a>
    <button class="btn btn-save" type="submit">Create copy</button>
  </div>
</form>
