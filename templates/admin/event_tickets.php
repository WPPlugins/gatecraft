<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
$alloc = array_sum(array_map(fn($c) => $c['is_active'] ? (int)$c['capacity'] : 0, $cats));
$palette = ['var(--brand)', '#f59e0b', '#0ea5e9', '#10b981', '#ec4899', '#8b5cf6'];
$sectionOpts = ['' => 'None'];
foreach ($sections as $gc_s) $sectionOpts[$gc_s['id']] = $gc_s['name'] . ' (' . $gc_s['capacity'] . ')';
$priceOf = fn(array $c) => (int)($c['tiers'][0]['price'] ?? 0);
?>
<?php color_dots_css(array_filter(array_column($cats ?? [], 'color'))); ?>
<?php include_template('admin/partials/event_head', ['ev' => $ev, 'tab' => 'tickets']); ?>

<section class="card row-between">
  <div class="grow stack-sm">
    <strong>Seat allocation</strong>
    <span class="small muted">Active categories add up to <?php echo esc_html( $alloc ); ?><?php echo esc_html( $cap !== null ? ' of ' . $cap . ' available seats' : ' seats (no venue limit set)' ); ?>. Sales stop when either limit is reached.</span>
    <?php if ($cats && ($cap || $alloc)): $base = max($cap ?? 0, $alloc); ?>
      <div class="alloc" aria-hidden="true"><?php foreach ($cats as $i => $c): if (!$c['is_active']) continue; ?><span data-width="<?php echo esc_attr( round(100 * $c['capacity'] / $base, 1) ); ?>" data-color="<?php echo esc_attr( $palette[$i % 6] ); ?>"></span><?php endforeach; ?></div>
      <div class="legend"><?php foreach ($cats as $i => $c): ?><span><i data-color="<?php echo esc_attr( $palette[$i % 6] ); ?>"></i><?php echo esc_html( $c['name'] ); ?> <?php echo (int)$c['capacity']; ?></span><?php endforeach; ?></div>
    <?php endif; ?>
    <?php if ($cap !== null && $alloc > $cap): ?><span class="badge badge-amber">Over-allocated by <?php echo esc_html( $alloc - $cap ); ?></span><?php endif; ?>
  </div>
  <?php if ($sections): ?>
    <form method="post" action="/admin/events/<?php echo (int)$ev['id']; ?>/from-venue"><?php echo wp_kses( csrf_field(), allowed_html() ); ?><button class="btn" type="submit">Create categories from venue sections</button></form>
  <?php endif; ?>
</section>

