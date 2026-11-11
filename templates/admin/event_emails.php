<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php include_template('admin/partials/event_head', ['ev' => $ev, 'tab' => 'emails']); ?>
<div class="split">
  <div class="main stack">
    <form class="card stack" method="post" action="/admin/events/<?php echo (int)$ev['id']; ?>/note">
      <?php echo wp_kses( csrf_field(), allowed_html() ); ?>
      <div><h2>Extra note in emails</h2><p class="sub">Added wherever an email template uses {event_note}.</p></div>
      <?php echo wp_kses( field('textarea', 'email_note', 'Note', $ev['email_note'] ?? '', ['rows' => 3, 'maxlength' => 1000, 'placeholder' => 'Bar opens at 18:30. Cloakroom available.']), allowed_html() ); ?>
      <div class="form-actions"><a class="btn btn-cancel" href="/admin/events/<?php echo (int)$ev['id']; ?>/emails">Cancel</a><button class="btn btn-save" type="submit">Save note</button></div>
    </form>
    <?php slot('event_emails_main', ['ev' => $ev, 'paid' => $paid]); ?>
  </div>
  <div class="side stack">
    <?php slot('event_emails_side', ['ev' => $ev, 'paid' => $paid]); ?>
    <div class="card stack-sm">
      <h2>Templates</h2>
      <p class="small muted">The wording of every email is edited in Settings.</p>
      <?php if (can('settings')): ?><a class="btn" href="/admin/settings?tab=emails">Edit email templates</a><?php endif; ?>
    </div>
  </div>
</div>
