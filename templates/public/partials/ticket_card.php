<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound, WordPress.WP.GlobalVariablesOverride.Prohibited -- templates run inside include_template(), so their variables are local ?>
<?php
/**
 * One ticket. The PDF sheet and the booking page both use it.
 * @var array $c ticket_card_ctx() @var array $o @var array $ev @var array $t @var int $i @var int $count
 */
$used = ($t['checked_in_at'] ?? null) !== null;
$void = ($t['status'] ?? 'valid') !== 'valid';
$state = $void ? 'is-void' : ($used ? 'is-used' : '');
$catKey = substr(ticket_color($ev, $t), 1);
$code = format_code($t['code']);
$guest = !empty($c['guest']);
?>
<article class="tk<?php echo $guest ? ' tk-guest' : ''; ?> cat-<?php echo esc_attr( $catKey ); ?><?php echo $state ? ' ' . esc_attr( $state ) : ''; ?>">
  <div class="tk-stub">
    <div class="tk-m"><span class="tk-m-title"><?php echo esc_html( $ev['title'] ); ?></span><span class="tk-m-when"><?php echo esc_html( fmt_date($ev['starts_at'], $ev) ); ?> · <?php echo esc_html( 'Starts ' . fmt_time($ev['starts_at'], $ev) ); ?></span></div>
    <div class="tk-qr" role="img" aria-label="QR code for ticket <?php echo esc_attr( $code ); ?>"<?php echo ($void || $used) ? '' : ' data-qr-zoom="' . esc_attr( $code ) . '"'; ?>>
      <?php echo wp_kses( ticket_qr_svg($t['code']), allowed_html() ); ?>
      <?php if ($void): ?><span class="tk-flag">No longer valid</span><?php elseif ($used): ?><span class="tk-flag">Checked in<br><?php echo esc_html( fmt_dt($t['checked_in_at']) ); ?></span><?php endif; ?>
    </div>
    <span class="tk-code"><?php echo esc_html( $code ); ?></span>
    <span class="tk-scan">Scan at the entrance</span>
    <?php if (!$void && !$used): ?><span class="tk-tap">Tap the code to enlarge it</span><?php endif; ?>
    <span class="tk-admit"><?php echo esc_html( $t['category_name'] ); ?></span>
  </div>
  <div class="tk-main">
    <?php if ($guest && $c['art'] !== '') echo wp_kses( $c['art'], allowed_html() ); ?>
    <?php echo wp_kses( gate_watermark_svg(), allowed_html() ); ?>
    <div class="tk-band">
      <?php if ($c['logo']): ?><img class="tk-logo" src="<?php echo esc_attr( $c['logo'] ); ?>" alt="<?php echo esc_attr( $c['brandName'] ); ?>"><?php else: ?><span class="tk-brand"><?php echo esc_html( $c['brandName'] ); ?></span><?php endif; ?>
      <span class="tk-kind"><?php echo $guest ? 'Guest pass' : 'E-ticket'; ?></span>
    </div>
    <div class="tk-body">
      <div class="tk-top">
        <h1><?php echo esc_html( $ev['title'] ); ?></h1>
        <?php if ($guest): ?><span class="g-pass"><span class="tk-k">Invited as</span><b><?php echo esc_html( $c['passLabel'] ); ?></b></span><?php else: ?><span class="tk-cat"><?php echo esc_html( $t['category_name'] ); ?></span><?php endif; ?>
      </div>
      <div class="tk-grid">
        <div class="tk-block tk-when">
          <span class="tk-k">Date and time</span>
          <strong><?php echo esc_html( fmt_date($ev['starts_at'], $ev) ); ?></strong>
          <span><?php echo esc_html( implode(' · ', $c['times']) ); ?></span>
        </div>
        <div class="tk-block tk-venue">
          <span class="tk-k">Venue</span>
          <strong><?php echo esc_html( $ev['venue_name'] ?: 'To be announced' ); ?></strong>
          <?php if (count($c['place']) > 1): ?><span><?php echo esc_html( implode(', ', array_slice($c['place'], 1)) ); ?></span><?php endif; ?>
        </div>
        <div class="tk-block">
          <span class="tk-k"><?php echo $guest ? 'Guest' : 'Ticket holder'; ?></span>
          <strong><?php echo esc_html( ($t['holder_name'] ?? '') ?: $o['buyer_name'] ); ?></strong>
          <span><?php echo $guest && $c['org'] !== '' ? esc_html( $c['org'] ) : 'Booking ' . esc_html( $o['reference'] ); ?></span>
        </div>
        <div class="tk-block">
          <span class="tk-k">Admits</span>
          <strong>One person</strong>
          <span>Ticket <?php echo esc_html( $i + 1 ); ?> of <?php echo esc_html( $count ); ?></span>
        </div>
      </div>
      <p class="tk-foot"><?php echo $guest ? 'Complimentary guest pass. Valid for one entry, so do not share it.' : 'Valid for one entry. Whoever scans the code first is admitted, so do not share it.'; ?><?php echo $c['foot'] !== '' ? ' ' . esc_html( $c['foot'] ) : ''; ?></p>
    </div>
  </div>
</article>
