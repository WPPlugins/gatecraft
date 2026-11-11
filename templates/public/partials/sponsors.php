<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
/** @var array $sponsors */
if (!$sponsors) return;
$groups = [];
foreach ($sponsors as $gc_s) $groups[(string)($gc_s['tier'] ?? '')][] = $gc_s;
?>
<section class="sponsors" aria-labelledby="sponsors-h">
  <div class="sponsors-head"><span class="sponsors-kicker">With thanks to</span><h2 id="sponsors-h">Our sponsors</h2></div>
  <?php foreach ($groups as $tier => $list): ?>
  <div class="sp-group">
    <?php if ($tier !== ''): ?><h3 class="sp-tier"><span><?php echo esc_html( $tier ); ?></span></h3><?php endif; ?>
    <div class="sp-grid">
      <?php foreach ($list as $gc_s): $logo = upload_url($gc_s['logo']); $img = upload_url($gc_s['image']); $feat = $img || $gc_s['info']; $href = $gc_s['website'] && preg_match('#^https://#i', $gc_s['website']) ? $gc_s['website'] : ''; ?>
      <article class="sp-card<?php echo $feat ? ' is-feature' : ''; ?>">
        <?php if ($img): ?><div class="sp-img" data-bg="<?php echo esc_attr( $img ); ?>" role="img" aria-label="<?php echo esc_attr( $gc_s['name'] ); ?>"></div><?php endif; ?>
        <div class="sp-body">
          <?php if ($href): ?><a class="sp-logo" href="<?php echo esc_url( $href ); ?>" target="_blank" rel="noopener sponsored" aria-label="<?php echo esc_attr( $gc_s['name'] ); ?> website"><?php else: ?><div class="sp-logo"><?php endif; ?>
            <?php if ($logo): ?><img src="<?php echo esc_attr( $logo ); ?>" alt="<?php echo esc_attr( $gc_s['name'] ); ?>" loading="lazy"><?php else: ?><span class="sp-name-big"><?php echo esc_html( $gc_s['name'] ); ?></span><?php endif; ?>
          <?php echo $href ? '</a>' : '</div>'; ?>
          <?php if ($feat): ?>
            <?php if ($logo): ?><h4 class="sp-name"><?php echo esc_html( $gc_s['name'] ); ?></h4><?php endif; ?>
            <?php if ($gc_s['info']): ?><p class="sp-info"><?php echo nl2br( esc_html( $gc_s['info'] ) ); ?></p><?php endif; ?>
            <?php if ($href): ?><a class="sp-visit" href="<?php echo esc_url( $href ); ?>" target="_blank" rel="noopener sponsored">Visit website <?php echo wp_kses( icon('external'), allowed_html() ); ?></a><?php endif; ?>
          <?php endif; ?>
        </div>
      </article>
      <?php endforeach; ?>
    </div>
  </div>
  <?php endforeach; ?>
</section>
