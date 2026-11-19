<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
include_template('admin/partials/event_head', ['ev' => $ev, 'tab' => 'announcements']);
$levels = ['info' => 'Information', 'important' => 'Important', 'urgent' => 'Urgent'];
$editing = !empty($edit);
$now = now();
$state = function (array $a) use ($now): array {
    if (!$a['is_active']) return ['Hidden', 'grey'];
    if ($a['show_from'] && $a['show_from'] > $now) return ['Scheduled', 'blue'];
    if ($a['show_until'] && $a['show_until'] <= $now) return ['Ended', 'grey'];
    return ['Live', 'green'];
};
$tone = ['info' => 'blue', 'important' => 'amber', 'urgent' => 'red'];
?>
<div class="split ann-split">
  <section class="card main stack">
    <div class="row-between">
      <h2><?php echo esc_html( $editing ? 'Edit announcement' : 'New announcement' ); ?></h2>
      <?php if ($editing): ?><a class="btn btn-sm" href="/admin/events/<?php echo (int)$ev['id']; ?>/announcements">New instead</a><?php endif; ?>
    </div>
    <p class="small muted">Announcements appear at the top of the event page and on every buyer's booking page. Use them for time changes, entry and door notes, or anything people should see before anything else.</p>
    <form method="post" action="/admin/events/<?php echo (int)$ev['id']; ?>/announcements" class="stack">
      <?php echo wp_kses( csrf_field(), allowed_html() ); ?>
      <input type="hidden" name="id" value="<?php echo $editing ? (int)$edit['id'] : 0; ?>">
      <div class="form-grid">
        <?php echo wp_kses( field('text', 'title', 'Headline', $edit['title'] ?? '', ['required' => true, 'maxlength' => 190, 'class' => 'span-all', 'placeholder' => 'e.g. Doors now open at 17:30']), allowed_html() ); ?>
        <?php echo wp_kses( field('select', 'level', 'Type', $edit['level'] ?? 'info', ['options' => $levels, 'help' => 'Urgent is red and listed first. Important is amber.']), allowed_html() ); ?>
        <div class="field span-all">
          <label for="gatecraft_ann_body">Message (optional)</label>
          <?php rich_editor('gatecraft_ann_body', 'body', $edit['body'] ?? '', false, 160); ?>
        </div>
        <?php echo wp_kses( field('datetime-local', 'show_from', 'Show from (optional)', dt_val($edit['show_from'] ?? null, display_tz()), ['help' => 'Leave empty to show it straight away.']), allowed_html() ); ?>
        <?php echo wp_kses( field('datetime-local', 'show_until', 'Hide after (optional)', dt_val($edit['show_until'] ?? null, display_tz()), ['help' => 'Leave empty to keep it up until you hide it.']), allowed_html() ); ?>
      </div>
      <?php echo wp_kses( field('checkbox', 'is_active', 'Show this announcement on the event page', $editing ? (int)$edit['is_active'] : true), allowed_html() ); ?>
      <div class="form-actions">
        <a class="btn btn-cancel" href="/admin/events/<?php echo (int)$ev['id']; ?>/announcements"><?php echo esc_html( $editing ? 'Cancel' : 'Clear' ); ?></a>
        <button class="btn btn-save" type="submit"><?php echo esc_html( $editing ? 'Save changes' : 'Publish announcement' ); ?></button>
      </div>
    </form>
  </section>

  <aside class="side stack ann-list">
    <h2>On this event</h2>
    <?php if (!$rows): ?>
      <div class="card empty-inline"><?php echo wp_kses( icon('megaphone'), allowed_html() ); ?><p class="small muted">No announcements yet. The first one you publish appears above the event details.</p></div>
    <?php endif; ?>
    <?php foreach ($rows as $a): [$stLabel, $stTone] = $state($a); ?>
      <article class="card stack-sm ann-item<?php echo $editing && (int)$edit['id'] === (int)$a['id'] ? ' on' : ''; ?>">
        <div class="row">
          <span class="badge badge-<?php echo esc_attr( $stTone ); ?>"><?php echo esc_html( $stLabel ); ?></span>
          <span class="badge badge-<?php echo esc_attr( $tone[$a['level']] ); ?>"><?php echo esc_html( $levels[$a['level']] ); ?></span>
        </div>
        <strong><?php echo esc_html( $a['title'] ); ?></strong>
        <?php if ($a['body']): ?><p class="small muted"><?php echo esc_html( rich_excerpt($a['body'], 140) ); ?></p><?php endif; ?>
        <p class="small muted">
          <?php echo esc_html( 'Posted ' . fmt_dt($a['created_at']) ); ?>
          <?php if ($a['show_from']): ?><br><?php echo esc_html( 'Shows from ' . fmt_dt($a['show_from']) ); ?><?php endif; ?>
          <?php if ($a['show_until']): ?><br><?php echo esc_html( 'Hides after ' . fmt_dt($a['show_until']) ); ?><?php endif; ?>
        </p>
        <div class="row">
          <a class="btn btn-sm" href="/admin/events/<?php echo (int)$ev['id']; ?>/announcements?edit=<?php echo (int)$a['id']; ?>">Edit</a>
          <?php echo wp_kses( action_button('/admin/announcements/' . (int)$a['id'] . '/toggle', $a['is_active'] ? 'Hide' : 'Show', 'btn btn-sm'), allowed_html() ); ?>
          <?php echo wp_kses( action_button('/admin/announcements/' . (int)$a['id'] . '/delete', 'Delete', 'btn btn-sm btn-danger', [], 'Delete this announcement?'), allowed_html() ); ?>
        </div>
      </article>
    <?php endforeach; ?>
  </aside>
</div>
