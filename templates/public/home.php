<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
$heroStyle = setting('hero_style');
$heroImg = upload_url(setting('hero_image'));
$covers = ['#1e293b', '#7c2d12', '#134e4a', '#3b0764', '#1e3a8a', '#365314'];
$defaultCover = upload_url(setting('default_cover'));
?>
<?php if (in_array($heroStyle, ['solid', 'image'], true)): ?>
<section class="hero<?php echo esc_attr( $heroStyle === 'image' && $heroImg ? ' hero-image' : '' ); ?>"<?php if ($heroStyle === 'image' && $heroImg): ?> data-bg="<?php echo esc_url( $heroImg ); ?>"<?php endif; ?>>
  <div class="wrap">
    <h1><?php echo esc_html( setting('home_headline') ); ?></h1>
    <?php if (setting('home_intro')): ?><p><?php echo esc_html( setting('home_intro') ); ?></p><?php endif; ?>
    <form method="get" action="/" role="search">
      <label for="q" class="sr-only">Search events</label>
      <input id="q" type="search" name="q" value="<?php echo esc_attr( $q ); ?>" placeholder="<?php echo esc_attr( setting('search_placeholder') ); ?>" maxlength="80">
      <?php if ($cat !== ''): ?><input type="hidden" name="cat" value="<?php echo esc_attr( $cat ); ?>"><?php endif; ?>
      <button class="btn btn-dark btn-lg" type="submit">Search</button>
    </form>
  </div>
</section>
<?php endif; ?>

<?php if ($spotlight): include_template('public/partials/spotlight', ['ev' => $spotlight]);
endif; ?>

<?php $flashes = render_partial('partials/flashes'); ?>
<?php if ($events || !$spotlight || trim($flashes) !== ''): ?>
<section class="wrap page stack-lg">
  <?php echo wp_kses( $flashes, allowed_html() ); ?>
  <?php $bannerSearch = in_array($heroStyle, ['solid', 'image'], true); ?>
  <?php if ($events || !$spotlight): ?>
  <div class="row-between">
    <h2><?php echo $q !== '' ? 'Results for "' . esc_html($q) . '"' : ($spotlight ? 'More events' : 'Upcoming events'); ?></h2>
    <?php if ($cats && ($bannerSearch || $show_filters)): ?>
    <nav class="chips" aria-label="Filter by category">
      <a class="chip<?php echo esc_attr( $cat === '' ? ' on' : '' ); ?>" href="/?<?php echo esc_attr( http_build_query(array_filter(['q' => $q])) ); ?>">All</a>
      <?php foreach ($cats as $c): ?><a class="chip<?php echo $cat === $c ? ' on' : ''; ?>" href="/?<?php echo esc_attr( http_build_query(array_filter(['q' => $q, 'cat' => $c])) ); ?>"><?php echo esc_html( $c ); ?></a><?php endforeach; ?>
    </nav>
    <?php endif; ?>
  </div>
  <?php if (!$bannerSearch && ($show_filters || $q !== '')): ?>
  <form class="list-search" method="get" action="/" role="search">
    <label for="q" class="sr-only">Search events</label>
    <input id="q" type="search" name="q" value="<?php echo esc_attr( $q ); ?>" placeholder="<?php echo esc_attr( setting('search_placeholder') ); ?>" maxlength="80">
    <?php if ($cat !== ''): ?><input type="hidden" name="cat" value="<?php echo esc_attr( $cat ); ?>"><?php endif; ?>
    <button class="btn btn-dark" type="submit">Search</button>
  </form>
  <?php endif; ?>

  <?php if (!$events && event_list_view() !== 'calendar'): ?>
    <div class="empty"><?php echo esc_html( $q !== '' || $cat !== '' ? 'No events match your search.' : setting('empty_message') ); ?></div>
  <?php else: ?>
  <?php include_template('public/partials/event_grid', ['events' => $events, 'category' => $cat]); ?>
  <p class="small muted ev-feed"><a href="<?php echo esc_url( url('/calendar.ics') ); ?>"><?php echo wp_kses( icon('calendar'), allowed_html() ); ?> Subscribe to these events in your calendar app</a></p>
  <?php endif; ?>
  <?php endif; ?>
</section>
<?php endif; ?>
