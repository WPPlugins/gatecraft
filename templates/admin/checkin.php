<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<!doctype html>
<html lang="en">
<head><?php include_template('partials/head', get_defined_vars()); ?><meta name="theme-color" content="#0b1220"></head>
<body class="gatecraft scan-page" data-brand-vars="<?php echo esc_attr( (string) wp_json_encode(['--brand' => css_hex(brand_color(), '#0b0b0c'), '--brand-dark' => css_hex(brand_shade(0.82), '#373737'), '--on-brand' => css_hex(brand_on_color(), '#ffffff')]) ); ?>" data-csrf="<?php echo esc_attr( csrf_token() ); ?>" data-nonce="<?php echo esc_attr( wp_create_nonce('gatecraft') ); ?>">
<div class="scan-wrap" id="scanner" data-endpoint="/admin/checkin/<?php echo (int)$ev['id']; ?>/scan" data-total="<?php echo (int)$total; ?>">
  <div class="row-between">
    <a class="small strong" href="/admin/checkin"><?php echo wp_kses( icon('arrow-left'), allowed_html() ); ?> Events</a>
    <span class="small"><?php echo esc_html( current_user()['name'] ?: current_user()['email'] ); ?></span>
  </div>
  <div>
    <h1 class="lead strong"><?php echo esc_html( $ev['title'] ); ?></h1>
    <div class="scan-stats mt-8"><span>Checked in</span><span><b id="scan-count"><?php echo (int)$done; ?></b> of <?php echo (int)$total; ?></span></div>
    <div class="scan-meter mt-8"><span id="scan-meter" data-width="<?php echo esc_attr( $total ? round($done * 100 / $total) : 0 ); ?>"></span></div>
  </div>
  <div class="viewfinder">
    <video muted playsinline aria-label="Camera view"></video>
    <div class="frame" aria-hidden="true"></div>
    <span class="hint">Point the camera at a ticket QR code</span>
  </div>
  <button class="btn btn-primary btn-lg" id="start-camera" type="button"><?php echo wp_kses( icon('scan'), allowed_html() ); ?> Start camera</button>
  <div id="scan-result" class="scan-result idle" role="status" aria-live="assertive">Ready to scan</div>
  <form id="manual-form" class="row">
    <label class="sr-only" for="manual-code">Ticket code</label>
    <input id="manual-code" class="grow w-auto" type="text" placeholder="Or type the ticket code" autocomplete="off" autocapitalize="characters" maxlength="24">
    <button class="btn btn-save" type="submit">Check in</button>
  </form>
  <p class="tiny muted center">Green: let them in. Amber: already used. Red: not valid for this event.</p>
</div>
<?php
wp_register_script('gatecraft-app', GATECRAFT_URL . 'assets/js/app.js', [], GATECRAFT_VERSION, true);
i18n_attach_script('gatecraft-app');
wp_register_script('gatecraft-jsqr', GATECRAFT_URL . 'assets/js/jsqr.js', [], GATECRAFT_VERSION, true);
wp_register_script('gatecraft-scanner', GATECRAFT_URL . 'assets/js/scanner.js', ['gatecraft-jsqr'], GATECRAFT_VERSION, true);
wp_print_scripts(['gatecraft-app', 'gatecraft-scanner']);
?>
</body>
</html>