<?php if ($cats): ?>
<section class="card card-flush">
  <div class="card-head"><h2>Ticket categories</h2><span class="small muted">Each category has one price. For group or quantity discounts, use the Discounts tab.</span></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Category</th><th class="num">Price</th><th class="num">Capacity</th><th class="num">Sold or held</th><th>Per booking</th><th>Status</th><th></th></tr></thead>
    <tbody>
    <?php foreach ($cats as $c): $catHeld = $held['cat'][$c['id']] ?? 0; $editing = $edit === (int)$c['id']; $price = $priceOf($c); ?>
      <tr id="cat<?php echo (int)$c['id']; ?>">
        <td><?php if (!empty($c['color']) && preg_match('/^#[0-9a-f]{6}$/i', $c['color'])): ?><i class="cat-dot cd-<?php echo esc_attr( strtolower(substr($c['color'], 1)) ); ?>" aria-hidden="true"></i><?php endif; ?><strong><?php echo esc_html( $c['name'] ); ?></strong><?php if ($c['description']): ?><br><span class="small muted"><?php echo esc_html( $c['description'] ); ?></span><?php endif; ?></td>
        <td class="num strong"><?php echo $price > 0 ? esc_html(money($price)) : 'Free'; ?></td>
        <td class="num"><?php echo (int)$c['capacity']; ?></td>
        <td class="num"><?php echo esc_html( $catHeld ); ?></td>
        <td class="small"><?php if ($c['max_per_order'] === null): ?><?php echo (int)$c['min_per_order']; ?> or more<?php else: ?><?php echo (int)$c['min_per_order']; ?> to <?php echo (int)$c['max_per_order']; ?><?php endif; ?><?php if ($ev['max_per_order'] !== null && ($c['max_per_order'] === null || (int)$ev['max_per_order'] < (int)$c['max_per_order'])): ?><br><a class="strong text-red" href="/admin/events/<?php echo (int)$ev['id']; ?>#f_max_per_order">Limited to <?php echo (int)$ev['max_per_order']; ?> by the event</a><?php endif; ?></td>
        <td>
          <?php if (!$c['is_active']): ?><?php echo wp_kses( badge('void', 'Off'), allowed_html() ); ?>
          <?php elseif ($catHeld >= (int)$c['capacity']): ?><span class="badge badge-red">Sold out</span>
          <?php else: ?><span class="badge badge-green">On sale</span><?php endif; ?>
          <?php if ($c['requires_approval'] && feature('approvals')): ?><span class="badge badge-blue">Approval</span><?php endif; ?>
        </td>
        <td class="num"><a class="btn btn-sm" href="?edit=<?php echo (int)$c['id']; ?>#cat<?php echo (int)$c['id']; ?>">Edit</a></td>
      </tr>
      <?php if ($editing): ?>
      <tr><td colspan="7">
        <form method="post" action="/admin/events/<?php echo (int)$ev['id']; ?>/categories" class="form-grid">
          <?php echo wp_kses( csrf_field(), allowed_html() ); ?><input type="hidden" name="category_id" value="<?php echo (int)$c['id']; ?>">
          <?php echo wp_kses( field('text', 'name', 'Category name', $c['name'], ['required' => true, 'maxlength' => 120, 'id' => 'cn' . $c['id']]), allowed_html() ); ?>
          <?php echo wp_kses( field('money', 'price', 'Price', $price ? from_minor($price) : '', ['placeholder' => '0 for free', 'id' => 'cp' . $c['id']]), allowed_html() ); ?>
          <?php echo wp_kses( field('number', 'capacity', 'Capacity', $c['capacity'], ['min' => 0, 'id' => 'cc' . $c['id']]), allowed_html() ); ?>
          <?php echo wp_kses( field('number', 'min_per_order', 'Min per booking', $c['min_per_order'], ['min' => 1, 'id' => 'cmin' . $c['id']]), allowed_html() ); ?>
          <?php echo wp_kses( field('number', 'max_per_order', 'Max per booking (optional)', $c['max_per_order'] ?? '', ['min' => 1, 'max' => 1000, 'placeholder' => 'No limit', 'id' => 'cmax' . $c['id'], 'help' => $ev['max_per_order'] !== null ? 'Leave empty for no limit. The event also limits one booking to ' . (int)$ev['max_per_order'] . ' tickets in total. Change that on the Details tab.' : 'Leave empty for no limit.']), allowed_html() ); ?>
          <?php if ($sections): ?><?php echo wp_kses( field('select', 'venue_section_id', 'Venue section', $c['venue_section_id'] ?? '', ['options' => $sectionOpts, 'id' => 'cs' . $c['id']]), allowed_html() ); ?><?php endif; ?>
          <?php echo wp_kses( field('number', 'sort_order', 'Booking on page', $c['sort_order'], ['min' => 0, 'id' => 'co' . $c['id']]), allowed_html() ); ?>
          <?php echo wp_kses( field('text', 'description', 'Description', $c['description'] ?? '', ['maxlength' => 500, 'class' => 'span-all', 'id' => 'cd' . $c['id'], 'placeholder' => 'e.g. Front rows, best view']), allowed_html() ); ?>
          <?php echo wp_kses( color_field('ccol' . $c['id'], $c['color'] ?? null), allowed_html() ); ?>
          <div class="span-all stack-sm">
            <?php slot('category_fields', ['c' => $c]); ?>
            <input type="hidden" name="is_active" value="0">
            <?php echo wp_kses( field('checkbox', 'is_active', 'On sale (turn off to hide this category)', $c['is_active'], ['id' => 'cact' . $c['id']]), allowed_html() ); ?>
          </div>
          <div class="form-actions span-all">
            <a class="btn btn-cancel" href="/admin/events/<?php echo (int)$ev['id']; ?>/tickets">Cancel</a>
            <button class="btn btn-save" type="submit">Save category</button>
          </div>
        </form>
        <form method="post" action="/admin/categories/<?php echo (int)$c['id']; ?>/delete" data-confirm="Delete this category?" class="mt-8"><?php echo wp_kses( csrf_field(), allowed_html() ); ?><button class="btn btn-danger btn-sm" type="submit">Delete category</button></form>
      </td></tr>
      <?php endif; ?>
    <?php endforeach; ?>
    </tbody>
  </table></div>
</section>
<?php endif; ?>

<section class="card">
  <details class="inline-edit"<?php echo $cats ? '' : ' open'; ?>>
    <summary class="row-between"><h2>Add a ticket category</h2><span class="btn btn-save btn-sm"><?php echo wp_kses( icon('plus'), allowed_html() ); ?> New category</span></summary>
    <form method="post" action="/admin/events/<?php echo (int)$ev['id']; ?>/categories" class="form-grid">
      <?php echo wp_kses( csrf_field(), allowed_html() ); ?>
      <?php echo wp_kses( field('text', 'name', 'Category name', '', ['required' => true, 'maxlength' => 120, 'placeholder' => 'Gold', 'id' => 'nc_name']), allowed_html() ); ?>
      <?php echo wp_kses( field('money', 'price', 'Price', '', ['placeholder' => '0 for free', 'id' => 'nc_price']), allowed_html() ); ?>
      <?php echo wp_kses( field('number', 'capacity', 'Capacity', '', ['min' => 0, 'required' => true, 'id' => 'nc_cap']), allowed_html() ); ?>
      <?php echo wp_kses( field('number', 'min_per_order', 'Min per booking', 1, ['min' => 1, 'id' => 'nc_min']), allowed_html() ); ?>
      <?php echo wp_kses( field('number', 'max_per_order', 'Max per booking (optional)', '', ['min' => 1, 'max' => 1000, 'placeholder' => 'No limit', 'id' => 'nc_max', 'help' => $ev['max_per_order'] !== null ? 'Leave empty for no limit. The event also limits one booking to ' . (int)$ev['max_per_order'] . ' tickets in total.' : 'Leave empty for no limit.']), allowed_html() ); ?>
      <?php if ($sections): ?><?php echo wp_kses( field('select', 'venue_section_id', 'Venue section', '', ['options' => $sectionOpts, 'id' => 'nc_sec']), allowed_html() ); ?><?php endif; ?>
      <?php echo wp_kses( field('text', 'description', 'Description', '', ['maxlength' => 500, 'class' => 'span-all', 'id' => 'nc_desc', 'placeholder' => 'e.g. Front rows, best view']), allowed_html() ); ?>
      <?php echo wp_kses( color_field('nc_color', null), allowed_html() ); ?>
      <?php slot('category_fields', ['c' => null]); ?>
      <div class="form-actions span-all"><button class="btn btn-save" type="submit">Add category</button></div>
    </form>
  </details>
</section>
