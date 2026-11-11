<?php namespace Gatecraft; defined('ABSPATH') || exit; // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template variables are local to include_template() ?>
<?php
/** Shared <head> of the standalone door scanner. Brand colours come from data-brand-vars on <body> (set by app.js). */
$fav = upload_url(setting('brand_favicon'));
$desc = $description ?? setting('meta_description') ?: setting('brand_tagline');
?>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html( ($title ?? 'Check-in') . ' | ' . get_bloginfo('name') ); ?></title>
<meta name="description" content="<?php echo esc_attr( $desc ); ?>">
<?php if (!empty($noindex) || !empty($admin)): ?><meta name="robots" content="noindex, nofollow"><?php endif; ?>
<meta name="csrf-token" content="<?php echo esc_attr( csrf_token() ); ?>">
<meta property="og:title" content="<?php echo esc_attr( $title ?? setting('brand_name') ); ?>">
<meta property="og:description" content="<?php echo esc_attr( $desc ); ?>">
<?php if (!empty($og_image)): ?><meta property="og:image" content="<?php echo esc_attr( url($og_image) ); ?>"><?php endif; ?>
<?php if ($fav): ?><link rel="icon" href="<?php echo esc_url( $fav ); ?>"><?php endif; ?>
<?php
wp_register_style('gatecraft-standalone', GATECRAFT_URL . 'assets/app.css', [], GATECRAFT_VERSION);
print_page_styles(['gatecraft-standalone']);
?>

