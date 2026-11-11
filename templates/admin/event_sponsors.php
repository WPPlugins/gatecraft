<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
include_template('admin/partials/event_head', ['ev' => $ev, 'tab' => 'sponsors']);
$editing = !empty($edit);
$logo = $editing ? upload_url($edit['logo']) : '';
$image = $editing ? upload_url($edit['image']) : '';
?>
<div class="split ann-split">
  <section class="card main stack">
    <div class="row-between">
      <h2><?php echo esc_html( $editing ? 'Edit sponsor' : 'Add a sponsor' ); ?></h2>
      <?php if ($editing): ?><a class="btn btn-sm" href="/admin/events/<?php echo (int)$ev['id']; ?>/sponsors">Add another instead</a><?php endif; ?>
    </div>
    <p class="small muted">Sponsors appear in their own block on the public event page. Group them with a level such as "Title sponsor" or "Supporters". Sponsors with the same level are shown together, in the order of the numbers below.</p>
    <form method="post" action="/admin/events/<?php echo (int)$ev['id']; ?>/sponsors" enctype="multipart/form-data" class="stack">
      <?php echo wp_kses( csrf_field(), allowed_html() ); ?>
      <input type="hidden" name="id" value="<?php echo $editing ? (int)$edit['id'] : 0; ?>">
      <div class="form-grid">
        <?php echo wp_kses( field('text', 'name', 'Sponsor name', $edit['name'] ?? '', ['required' => true, 'maxlength' => 160]), allowed_html() ); ?>
        <?php echo wp_kses( field('text', 'tier', 'Level (optional)', $edit['tier'] ?? '', ['maxlength' => 60, 'placeholder' => 'e.g. Title sponsor, Gold, Supporters', 'help' => 'Sponsors with the same level appear under one heading.']), allowed_html() ); ?>
        <?php echo wp_kses( field('url', 'website', 'Website (optional)', $edit['website'] ?? '', ['maxlength' => 500, 'placeholder' => 'https://', 'help' => 'Must start with https://. The logo and the Visit link open it in a new tab.']), allowed_html() ); ?>
        <?php echo wp_kses( field('number', 'sort_order', 'Order', $editing ? (int)$edit['sort_order'] : '', ['min' => 0, 'max' => 100000, 'help' => 'Lower numbers come first. Leave empty to add it last.']), allowed_html() ); ?>
        <div class="field span-all">
          <label for="f_info">About the sponsor (optional)</label>
          <textarea id="f_info" name="info" rows="4" maxlength="1500"><?php echo esc_textarea( $edit['info'] ?? '' ); ?></textarea>
          <span class="help">A few lines about them, an offer, or a thank you. Up to 1,500 characters.</span>
        </div>
      </div>
      <div class="form-grid">
        <div class="card stack-sm">
          <label for="sp_logo" class="small strong">Logo</label>
          <div class="drop">
            <?php if ($logo): ?><img class="sp-thumb" src="<?php echo esc_url( $logo ); ?>" alt="Current logo"><label class="field-check"><input type="checkbox" name="remove_logo" value="1"><span>Remove this logo</span></label><?php endif; ?>
            <input id="sp_logo" type="file" name="logo" accept="image/jpeg,image/png,image/webp">
            <span>PNG with a transparent background looks best. Up to 6 MB.</span>
          </div>
        </div>
        <div class="card stack-sm">
          <label for="sp_image" class="small strong">Picture (optional)</label>
          <div class="drop">
            <?php if ($image): ?><img class="sp-thumb" src="<?php echo esc_url( $image ); ?>" alt="Current picture"><label class="field-check"><input type="checkbox" name="remove_image" value="1"><span>Remove this picture</span></label><?php endif; ?>
            <input id="sp_image" type="file" name="image" accept="image/jpeg,image/png,image/webp">
            <span>A product shot, venue photo or banner. Shown as a larger card. Up to 6 MB.</span>
          </div>
        </div>
      </div>
      <?php echo wp_kses( field('checkbox', 'is_active', 'Show this sponsor on the event page', $editing ? (int)$edit['is_active'] : true), allowed_html() ); ?>
      <div class="form-actions">
        <a class="btn btn-cancel" href="/admin/events/<?php echo (int)$ev['id']; ?>/sponsors"><?php echo esc_html( $editing ? 'Cancel' : 'Clear' ); ?></a>
        <button class="btn btn-save" type="submit"><?php echo esc_html( $editing ? 'Save changes' : 'Add sponsor' ); ?></button>
      </div>
    </form>
  </section>

  <aside class="side stack ann-list">
    <h2>On this event</h2>
    <?php if (!$rows): ?>
      <div class="card empty-inline"><?php echo wp_kses( icon('star'), allowed_html() ); ?><p class="small muted">No sponsors yet. When you add one, a Sponsors block appears on the event page.</p></div>
    <?php endif; ?>
    <?php foreach ($rows as $r): $t = upload_url($r['logo']); ?>
      <article class="card stack-sm ann-item<?php echo $editing && (int)$edit['id'] === (int)$r['id'] ? ' on' : ''; ?>">
        <div class="row">
          <span class="badge badge-<?php echo $r['is_active'] ? 'green' : 'grey'; ?>"><?php echo $r['is_active'] ? 'Shown' : 'Hidden'; ?></span>
          <?php if ($r['tier']): ?><span class="badge badge-blue"><?php echo esc_html( $r['tier'] ); ?></span><?php endif; ?>
          <span class="small muted">#<?php echo (int)$r['sort_order']; ?></span>
        </div>
        <div class="sp-row">
          <?php if ($t): ?><img class="sp-thumb" src="<?php echo esc_url( $t ); ?>" alt=""><?php endif; ?>
          <div><strong><?php echo esc_html( $r['name'] ); ?></strong>
          <?php if ($r['website']): ?><br><span class="small muted"><?php echo esc_html( preg_replace('#^https://#', '', $r['website']) ); ?></span><?php endif; ?></div>
        </div>
        <div class="row">
          <a class="btn btn-sm" href="/admin/events/<?php echo (int)$ev['id']; ?>/sponsors?edit=<?php echo (int)$r['id']; ?>">Edit</a>
          <?php echo wp_kses( action_button('/admin/sponsors/' . (int)$r['id'] . '/toggle', $r['is_active'] ? 'Hide' : 'Show', 'btn btn-sm'), allowed_html() ); ?>
          <?php echo wp_kses( action_button('/admin/sponsors/' . (int)$r['id'] . '/delete', 'Delete', 'btn btn-sm btn-danger', [], 'This removes the sponsor and its pictures.'), allowed_html() ); ?>
        </div>
      </article>
    <?php endforeach; ?>
  </aside>
</div>
